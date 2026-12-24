<?php
declare(strict_types=1);

/** Importação de ofertas (clínica) ou do catálogo mestre (administrador): lê, mostra a prévia, e só grava depois da confirmação. */
final class Importacao
{
    public const OFERTAS = ['procedimento' => 'Procedimento', 'categoria' => 'Categoria', 'tipo' => 'Tipo', 'preco_cheio' => 'Preço de balcão', 'preco' => 'Preço Facilit', 'promo_preco' => 'Preço promocional', 'promo_fim' => 'Promoção até', 'sessoes' => 'Sessões',
        'estoque' => 'Vagas', 'validade_dias' => 'Validade (dias)', 'profissional' => 'Profissional', 'descricao' => 'Descrição', 'itens_pacote' => 'Itens do pacote', 'preparo' => 'Preparo', 'prazo_resultado' => 'Prazo do resultado', 'ativo' => 'Ativo'];
    public const CATALOGO = ['nome' => 'Procedimento', 'categoria' => 'Categoria', 'sinonimos' => 'Sinônimos', 'descricao' => 'Descrição', 'preparo' => 'Preparo'];

    private static function achaCategoria(string $n): ?array
    {
        static $cs = null;
        $cs ??= DB::all('SELECT * FROM categories WHERE ativo = 1');
        $k = Procedimentos::chave($n);
        if ($k !== '') foreach ($cs as $c) foreach ([$c['nome'], $c['slug'], ...explode(',', (string)$c['sinonimos'])] as $x) if (Procedimentos::chave($x) === $k) return $c;
        return null;
    }

    /** Liga o título de cada coluna ao campo, aceitando acento, maiúscula e pequenas variações. */
    private static function colunas(array $cab, array $campos): array
    {
        $outros = ['preco balcao' => 'preco_cheio', 'preco cheio' => 'preco_cheio', 'preco' => 'preco', 'valor' => 'preco', 'preco site' => 'preco', 'promocao' => 'promo_preco', 'validade' => 'validade_dias', 'nome' => isset($campos['nome']) ? 'nome' : 'procedimento', 'exame' => 'procedimento', 'quantidade' => 'estoque', 'medico' => 'profissional'];
        $m = [];
        foreach ($cab as $i => $t) {
            $k = str_replace('-', ' ', slugify((string)$t));
            foreach ($campos as $c => $r) if ($k === str_replace('-', ' ', slugify($r)) || $k === str_replace('_', ' ', $c)) $m[$c] ??= $i;
            if (isset($outros[$k])) $m[$outros[$k]] ??= $i;
        }
        return $m;
    }

    /** Lê o arquivo e guarda a prévia. Nada é gravado nas ofertas aqui. @return int número da importação */
    public static function previa(string $tipo, ?array $clinic, string $arquivo, string $nome): int
    {
        $campos = $tipo === 'catalogo' ? self::CATALOGO : self::OFERTAS;
        $l = Planilha::ler($arquivo, $nome);
        $col = self::colunas(array_shift($l), $campos);
        foreach ($tipo === 'catalogo' ? ['nome', 'categoria'] : ['procedimento', 'preco'] as $c) if (!isset($col[$c])) throw new RuntimeException('Falta a coluna "' . $campos[$c] . '". Baixe a planilha modelo e mantenha os títulos.');
        $linhas = []; $vistos = [];
        foreach ($l as $n => $r) {
            $x = [];
            foreach ($col as $c => $i) $x[$c] = mb_substr(trim((string)($r[$i] ?? '')), 0, 2000);
            $linhas[] = ($tipo === 'catalogo' ? self::linhaCatalogo($x, $vistos) : self::linhaOferta($clinic, $x, $vistos)) + ['linha' => $n + 2, 'dados' => $x];
        }
        return DB::insert('import_batches', ['tipo' => $tipo, 'clinic_id' => $clinic['id'] ?? null, 'user_id' => Auth::id(), 'arquivo' => mb_substr($nome, 0, 150), 'linhas' => json_encode($linhas, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'created_at' => now()] + self::contar($linhas));
    }

    private static function contar(array $l): array
    {
        $n = array_count_values(array_column($l, 'acao'));
        return ['criados' => $n['criar'] ?? 0, 'atualizados' => $n['atualizar'] ?? 0, 'rejeitados' => $n['rejeitar'] ?? 0];
    }

    private static function entrada(array $clinic, array $x): array
    {
        $in = $x;
        foreach (['preco', 'preco_cheio', 'promo_preco'] as $k) if (isset($in[$k])) {
            $in[$k] = Planilha::numero($in[$k]);
            if ($in[$k] !== '' && !preg_match('/^\d{1,3}(\.\d{3})*(,\d{1,2})?$|^\d+([.,]\d{1,2})?$/', $in[$k])) throw new RuntimeException(self::OFERTAS[$k] . ' inválido: "' . mb_substr($x[$k], 0, 30) . '".');
        }
        if (!empty($in['promo_fim']) && ($in['promo_fim'] = Planilha::data($in['promo_fim'])) === 'inválida') throw new RuntimeException('Data da promoção inválida. Use dia/mês/ano.');
        foreach (['sessoes', 'estoque', 'validade_dias'] as $k) if (($in[$k] ?? '') !== '' && !preg_match('/^\d{1,5}(\.0+)?$/', $in[$k])) throw new RuntimeException(self::OFERTAS[$k] . ': use um número inteiro.');
        foreach (['sessoes', 'estoque', 'validade_dias'] as $k) if (($in[$k] ?? '') !== '') $in[$k] = (string)(int)$in[$k];
        $t = Procedimentos::chave($in['tipo'] ?? '');
        $in['tipo'] = str_contains($t, 'sessao') ? 'sessoes' : (str_contains($t, 'pacote') ? 'pacote' : 'procedimento');
        $in['itens_pacote'] = str_replace(['|', ';'], "\n", $in['itens_pacote'] ?? '');
        $in['titulo'] = $in['procedimento'];
        $in['ativo'] = in_array(mb_strtolower($in['ativo'] ?? ''), ['não', 'nao', 'n', '0', 'inativo'], true) ? 0 : 1;
        if (($in['categoria'] ?? '') !== '') {
            $c = self::achaCategoria($in['categoria']);
            if (!$c) throw new RuntimeException('Categoria "' . mb_substr($in['categoria'], 0, 60) . '" não existe.');
            $in['category_id'] = $c['id'];
        }
        if (($in['profissional'] ?? '') !== '') {
            foreach (DB::all('SELECT id, nome FROM doctors WHERE clinic_id = ? AND ativo = 1', [$clinic['id']]) as $d) if (Procedimentos::chave($d['nome']) === Procedimentos::chave($in['profissional'])) $in['doctor_id'] = $d['id'];
            if (empty($in['doctor_id'])) throw new RuntimeException('Profissional "' . mb_substr($in['profissional'], 0, 60) . '" não está cadastrado.');
        }
        return $in;
    }

    /** A mesma oferta: mesmo procedimento, tipo e número de sessões (ou, no pacote, o mesmo nome). */
    private static function existente(array $clinic, array $d): ?array
    {
        return $d['procedure_id'] && $d['tipo'] !== 'pacote'
            ? DB::one('SELECT * FROM offers WHERE clinic_id = ? AND procedure_id = ? AND tipo = ? AND sessoes = ? ORDER BY ativo DESC, id LIMIT 1', [$clinic['id'], $d['procedure_id'], $d['tipo'], $d['sessoes']])
            : DB::one('SELECT * FROM offers WHERE clinic_id = ? AND tipo = ? AND slug = ? ORDER BY ativo DESC, id LIMIT 1', [$clinic['id'], $d['tipo'], $d['slug']]);
    }

    /** O que a planilha não traz continua como está na oferta. */
    private static function completar(array $in, array $x, array $old): array
    {
        $o = $old; $o['preco'] = $old['preco_normal'] ?? $old['preco'];
        foreach (['preco', 'preco_cheio', 'promo_preco'] as $k) $o[$k] = $o[$k] !== null ? number_format((float)$o[$k], 2, ',', '') : '';
        foreach (self::OFERTAS as $c => $r) if (!isset($x[$c]) || $x[$c] === '') unset($in[$c]);
        $r = array_intersect_key($o, array_flip(['preco_cheio', 'preco', 'promo_preco', 'promo_inicio', 'promo_fim', 'estoque', 'validade_dias', 'doctor_id', 'specialty_id', 'descricao', 'itens_pacote', 'preparo', 'prazo_resultado', 'disponibilidade', 'requer_agendamento', 'ativo', 'sessoes', 'category_id', 'tipo']));
        if (isset($in['preco']) && !isset($in['preco_cheio']) && parse_money($in['preco']) > (float)$old['preco_cheio']) $r['preco_cheio'] = $in['preco'];
        return array_filter($in, fn($v) => $v !== null && $v !== '') + $r;
    }

    private static function linhaOferta(array $clinic, array $x, array &$vistos): array
    {
        try {
            if (($x['procedimento'] ?? '') === '') throw new RuntimeException('Falta o nome do procedimento.');
            $in = self::entrada($clinic, $x);
            $d = Ofertas::montar($clinic, null, $in, false);
            $k = $d['tipo'] . '|' . ($d['tipo'] === 'pacote' ? $d['slug'] : Procedimentos::chave($d['titulo'])) . '|' . $d['sessoes'];
            if (isset($vistos[$k])) throw new RuntimeException('Repetido nesta planilha (igual à linha ' . $vistos[$k] . ').');
            $vistos[$k] = count($vistos) + 2;
            $old = self::existente($clinic, $d);
            if ($old) {
                $in = self::completar($in, $x, $old);
                $d = Ofertas::montar($clinic, $old, $in, false);
                $antes = (float)($old['preco_normal'] ?? $old['preco']);
                $obs = $antes !== (float)$d['preco'] ? 'Preço: ' . money($antes) . ' → ' . money($d['preco']) : 'Preço igual';
                return ['acao' => 'atualizar', 'titulo' => $d['titulo'], 'preco' => $d['preco'], 'obs' => $obs, 'oferta' => (int)$old['id']];
            }
            $novo = !$d['procedure_id'] && $d['tipo'] !== 'pacote';
            return ['acao' => 'criar', 'titulo' => $d['titulo'], 'preco' => $d['preco'], 'obs' => $novo ? 'Procedimento novo: aparece no site depois da aprovação no catálogo' : ($d['habilitacao'] === 'pendente' ? 'Aguarda conferência da habilitação' : '')];
        } catch (RuntimeException $e) {
            return ['acao' => 'rejeitar', 'titulo' => $x['procedimento'] ?? '', 'preco' => null, 'obs' => $e->getMessage()];
        }
    }

    private static function linhaCatalogo(array $x, array &$vistos): array
    {
        try {
            if (mb_strlen($x['nome']) < 4) throw new RuntimeException('Falta o nome do procedimento.');
            $c = self::achaCategoria($x['categoria']);
            if (!$c) throw new RuntimeException('Categoria "' . mb_substr($x['categoria'], 0, 60) . '" não existe. Crie-a antes.');
            $k = Procedimentos::chave($x['nome']);
            if (isset($vistos[$k])) throw new RuntimeException('Repetido nesta planilha.');
            $vistos[$k] = 1;
            $p = Procedimentos::achar($x['nome'], (int)$c['id']);
            if ($p) return ['acao' => 'atualizar', 'titulo' => $p['nome'], 'preco' => null, 'obs' => 'Já existe: junta sinônimos e completa o que falta', 'oferta' => (int)$p['id']];
            $s = Procedimentos::parecidos($x['nome']);
            return ['acao' => 'criar', 'titulo' => $x['nome'], 'preco' => null, 'obs' => $s ? 'Parecido com "' . $s[0]['nome'] . '": confira se não é o mesmo' : ''];
        } catch (RuntimeException $e) {
            return ['acao' => 'rejeitar', 'titulo' => $x['nome'], 'preco' => null, 'obs' => $e->getMessage()];
        }
    }

    /** Grava a prévia confirmada. Cada linha é conferida de novo; uma linha com erro não impede as outras. */
    public static function confirmar(array $b, ?array $clinic): array
    {
        if (!DB::run("UPDATE import_batches SET status = 'gravando' WHERE id = ? AND status = 'previa'", [$b['id']])->rowCount()) throw new RuntimeException('Esta planilha já foi importada.');
        @set_time_limit(180);
        $linhas = json_decode($b['linhas'], true);
        foreach ($linhas as &$l) {
            if ($l['acao'] === 'rejeitar') continue;
            try {
                if ($b['tipo'] === 'catalogo') self::gravarCatalogo($l);
                else {
                    $in = self::entrada($clinic, $l['dados']);
                    $d = Ofertas::montar($clinic, null, $in);
                    if ($old = self::existente($clinic, $d)) $d = Ofertas::montar($clinic, $old, self::completar($in, $l['dados'], $old));
                    Ofertas::gravar($clinic, $old, $d);
                    $l['acao'] = $old ? 'atualizar' : 'criar';
                }
            } catch (RuntimeException $e) {
                $l['acao'] = 'rejeitar'; $l['obs'] = $e->getMessage();
            }
        }
        unset($l);
        DB::update('import_batches', ['status' => 'importada', 'linhas' => json_encode($linhas, JSON_UNESCAPED_UNICODE), 'confirmado_em' => now()] + self::contar($linhas), 'id = :id', ['id' => $b['id']]);
        Security::audit('importacao', $b['clinic_id'] ? 'clinic' : 'catalogo', $b['clinic_id'] ? (int)$b['clinic_id'] : null, self::contar($linhas) + ['arquivo' => $b['arquivo']]);
        return self::contar($linhas);
    }

    private static function gravarCatalogo(array $l): void
    {
        $x = $l['dados'] + ['sinonimos' => '', 'descricao' => '', 'preparo' => ''];
        $c = self::achaCategoria($x['categoria']);
        if ($p = Procedimentos::achar($x['nome'], (int)$c['id'])) {
            $s = array_unique(array_filter(array_map('trim', explode(',', $p['sinonimos'] . ',' . str_replace(';', ',', $x['sinonimos']) . ($p['nome'] !== $x['nome'] ? ',' . $x['nome'] : '')))));
            DB::update('procedures', ['sinonimos' => implode(', ', $s) ?: null, 'descricao' => $p['descricao'] ?: ($x['descricao'] ?: null), 'preparo' => $p['preparo'] ?: ($x['preparo'] ?: null), 'updated_at' => now()], 'id = :id', ['id' => $p['id']]);
            return;
        }
        DB::insert('procedures', ['category_id' => $c['id'], 'nome' => mb_substr($x['nome'], 0, 190), 'slug' => Procedimentos::slugLivre($x['nome']), 'chave' => Procedimentos::chave($x['nome']), 'sinonimos' => str_replace(';', ',', $x['sinonimos']) ?: null, 'descricao' => $x['descricao'] ?: null, 'preparo' => $x['preparo'] ?: null,
            'requer_avaliacao' => $c['requer_avaliacao'], 'exige_habilitacao' => $c['exige_habilitacao'], 'permite_campanha' => $c['permite_campanha'], 'aviso' => $c['aviso'], 'status' => 'aprovado', 'created_at' => now()]);
    }

    public static function modelo(string $tipo, string $formato): never
    {
        $campos = array_values($tipo === 'catalogo' ? self::CATALOGO : self::OFERTAS);
        $ex = $tipo === 'catalogo'
            ? [['Hemograma Completo', 'Exames laboratoriais', 'hemograma, exame de sangue', 'Avalia as células do sangue.', 'Não precisa de jejum.']]
            : [['Hemograma Completo', 'Exames laboratoriais', 'Procedimento', '45,00', '25,00', '', '', '', '', '60', '', 'Coleta sem hora marcada.', '', '', '1 dia útil', 'Sim'],
                ['Check-up básico', 'Pacotes de exames', 'Pacote', '180,00', '99,00', '', '', '', '20', '60', '', '', 'Hemograma | Glicemia | Colesterol', '', '', 'Sim'],
                ['Sessão Individual de Fisioterapia', 'Fisioterapia', 'Sessões', '900,00', '550,00', '', '', '10', '', '120', '', '', '', '', '', 'Sim']];
        if ($formato === 'csv') csv_out('modelo-' . $tipo, $campos, $ex);
        Planilha::baixar('modelo-' . $tipo, [$campos, ...$ex], $tipo === 'catalogo' ? [['Coluna', 'O que escrever'], ['Procedimento', 'Nome oficial, sem abreviação'], ['Categoria', 'Uma categoria já criada'], ['Sinônimos', 'Separados por vírgula'], ['Descrição e Preparo', 'Opcionais']]
            : [['Coluna', 'O que escrever'], ['Procedimento', 'Nome do catálogo (abreviações como USG e RX são reconhecidas). Nome novo vira sugestão.'], ['Categoria', 'Obrigatória só para procedimento novo ou pacote'], ['Tipo', 'Procedimento, Pacote ou Sessões'], ['Preço Facilit', 'Obrigatório. Ex.: 89,90'],
                ['Preço promocional e Promoção até', 'Opcionais, sempre juntos. Data: 31/12/2026'], ['Vagas', 'Vazio = sem limite'], ['Itens do pacote', 'Separados por |'], ['Profissional', 'Nome igual ao do cadastro; obrigatório em odontologia e estética'], ['Ativo', 'Sim ou Não'], ['Apague as linhas de exemplo', 'antes de enviar']]);
    }
}
