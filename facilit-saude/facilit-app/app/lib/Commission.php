<?php
declare(strict_types=1);

/**
 * Comissão da plataforma. Vale a primeira regra encontrada, nesta ordem:
 *
 *   0) campanha específica, quando o administrador configurou uma;
 *   1) procedimento naquela clínica ou filial;
 *   2) categoria naquela clínica ou filial (depois a categoria "mãe", se for subcategoria);
 *   3) comissão geral negociada com a clínica ou filial;
 *   4) comissão padrão da categoria (depois a da categoria "mãe");
 *   5) comissão padrão da plataforma.
 *
 * Em cada nível de 0 a 3, a regra da própria filial vem antes da regra da matriz: a filial herda da matriz só o que não tem.
 * Zero é uma comissão de verdade (0%); "vazio" quer dizer herdar o próximo nível. Nunca use empty() aqui.
 *
 * As mudanças têm data de início e responsável, avisam as clínicas e não mexem em vendas já feitas.
 */
final class Commission
{
    public const MAX = 50.0;
    public const NIVEIS = ['campanha' => 'Campanha', 'procedimento' => 'Procedimento na clínica', 'categoria' => 'Categoria na clínica', 'clinica' => 'Negociada com a clínica', 'cat_padrao' => 'Padrão da categoria', 'padrao' => 'Padrão da plataforma'];
    private static array $regras = [];
    private static array $matriz = [];

    public static function padrao(): float
    {
        return (float)setting('comissao_padrao', 15);
    }

    /** Lê o que foi digitado: vazio = null (herdar); "0" = 0%. */
    public static function ler($v): ?float
    {
        $v = trim(str_replace('%', '', (string)$v));
        if ($v === '') return null;
        if (!preg_match('/^\d{1,2}(?:[.,]\d{1,2})?$/', $v)) throw new RuntimeException('Comissão inválida. Use um número de 0 a ' . (int)self::MAX . ', ou deixe vazio para herdar.');
        $n = (float)str_replace(',', '.', $v);
        if ($n > self::MAX) throw new RuntimeException('A comissão pode ir de 0% a ' . (int)self::MAX . '%.');
        return $n;
    }

    /** A clínica e, se for filial, a matriz dela. */
    private static function unidades(array $clinic): array
    {
        $r = [$clinic];
        if (!empty($clinic['matriz_id'])) {
            $m = self::$matriz[$clinic['matriz_id']] ??= DB::one('SELECT id, nome, commission_pct FROM clinics WHERE id = ?', [$clinic['matriz_id']]) ?? false;
            if ($m) $r[] = $m;
        }
        return $r;
    }

    private static function regra(int $clinicId, string $tipo, int $alvo): ?float
    {
        self::$regras[$clinicId] ??= array_column(DB::all("SELECT CONCAT(tipo, ':', alvo_id) AS k, pct FROM commission_rules WHERE clinic_id = ?", [$clinicId]), 'pct', 'k');
        return isset(self::$regras[$clinicId]["$tipo:$alvo"]) ? (float)self::$regras[$clinicId]["$tipo:$alvo"] : null;
    }

    public static function limparCache(): void
    {
        self::$regras = self::$matriz = [];
    }

    /** @return array{pct:float, nivel:string, origem:string} */
    public static function resolver(array $clinic, ?int $categoryId, ?int $procedureId = null, ?int $campaignId = null): array
    {
        static $cats = [];
        $un = self::unidades($clinic);
        $achou = function (string $nivel, float $pct, int $i = 0, string $extra = '') { return ['pct' => $pct, 'nivel' => $nivel, 'origem' => self::NIVEIS[$nivel] . $extra . ($i ? ' (herdada da matriz)' : '')]; };
        foreach (['campanha' => $campaignId, 'procedimento' => $procedureId] as $tipo => $alvo) {
            if ($alvo) foreach ($un as $i => $u) if (($p = self::regra((int)$u['id'], $tipo, $alvo)) !== null) return $achou($tipo, $p, $i);
        }
        $cadeia = [];
        for ($c = $categoryId, $n = 0; $c && $n < 3; $n++) {
            $cats[$c] ??= DB::one('SELECT id, parent_id, commission_pct FROM categories WHERE id = ?', [$c]) ?? [];
            if (!$cats[$c]) break;
            $cadeia[] = $c;
            $c = (int)$cats[$c]['parent_id'];
        }
        foreach ($cadeia as $c) foreach ($un as $i => $u) if (($p = self::regra((int)$u['id'], 'categoria', $c)) !== null) return $achou('categoria', $p, $i);
        foreach ($un as $i => $u) if ($u['commission_pct'] !== null && $u['commission_pct'] !== '') return $achou('clinica', (float)$u['commission_pct'], $i);
        foreach ($cadeia as $c) { $p = DB::value('SELECT commission_pct FROM categories WHERE id = ?', [$c]); if ($p !== null && $p !== false) return $achou('cat_padrao', (float)$p); }
        return $achou('padrao', self::padrao());
    }

    public static function pct(array $clinic, ?int $categoryId, ?int $procedureId = null, ?int $campaignId = null): float
    {
        return self::resolver($clinic, $categoryId, $procedureId, $campaignId)['pct'];
    }

    /**
     * Agenda uma mudança.
     * @param string     $escopo  'padrao' | 'categoria' | 'clinica' | 'cl_categoria' | 'cl_procedimento' | 'cl_campanha'
     * @param float|null $novo    null = voltar a herdar (não vale para 'padrao'); 0.0 = comissão zero
     */
    public static function schedule(string $escopo, ?int $refId, ?float $novo, string $vigencia, string $motivo = '', ?int $clinicId = null): ?string
    {
        if ($novo !== null && ($novo < 0 || $novo > self::MAX)) throw new RuntimeException('A comissão pode ir de 0% a ' . (int)self::MAX . '%.');
        if ($escopo === 'padrao' && $novo === null) throw new RuntimeException('A comissão padrão não pode ficar vazia.');
        $unidades = fn(int $id) => array_column(DB::all('SELECT id FROM clinics WHERE id = ? OR matriz_id = ?', [$id, $id]), 'id');
        $deRegra = function (string $tipo, string $tabela, string $campo, string $rotulo) use ($refId, $clinicId, $unidades) {
            $c = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$clinicId]);
            $a = DB::one("SELECT * FROM $tabela WHERE id = ?", [(int)$refId]);
            if (!$c || !$a || ($tipo === 'campanha' && (int)$a['clinic_id'] !== (int)$c['id'])) throw new RuntimeException('Escolha a clínica e o item da regra.');
            $at = DB::value('SELECT pct FROM commission_rules WHERE clinic_id = ? AND tipo = ? AND alvo_id = ?', [$c['id'], $tipo, $a['id']]);
            return [$c['nome'] . ' — ' . $rotulo . ': ' . $a[$campo], $at !== null && $at !== false ? (float)$at : null, $unidades((int)$c['id']), 'A comissão da sua clínica em "' . $a[$campo] . '"'];
        };
        [$desc, $atual, $afetadas, $sujeito] = match ($escopo) {
            'padrao' => ['Comissão padrão da plataforma', self::padrao(), array_column(DB::all('SELECT id FROM clinics WHERE commission_pct IS NULL'), 'id'), 'A comissão padrão da plataforma'],
            'categoria' => (function () use ($refId) {
                $c = DB::one('SELECT * FROM categories WHERE id = ?', [$refId]);
                $ids = array_column(DB::all('SELECT DISTINCT cl.id FROM clinics cl WHERE cl.commission_pct IS NULL AND (
                         EXISTS (SELECT 1 FROM offers o WHERE o.clinic_id = cl.id AND o.category_id = ?) OR
                         EXISTS (SELECT 1 FROM clinic_services s WHERE s.clinic_id = cl.id AND s.category_id = ?))', [$refId, $refId]), 'id');
                return ['Categoria: ' . $c['nome'], $c['commission_pct'] !== null ? (float)$c['commission_pct'] : null, $ids, 'A comissão de "' . $c['nome'] . '"'];
            })(),
            'clinica' => (function () use ($refId, $unidades) {
                $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$refId]);
                return ['Clínica: ' . $c['nome'], $c['commission_pct'] !== null ? (float)$c['commission_pct'] : null, $unidades((int)$refId), 'A comissão da sua clínica'];
            })(),
            'cl_categoria' => $deRegra('categoria', 'categories', 'nome', 'categoria'),
            'cl_procedimento' => $deRegra('procedimento', 'procedures', 'nome', 'procedimento'),
            'cl_campanha' => $deRegra('campanha', 'campaigns', 'titulo', 'campanha'),
        };
        $mesmo = ($atual === null && $novo === null) || ($atual !== null && $novo !== null && abs($atual - $novo) < 0.001);
        $pendente = DB::value('SELECT COUNT(*) FROM commission_changes WHERE escopo = ? AND COALESCE(referencia_id, 0) = ? AND COALESCE(clinic_id, 0) = ? AND aplicada = 0', [$escopo, (int)$refId, (int)$clinicId]);
        if ($mesmo && !$pendente) return null;

        $vig = strtotime($vigencia) ?: time();
        $vigStr = date('Y-m-d H:i:s', max($vig, time() - 60));
        DB::insert('commission_changes', [
            'escopo' => $escopo, 'referencia_id' => $refId, 'clinic_id' => $clinicId, 'descricao' => mb_substr($desc, 0, 190),
            'pct_anterior' => $atual, 'pct_novo' => $novo, 'vigencia' => $vigStr, 'aplicada' => 0, 'motivo' => mb_substr($motivo, 0, 250) ?: null,
            'admin_id' => Auth::id(), 'created_at' => now(),
        ]);
        $txt = fn(?float $x) => $x === null ? 'a taxa herdada' : pct($x);
        $quando = $vig <= time() ? 'a partir de agora' : 'a partir de ' . date_br($vigStr, false);
        $texto = "$sujeito vai de " . $txt($atual) . ' para ' . $txt($novo) . " $quando." . ($motivo ? " Motivo: $motivo" : '');
        foreach ($afetadas as $cid) notify(null, (int)$cid, mb_substr($texto, 0, 255), 'painel/comissoes', 'comissao');
        self::applyDue();
        return $texto;
    }

    /** Desiste de uma mudança que ainda não começou a valer. */
    public static function cancelar(int $id): void
    {
        if (!DB::run('UPDATE commission_changes SET aplicada = 2 WHERE id = ? AND aplicada = 0', [$id])->rowCount()) throw new RuntimeException('Esta mudança já está em vigor ou foi cancelada.');
    }

    /** Aplica as mudanças cuja vigência chegou (chamado a cada requisição, é barato). */
    public static function applyDue(): void
    {
        foreach (DB::all('SELECT * FROM commission_changes WHERE aplicada = 0 AND vigencia <= ? ORDER BY vigencia, id', [now()]) as $ch) {
            match ($ch['escopo']) {
                'padrao' => set_setting('comissao_padrao', (string)(float)$ch['pct_novo']),
                'categoria' => DB::update('categories', ['commission_pct' => $ch['pct_novo']], 'id = :id', ['id' => $ch['referencia_id']]),
                'clinica' => DB::update('clinics', ['commission_pct' => $ch['pct_novo']], 'id = :id', ['id' => $ch['referencia_id']]),
                'cl_categoria', 'cl_procedimento', 'cl_campanha' => self::gravarRegra((int)$ch['clinic_id'], substr($ch['escopo'], 3), (int)$ch['referencia_id'], $ch['pct_novo']),
                default => null,
            };
            DB::update('commission_changes', ['aplicada' => 1], 'id = :id', ['id' => $ch['id']]);
            self::limparCache();
        }
    }

    private static function gravarRegra(int $clinicId, string $tipo, int $alvo, $pct): void
    {
        DB::run('DELETE FROM commission_rules WHERE clinic_id = ? AND tipo = ? AND alvo_id = ?', [$clinicId, $tipo, $alvo]);
        if ($pct !== null) DB::insert('commission_rules', ['clinic_id' => $clinicId, 'tipo' => $tipo, 'alvo_id' => $alvo, 'pct' => $pct, 'updated_at' => now()]);
    }

    /** Regras próprias da unidade, com o nome do item. */
    public static function regrasDa(int $clinicId): array
    {
        return DB::all("SELECT r.*, COALESCE(c.nome, p.nome, k.titulo) AS alvo FROM commission_rules r
            LEFT JOIN categories c ON r.tipo = 'categoria' AND c.id = r.alvo_id LEFT JOIN procedures p ON r.tipo = 'procedimento' AND p.id = r.alvo_id LEFT JOIN campaigns k ON r.tipo = 'campanha' AND k.id = r.alvo_id
            WHERE r.clinic_id = ? ORDER BY r.tipo, alvo", [$clinicId]);
    }

    /** Comissão que vale hoje para cada serviço desta clínica. */
    public static function tableForClinic(array $clinic): array
    {
        $rows = [];
        foreach (Catalog::categories() as $c) {
            $r = self::resolver($clinic, (int)$c['id']);
            $rows[] = ['id' => (int)$c['id'], 'categoria' => $c['nome'], 'pct' => $r['pct'], 'origem' => $r['origem']];
        }
        return $rows;
    }

    /** Mudanças futuras ou recentes que afetam a clínica. */
    public static function changesForClinic(array $clinic): array
    {
        return DB::all("SELECT * FROM commission_changes WHERE aplicada <> 2 AND (
                          (escopo = 'clinica' AND referencia_id IN (?, ?))
                       OR (escopo IN ('cl_categoria','cl_procedimento','cl_campanha') AND clinic_id IN (?, ?))
                       OR (escopo = 'padrao')
                       OR (escopo = 'categoria' AND referencia_id IN (
                             SELECT category_id FROM offers WHERE clinic_id = ? UNION SELECT category_id FROM clinic_services WHERE clinic_id = ?)))
                        ORDER BY vigencia DESC LIMIT 30", [$clinic['id'], (int)($clinic['matriz_id'] ?? 0), $clinic['id'], (int)($clinic['matriz_id'] ?? 0), $clinic['id'], $clinic['id']]);
    }

    /** Conta completa de uma venda, para o administrador testar antes de negociar. */
    public static function simular(array $clinic, ?int $categoryId, ?int $procedureId, float $preco, ?float $pct = null): array
    {
        $r = $pct !== null ? ['pct' => $pct, 'origem' => 'Taxa digitada na simulação', 'nivel' => 'simulada'] : self::resolver($clinic, $categoryId, $procedureId);
        $com = round($preco * $r['pct'] / 100, 2);
        $t = Tarifas::avaliar($preco, $com);
        return $r + ['preco' => $preco, 'comissao' => $com, 'clinica' => round($preco - $com - $t['ajuste'], 2), 'tarifas' => Tarifas::tabela($preco), 'avaliacao' => $t];
    }
}
