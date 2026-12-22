<?php
declare(strict_types=1);

/**
 * Comissão da plataforma.
 * Ordem de prioridade: comissão negociada com a clínica > comissão do serviço (categoria) > comissão padrão (15%).
 *
 * O admin agenda a mudança com uma data de vigência. As clínicas afetadas são avisadas no
 * painel na hora; a nova taxa passa a valer na data escolhida. Pedidos já feitos mantêm
 * a comissão do momento da compra.
 */
final class Commission
{
    /**
     * @param string     $escopo  'padrao' | 'categoria' | 'clinica'
     * @param float|null $novo    null = voltar a usar o padrão (para categoria/clínica)
     */
    public static function schedule(string $escopo, ?int $refId, ?float $novo, string $vigencia, string $motivo = ''): ?string
    {
        $padrao = (float)setting('comissao_padrao', 15);
        [$desc, $atual, $afetadas, $sujeito] = match ($escopo) {
            'padrao' => ['Comissão padrão da plataforma', $padrao,
                array_column(DB::all('SELECT id FROM clinics WHERE commission_pct IS NULL'), 'id'), 'A comissão padrão da plataforma'],
            'categoria' => (function () use ($refId, $padrao) {
                $c = DB::one('SELECT * FROM categories WHERE id = ?', [$refId]);
                $ids = array_column(DB::all('SELECT DISTINCT cl.id FROM clinics cl WHERE cl.commission_pct IS NULL AND (
                         EXISTS (SELECT 1 FROM offers o WHERE o.clinic_id = cl.id AND o.category_id = ?) OR
                         EXISTS (SELECT 1 FROM clinic_services s WHERE s.clinic_id = cl.id AND s.category_id = ?))', [$refId, $refId]), 'id');
                return ['Serviço: ' . $c['nome'], $c['commission_pct'] !== null ? (float)$c['commission_pct'] : null, $ids, 'A comissão de "' . $c['nome'] . '"'];
            })(),
            'clinica' => (function () use ($refId) {
                $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$refId]);
                return ['Clínica: ' . $c['nome'], $c['commission_pct'] !== null ? (float)$c['commission_pct'] : null, [$refId], 'A comissão da sua clínica'];
            })(),
        };
        $mesmo = ($atual === null && $novo === null) || ($atual !== null && $novo !== null && abs($atual - $novo) < 0.001);
        if ($mesmo) return null;

        $vig = strtotime($vigencia) ?: time();
        $vigStr = date('Y-m-d H:i:s', max($vig, time() - 60));
        DB::insert('commission_changes', [
            'escopo' => $escopo, 'referencia_id' => $refId, 'descricao' => $desc,
            'pct_anterior' => $atual, 'pct_novo' => $novo, 'vigencia' => $vigStr, 'aplicada' => 0,
            'admin_id' => Auth::id(), 'created_at' => now(),
        ]);
        $de = pct($atual ?? $padrao);
        $para = pct($novo ?? $padrao);
        $quando = $vig <= time() ? 'a partir de agora' : 'a partir de ' . date_br($vigStr, false);
        $texto = "$sujeito vai de $de para $para $quando." . ($motivo ? " Motivo: $motivo" : '');
        foreach ($afetadas as $cid) notify(null, (int)$cid, mb_substr($texto, 0, 255), 'painel/comissoes', 'comissao');
        self::applyDue();
        return $texto;
    }

    /** Aplica as mudanças cuja vigência chegou (chamado a cada requisição, é barato). */
    public static function applyDue(): void
    {
        foreach (DB::all('SELECT * FROM commission_changes WHERE aplicada = 0 AND vigencia <= ? ORDER BY vigencia, id', [now()]) as $ch) {
            match ($ch['escopo']) {
                'padrao' => set_setting('comissao_padrao', (string)(float)$ch['pct_novo']),
                'categoria' => DB::update('categories', ['commission_pct' => $ch['pct_novo']], 'id = :id', ['id' => $ch['referencia_id']]),
                'clinica' => DB::update('clinics', ['commission_pct' => $ch['pct_novo']], 'id = :id', ['id' => $ch['referencia_id']]),
                default => null,
            };
            DB::update('commission_changes', ['aplicada' => 1], 'id = :id', ['id' => $ch['id']]);
        }
    }

    /** Comissão que vale hoje para cada serviço desta clínica. */
    public static function tableForClinic(array $clinic): array
    {
        $rows = [];
        foreach (Catalog::categories() as $c) {
            $rows[] = [
                'categoria' => $c['nome'],
                'pct' => Orders::commissionPct($clinic, $c['commission_pct'] !== null ? (float)$c['commission_pct'] : null),
                'origem' => $clinic['commission_pct'] !== null ? 'Negociada com a sua clínica' : ($c['commission_pct'] !== null ? 'Taxa do serviço' : 'Padrão da plataforma'),
            ];
        }
        return $rows;
    }

    /** Mudanças futuras ou recentes que afetam a clínica. */
    public static function changesForClinic(array $clinic): array
    {
        return DB::all("SELECT * FROM commission_changes WHERE
                          (escopo = 'clinica' AND referencia_id = ?)
                       OR (escopo = 'padrao')
                       OR (escopo = 'categoria' AND referencia_id IN (
                             SELECT category_id FROM offers WHERE clinic_id = ? UNION SELECT category_id FROM clinic_services WHERE clinic_id = ?))
                        ORDER BY vigencia DESC LIMIT 30", [$clinic['id'], $clinic['id'], $clinic['id']]);
    }
}
