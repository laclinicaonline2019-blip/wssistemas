<?php
declare(strict_types=1);

/** Cadastro das ofertas de uma clínica. Usado pela tela e pela planilha: as mesmas regras valem nos dois. */
final class Ofertas
{
    public const TIPOS = ['procedimento' => 'Procedimento', 'pacote' => 'Pacote de procedimentos', 'sessoes' => 'Pacote de sessões'];

    /**
     * Valida e monta os campos.
     * @param array $in procedure_id ou procedimento (nome), category_id, tipo, titulo, doctor_id, specialty_id, preco_cheio, preco, promo_*, estoque, ...
     * @param bool $sugerir cria a sugestão no catálogo quando o procedimento não existe (na prévia da planilha, não)
     */
    public static function montar(array $clinic, ?array $old, array $in, bool $sugerir = true): array
    {
        $t = fn($k, $n = 5000) => mb_substr(trim((string)($in[$k] ?? '')), 0, $n) ?: null;
        $tipo = isset(self::TIPOS[$in['tipo'] ?? '']) ? $in['tipo'] : 'procedimento';
        $sess = max(1, min(200, (int)($in['sessoes'] ?? 1) ?: 1));
        if ($tipo === 'procedimento' && $sess > 1) $tipo = 'sessoes';
        if ($tipo === 'sessoes' && $sess < 2) throw new RuntimeException('Pacote de sessões: informe quantas sessões (2 ou mais).');
        $cat = DB::one('SELECT * FROM categories WHERE id = ?', [(int)($in['category_id'] ?? 0)]);
        $proc = null; $novo = false;
        if (!empty($in['procedure_id'])) {
            $proc = DB::one("SELECT * FROM procedures WHERE id = ? AND status <> 'recusado'", [(int)$in['procedure_id']]);
            if (!$proc || (!(int)$proc['ativo'] && (int)$proc['id'] !== (int)($old['procedure_id'] ?? 0))) throw new RuntimeException('Escolha um procedimento do catálogo.');
        } elseif ($t('procedimento') !== null) {
            $proc = Procedimentos::achar($t('procedimento'), $cat ? (int)$cat['id'] : null);
            if (!$proc && $tipo !== 'pacote') {
                if (!$cat) throw new RuntimeException('"' . $t('procedimento', 80) . '" não está no catálogo. Informe a categoria para sugerir a inclusão.');
                Contatos::exigir(['Procedimento' => $t('procedimento')]);
                if (mb_strlen($t('procedimento')) < 4) throw new RuntimeException('Dê um nome claro ao procedimento.');
                $novo = true;
                if ($sugerir) $proc = Procedimentos::sugerir($t('procedimento', 190), (int)$cat['id'], (int)$clinic['id']);
            }
        }
        if ($proc && $tipo !== 'pacote') $cat = DB::one('SELECT * FROM categories WHERE id = ?', [$proc['category_id']]);
        if (!$cat || (!(int)$cat['ativo'] && $cat['situacao'] === 'aprovada')) throw new RuntimeException('Escolha a categoria.');
        if (!$proc && !$novo && $tipo !== 'pacote') throw new RuntimeException('Escolha o procedimento no catálogo ou sugira um novo.');

        // Procedimento tem um nome só para todas as clínicas; pacote tem nome próprio
        $titulo = $tipo === 'pacote' ? ($t('titulo', 190) ?? $t('procedimento', 190) ?? '') : ($proc['nome'] ?? $t('procedimento', 190)) . ($tipo === 'sessoes' ? ' (' . $sess . ' sessões)' : '');
        if (mb_strlen($titulo) < 4) throw new RuntimeException('Dê um nome claro ao pacote.');
        if ($tipo === 'pacote' && $t('itens_pacote') === null) throw new RuntimeException('Liste o que está incluso no pacote, um item por linha.');

        $doc = (int)($in['doctor_id'] ?? 0) ? DB::one('SELECT * FROM doctors WHERE id = ? AND clinic_id = ?', [(int)$in['doctor_id'], $clinic['id']]) : null;
        $exige = (int)($proc['exige_habilitacao'] ?? $cat['exige_habilitacao']);
        if ($exige && (!$doc || trim((string)$doc['conselho']) === '')) throw new RuntimeException('Este serviço exige profissional habilitado: escolha o profissional responsável com o registro no conselho (CRO, CRM, CREFITO, CRBM, COREN...). Cadastre-o em Profissionais.');
        $hab = 'ok';
        if ($exige && setting('habilitacao_aprovacao', '1') === '1') {
            $mesma = $old && $old['habilitacao'] !== 'pendente' && (int)$old['doctor_id'] === (int)$doc['id'] && (int)$old['procedure_id'] === (int)($proc['id'] ?? 0);
            $hab = $mesma ? $old['habilitacao'] : (DB::value("SELECT COUNT(*) FROM offers WHERE clinic_id = ? AND doctor_id = ? AND procedure_id = ? AND habilitacao = 'ok'", [$clinic['id'], $doc['id'], (int)($proc['id'] ?? 0)]) ? 'ok' : 'pendente');
        }

        $preco = parse_money($in['preco'] ?? ''); $cheio = parse_money($in['preco_cheio'] ?? '');
        if ($cheio <= 0) $cheio = $preco;
        if ($preco < 1) throw new RuntimeException('Informe o preço Facilit (valor que o paciente paga).');
        if ($preco > 500000) throw new RuntimeException('Preço alto demais. Confira o valor.');
        if ($preco > $cheio) throw new RuntimeException('O preço Facilit não pode ser maior que o preço de balcão.');
        $est = trim((string)($in['estoque'] ?? ''));
        if ($est !== '' && !ctype_digit($est)) throw new RuntimeException('Vagas: use um número inteiro ou deixe vazio.');
        $d = ['category_id' => (int)$cat['id'], 'procedure_id' => $proc ? (int)$proc['id'] : null, 'tipo' => $tipo, 'titulo' => $titulo, 'slug' => slugify($titulo),
            'specialty_id' => (int)($in['specialty_id'] ?? 0) ?: null, 'doctor_id' => $doc ? (int)$doc['id'] : null, 'habilitacao' => $hab,
            'descricao' => $t('descricao'), 'itens_pacote' => $t('itens_pacote'), 'preparo' => $t('preparo') ?? ($old ? null : ($proc['preparo'] ?? null)), 'prazo_resultado' => $t('prazo_resultado', 100), 'disponibilidade' => $t('disponibilidade', 250),
            'requer_agendamento' => (int)(bool)($in['requer_agendamento'] ?? 1), 'preco_cheio' => $cheio, 'preco' => $preco, 'preco_normal' => null, 'estoque' => $est === '' ? null : (int)$est,
            'validade_dias' => max(7, min(365, (int)($in['validade_dias'] ?? 60) ?: 60)), 'sessoes' => $sess, 'ativo' => (int)(bool)($in['ativo'] ?? 1)];
        Contatos::exigir(['Nome' => $titulo, 'Descrição' => $d['descricao'], 'Itens do pacote' => $d['itens_pacote'], 'Preparo' => $d['preparo'], 'Prazo do resultado' => $d['prazo_resultado'], 'Disponibilidade' => $d['disponibilidade']]);
        return $d + Promos::ler($old ? (int)$old['id'] : null, $preco, $in['promo_preco'] ?? '', $in['promo_inicio'] ?? '', $in['promo_fim'] ?? '');
    }

    public static function gravar(array $clinic, ?array $old, array $d): int
    {
        return DB::tx(function () use ($clinic, $old, $d) {
            $d['updated_at'] = now();
            if ($old) { $id = (int)$old['id']; DB::update('offers', $d, 'id = :id', ['id' => $id]); }
            else $id = DB::insert('offers', $d + ['clinic_id' => $clinic['id'], 'created_at' => now()]);
            if (!DB::value('SELECT COUNT(*) FROM clinic_services WHERE clinic_id = ? AND category_id = ?', [$clinic['id'], $d['category_id']])) DB::insert('clinic_services', ['clinic_id' => $clinic['id'], 'category_id' => $d['category_id']]);
            Promos::registrar($id, (float)$d['preco'], (float)$d['preco_cheio'], $d['promo_preco'] !== null ? (float)$d['promo_preco'] : null);
            if ($d['habilitacao'] === 'pendente' && ($old['habilitacao'] ?? '') !== 'pendente') Auth::avisarAdmins('Conferir habilitação profissional: ' . $clinic['nome'] . ' — ' . $d['titulo'], 'admin/procedimentos?status=habilitacao', 'catalogo');
            Promos::aplicar();
            return $id;
        });
    }

    /** Por que esta oferta ainda não aparece no site (ou null). */
    public static function pendencia(array $o): ?string
    {
        if ($o['habilitacao'] === 'pendente') return 'Aguardando conferência da habilitação profissional';
        if ($o['habilitacao'] === 'recusada') return 'Habilitação profissional não aceita';
        if (($o['proc_status'] ?? 'aprovado') === 'pendente') return 'Procedimento novo: aguardando aprovação no catálogo';
        if (($o['proc_status'] ?? '') === 'recusado' || (isset($o['proc_ativo']) && !(int)$o['proc_ativo'])) return 'Procedimento fora do catálogo';
        if (isset($o['cat_ativo']) && !(int)$o['cat_ativo']) return 'Categoria aguardando aprovação ou desligada';
        return null;
    }

    /** Com histórico não se apaga: a oferta é só desativada. @return bool apagou de verdade */
    public static function excluir(array $o): bool
    {
        $id = (int)$o['id'];
        $usos = (int)DB::value('SELECT (SELECT COUNT(*) FROM order_items WHERE offer_id = ?) + (SELECT COUNT(*) FROM campaign_items WHERE offer_id = ?) + (SELECT COUNT(*) FROM quote_items WHERE offer_id = ?)', [$id, $id, $id]);
        if ($usos) { DB::update('offers', ['ativo' => 0, 'updated_at' => now()], 'id = :id', ['id' => $id]); return false; }
        DB::tx(function () use ($id) { DB::run('DELETE FROM price_history WHERE offer_id = ?', [$id]); DB::run('DELETE FROM offers WHERE id = ?', [$id]); });
        return true;
    }
}
