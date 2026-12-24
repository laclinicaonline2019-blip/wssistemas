<?php
declare(strict_types=1);

/**
 * Campanhas promocionais das clínicas (carrossel da página inicial).
 * Limite por dia: conta toda campanha criada no dia, inclusive removida ou reprovada. Para acertar algo, edita-se a mesma campanha.
 */
final class Campanhas
{
    public const STATUS = ['pendente' => ['Aguardando aprovação', 'warn'], 'aprovada' => ['Aprovada', 'ok'], 'reprovada' => ['Reprovada', 'bad'], 'suspensa' => ['Suspensa', 'bad'],
        'removida' => ['Removida', 'muted'], 'agendada' => ['Agendada', 'info'], 'no_ar' => ['No ar', 'ok'], 'encerrada' => ['Encerrada', 'muted']];

    public static function moderada(): bool { return setting('campanha_aprovacao', '1') === '1'; }

    public static function limite(array $clinic): int
    {
        return $clinic['campanha_limite'] !== null ? (int)$clinic['campanha_limite'] : (int)setting('campanha_limite_dia', 1);
    }

    /** O administrador diz, por categoria e por procedimento, o que pode entrar em campanha. */
    public static function permitida(array $oferta): bool
    {
        return (bool)DB::value('SELECT c.permite_campanha * COALESCE((SELECT p.permite_campanha FROM procedures p WHERE p.id = ?), 1) FROM categories c WHERE c.id = ?', [(int)$oferta['procedure_id'], (int)$oferta['category_id']]);
    }

    public static function hoje(int $clinicId): int
    {
        return (int)DB::value('SELECT COUNT(*) FROM campaigns WHERE clinic_id = ? AND dia = ?', [$clinicId, date('Y-m-d')]);
    }

    public static function situacao(array $c): string
    {
        if ($c['status'] !== 'aprovada') return $c['status'];
        return $c['fim'] < now() ? 'encerrada' : ($c['inicio'] > now() ? 'agendada' : 'no_ar');
    }

    public static function find(int $id): ?array
    {
        return DB::one('SELECT k.*, cl.nome AS clinica, cl.slug AS clinica_slug, cl.bairro, cl.cidade FROM campaigns k JOIN clinics cl ON cl.id = k.clinic_id WHERE k.id = ?', [$id]);
    }

    public static function itens(int $id, bool $soAtivos = false): array
    {
        return DB::all('SELECT i.*, o.titulo, o.slug, o.sessoes, o.validade_dias, o.preparo, o.itens_pacote, o.estoque, o.ativo AS oferta_ativa, o.preco AS preco_site, c.nome AS categoria, c.icone AS categoria_icone, c.slug AS categoria_slug, c.imagem AS categoria_imagem
            FROM campaign_items i JOIN offers o ON o.id = i.offer_id JOIN categories c ON c.id = o.category_id
            WHERE i.campaign_id = ?' . ($soAtivos ? ' AND i.ativo = 1 AND ' . Catalog::visivelSql() : '') . ' ORDER BY (i.preco_regular - i.preco_promo) / i.preco_regular DESC, i.id', [$id]);
    }

    public static function restam(array $i): ?int
    {
        $a = $i['quantidade'] !== null ? max(0, (int)$i['quantidade'] - (int)$i['reservados']) : null;
        $b = $i['estoque'] !== null ? (int)$i['estoque'] : null;
        return $a === null ? $b : ($b === null ? $a : min($a, $b));
    }

    /* ---------- Vitrine ---------- */

    /** Cidade e bairro escolhidos pelo cliente (na tela, ou os do cadastro). */
    public static function local(): array
    {
        if (isset($_GET['cidade']) || isset($_GET['bairro'])) {
            $t = fn($k) => is_string($_GET[$k] ?? null) ? mb_substr(trim($_GET[$k]), 0, 100) : '';
            $_SESSION['local'] = ['cidade' => $t('cidade'), 'bairro' => $t('bairro')];
        }
        $u = Auth::user();
        return $_SESSION['local'] ?? ['cidade' => (string)($u['cidade'] ?? ''), 'bairro' => (string)($u['bairro'] ?? '')];
    }

    private static function noAr(): string
    {
        return "k.status = 'aprovada' AND k.inicio <= :a1 AND k.fim >= :a2 AND " . Catalog::sellableClinicSql() . "
            AND EXISTS (SELECT 1 FROM campaign_items i JOIN offers o ON o.id = i.offer_id WHERE i.campaign_id = k.id AND i.ativo = 1 AND " . Catalog::visivelSql() . "
                AND (i.quantidade IS NULL OR i.reservados < i.quantidade) AND (o.estoque IS NULL OR o.estoque > 0))";
    }

    /** Campanhas no ar: primeiro o bairro escolhido, depois a cidade, depois as demais. Destaques e patrocinadas sobem dentro de cada grupo. */
    public static function vitrine(array $local, int $pular = 0, int $qtd = 0, array $f = []): array
    {
        $p = ['a1' => now(), 'a2' => now()];
        $w = self::noAr();
        foreach (['cidade', 'bairro'] as $k) if (!empty($f[$k])) { $w .= " AND cl.$k = :f$k"; $p["f$k"] = $f[$k]; }
        if (!empty($f['clinica'])) { $w .= ' AND k.clinic_id = :fclin'; $p['fclin'] = (int)$f['clinica']; }
        if (!empty($f['procedimento'])) { $w .= ' AND EXISTS (SELECT 1 FROM campaign_items i3 JOIN offers o3 ON o3.id = i3.offer_id JOIN procedures p3 ON p3.id = o3.procedure_id WHERE i3.campaign_id = k.id AND i3.ativo = 1 AND p3.slug = :proc)'; $p['proc'] = $f['procedimento']; }
        if (!empty($f['categoria'])) { $w .= ' AND EXISTS (SELECT 1 FROM campaign_items i2 JOIN offers o2 ON o2.id = i2.offer_id JOIN categories c2 ON c2.id = o2.category_id WHERE i2.campaign_id = k.id AND i2.ativo = 1 AND c2.slug = :cat)'; $p['cat'] = $f['categoria']; }
        $total = (int)DB::value("SELECT COUNT(*) FROM campaigns k JOIN clinics cl ON cl.id = k.clinic_id WHERE $w", $p);
        $max = (int)setting('carrossel_max', 0);
        if ($max && !$f) $total = min($total, $max);
        $qtd = min($qtd ?: $total, max(0, $total - $pular));
        if ($qtd <= 0) return ['itens' => [], 'total' => $total];
        $patro = setting('campanha_patrocinio', '1') === '1' ? 'CASE WHEN k.patrocinada_ate >= :hoje THEN 1 ELSE 0 END' : '0';
        $rows = DB::all("SELECT k.*, cl.nome AS clinica, cl.slug AS clinica_slug, cl.bairro, cl.cidade, cl.logo AS clinica_logo, $patro AS patrocinada
            FROM campaigns k JOIN clinics cl ON cl.id = k.clinic_id WHERE $w
            ORDER BY CASE WHEN cl.bairro = :b AND (cl.cidade = :c1 OR :c2 = '') THEN 0 WHEN cl.cidade = :c3 THEN 1 ELSE 2 END, k.destaque DESC, patrocinada DESC, k.ordem, k.id DESC
            LIMIT $qtd OFFSET $pular", $p + ($patro === '0' ? [] : ['hoje' => date('Y-m-d')]) + ['b' => $local['bairro'], 'c1' => $local['cidade'], 'c2' => $local['cidade'], 'c3' => $local['cidade']]);
        foreach ($rows as &$r) {
            $r['itens'] = array_values(array_filter(self::itens((int)$r['id'], true), fn($i) => self::restam($i) !== 0));
            foreach (['titulo', 'clinica'] as $k) $r[$k] = Contatos::publico($r[$k]);
        }
        return ['itens' => $rows, 'total' => $total];
    }

    public static function publica(int $id): ?array
    {
        $r = DB::one('SELECT k.*, cl.nome AS clinica, cl.slug AS clinica_slug, cl.bairro, cl.cidade FROM campaigns k JOIN clinics cl ON cl.id = k.clinic_id WHERE k.id = :id AND ' . self::noAr(),
            ['id' => $id, 'a1' => now(), 'a2' => now()]);
        if ($r) foreach (['titulo', 'descricao', 'condicoes', 'clinica'] as $k) $r[$k] = Contatos::publico($r[$k]);
        return $r;
    }

    /** Condição promocional em vigor para uma oferta da sacola. */
    public static function condicao(int $campaignId, int $offerId): ?array
    {
        return DB::one('SELECT i.*, k.titulo AS campanha, k.condicoes FROM campaign_items i JOIN campaigns k ON k.id = i.campaign_id JOIN clinics cl ON cl.id = k.clinic_id
            WHERE i.campaign_id = :id AND i.offer_id = :of AND i.ativo = 1 AND (i.quantidade IS NULL OR i.reservados < i.quantidade) AND ' . self::noAr(),
            ['id' => $campaignId, 'of' => $offerId, 'a1' => now(), 'a2' => now()]);
    }

    /** Conta visualização ou clique uma vez por visita e por dia. A própria clínica e o administrador não contam. */
    public static function contar(array $ids, string $campo): void
    {
        if (in_array(Auth::role(), ['admin', 'clinica'], true)) return;
        $dia = date('Y-m-d');
        foreach (array_slice(array_unique(array_map('intval', $ids)), 0, 50) as $id) {
            $k = "$dia-$campo-$id";
            if ($id <= 0 || isset($_SESSION['camp'][$k]) || !DB::value("SELECT COUNT(*) FROM campaigns WHERE id = ? AND status = 'aprovada'", [$id])) continue;
            $_SESSION['camp'][$k] = 1;
            if (DB::driver() === 'sqlite') DB::run("INSERT INTO campaign_stats (campaign_id, dia, $campo) VALUES (?, ?, 1) ON CONFLICT (campaign_id, dia) DO UPDATE SET $campo = $campo + 1", [$id, $dia]);
            else DB::run("INSERT INTO campaign_stats (campaign_id, dia, $campo) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE $campo = $campo + 1", [$id, $dia]);
        }
    }

    /* ---------- Cadastro ---------- */

    /**
     * Cria ou corrige uma campanha. A correção guarda a versão anterior e não muda o que já foi vendido.
     * @param array $d titulo, descricao, condicoes, inicio, fim (AAAA-MM-DD) e itens [offer_id => [regular, promo, quantidade]]
     */
    public static function salvar(array $clinic, ?array $atual, array $d, ?string $imagem, bool $admin): int
    {
        $t = fn($k, $n) => mb_substr(trim((string)($d[$k] ?? '')), 0, $n);
        $n = ['titulo' => $t('titulo', 120), 'descricao' => $t('descricao', 2000) ?: null, 'condicoes' => $t('condicoes', 1000) ?: null];
        if (mb_strlen($n['titulo']) < 5) throw new RuntimeException('Dê um título à campanha (pelo menos 5 letras).');
        Contatos::exigir(['Título' => $n['titulo'], 'Descrição' => $n['descricao'], 'Condições' => $n['condicoes']]);
        $ini = strtotime((string)($d['inicio'] ?? '')); $fim = strtotime($d['fim'] . ' 23:59:59');
        if (!$ini || !$fim || $fim < $ini) throw new RuntimeException('Confira o período: o fim precisa ser igual ou depois do início.');
        if ($fim < time()) throw new RuntimeException('O fim da campanha precisa ser de hoje em diante.');
        if (!$atual && $ini < strtotime('today')) throw new RuntimeException('A campanha começa de hoje em diante.');
        if ($fim - $ini > 92 * 86400) throw new RuntimeException('A campanha pode durar até 3 meses.');
        $n += ['inicio' => date('Y-m-d H:i:s', $ini), 'fim' => date('Y-m-d H:i:s', $fim)];

        $itens = [];
        foreach ((array)($d['itens'] ?? []) as $id => $x) {
            if (empty($x['usar'])) continue;
            $o = DB::one('SELECT * FROM offers WHERE id = ? AND clinic_id = ?', [(int)$id, $clinic['id']]);
            if (!$o || !$o['ativo']) throw new RuntimeException('Escolha só procedimentos à venda desta clínica.');
            if (!self::permitida($o)) throw new RuntimeException('"' . $o['titulo'] . '" não pode entrar em campanha: as normas da profissão limitam a divulgação de preço ou desconto deste serviço.');
            $o['preco'] = $o['preco_normal'] ?? $o['preco']; // com promoção no ar, compara com o preço de sempre
            $reg = parse_money($x['regular'] ?? '') ?: (float)$o['preco_cheio'];
            $promo = parse_money($x['promo'] ?? '');
            $q = trim((string)($x['quantidade'] ?? ''));
            if ($promo < 1) throw new RuntimeException('Informe o preço promocional de "' . $o['titulo'] . '".');
            if ($reg > (float)$o['preco_cheio'] || $reg < (float)$o['preco']) throw new RuntimeException('O preço regular de "' . $o['titulo'] . '" precisa ficar entre o preço Facilit (' . money($o['preco']) . ') e o de balcão (' . money($o['preco_cheio']) . ').');
            if ($promo >= (float)$o['preco']) throw new RuntimeException('O preço promocional de "' . $o['titulo'] . '" precisa ser menor que o preço normal no site (' . money($o['preco']) . ').');
            $ref = Promos::referencia((int)$o['id'], (float)$o['preco']);
            if ($promo >= $ref) throw new RuntimeException('O preço promocional de "' . $o['titulo'] . '" precisa ser menor que ' . money($ref) . ', o menor preço dos últimos 30 dias.');
            if ($q !== '' && (!ctype_digit($q) || (int)$q < 1)) throw new RuntimeException('Quantidade inválida em "' . $o['titulo'] . '".');
            $itens[(int)$id] = ['preco_regular' => $reg, 'preco_promo' => $promo, 'quantidade' => $q === '' ? null : (int)$q];
        }
        if (!$itens) throw new RuntimeException('Escolha pelo menos um procedimento para a campanha.');

        return DB::tx(function () use ($clinic, $atual, $n, $itens, $imagem, $admin) {
            // Uma gravação por vez para a mesma clínica: dois envios juntos não passam do limite
            if (DB::driver() !== 'sqlite') DB::value('SELECT id FROM clinics WHERE id = ? FOR UPDATE', [$clinic['id']]);
            if (!$atual) {
                $lim = self::limite($clinic);
                if (self::hoje((int)$clinic['id']) >= $lim) {
                    throw new RuntimeException($lim ? 'Limite de ' . $lim . ' campanha' . ($lim > 1 ? 's' : '') . ' por dia já usado (campanhas removidas também contam). Edite a campanha de hoje ou crie outra amanhã.' : 'O cadastro de campanhas está desligado para esta clínica.');
                }
                $livre = $admin || (!self::moderada() && !($imagem && Moderacao::ligada()));
                $id = DB::insert('campaigns', $n + ['clinic_id' => $clinic['id'], 'user_id' => Auth::id(), 'origem' => $admin ? 'admin' : 'clinica', 'dia' => date('Y-m-d'), 'imagem' => $imagem,
                    'status' => $livre ? 'aprovada' : 'pendente', 'publicada_em' => $livre ? now() : null, 'created_at' => now()]);
                foreach ($itens as $of => $i) DB::insert('campaign_items', $i + ['campaign_id' => $id, 'offer_id' => $of]);
                self::historico($id, 'criada');
                if (!$livre) self::avisarAdmin($id, $clinic['nome'] . ' enviou a campanha "' . $n['titulo'] . '" para aprovação');
                return $id;
            }
            $id = (int)$atual['id'];
            $atual = DB::one('SELECT * FROM campaigns WHERE id = ?' . (DB::driver() === 'sqlite' ? '' : ' FOR UPDATE'), [$id]);
            if ($atual['status'] === 'removida') throw new RuntimeException('Esta campanha foi removida e não pode ser editada.');
            if (self::situacao($atual) === 'encerrada') throw new RuntimeException('Esta campanha já terminou. Crie uma nova.');
            $livre = $admin ? $atual['status'] === 'aprovada' : ($atual['status'] === 'aprovada' && !self::moderada() && !($imagem && Moderacao::ligada()));
            DB::update('campaigns', $n + ($imagem ? ['imagem' => $imagem] : []) + ['versao' => (int)$atual['versao'] + 1, 'status' => $livre ? 'aprovada' : 'pendente', 'motivo' => null, 'updated_at' => now()], 'id = :id', ['id' => $id]);
            $velhos = array_column(DB::all('SELECT * FROM campaign_items WHERE campaign_id = ?', [$id]), null, 'offer_id');
            foreach ($itens as $of => $i) {
                $v = $velhos[$of] ?? null;
                if ($v && $i['quantidade'] !== null && $i['quantidade'] < (int)$v['reservados']) throw new RuntimeException('Já foram vendidas ou reservadas ' . (int)$v['reservados'] . ' unidades de um dos procedimentos. A quantidade não pode ser menor.');
                if ($v) DB::update('campaign_items', $i + ['ativo' => 1], 'id = :id', ['id' => $v['id']]);
                else DB::insert('campaign_items', $i + ['campaign_id' => $id, 'offer_id' => $of]);
            }
            foreach (array_diff_key($velhos, $itens) as $v) DB::update('campaign_items', ['ativo' => 0], 'id = :id', ['id' => $v['id']]);
            self::historico($id, $admin ? 'corrigida pelo administrador' : 'corrigida');
            if (!$livre && !$admin) self::avisarAdmin($id, $clinic['nome'] . ' corrigiu a campanha "' . $n['titulo'] . '"');
            return $id;
        });
    }

    private static function avisarAdmin(int $id, string $texto): void
    {
        foreach (DB::all("SELECT id FROM users WHERE role = 'admin' AND ativo = 1") as $a) notify((int)$a['id'], null, mb_substr($texto, 0, 250), 'admin/campanhas/' . $id, 'campanha');
    }

    /** Guarda uma foto da campanha e dos itens como ficaram depois da ação. */
    public static function historico(int $id, string $acao): void
    {
        $k = DB::one('SELECT * FROM campaigns WHERE id = ?', [$id]);
        $k['itens'] = DB::all('SELECT i.offer_id, o.titulo, i.preco_regular, i.preco_promo, i.quantidade, i.reservados, i.ativo FROM campaign_items i JOIN offers o ON o.id = i.offer_id WHERE i.campaign_id = ?', [$id]);
        DB::insert('campaign_history', ['campaign_id' => $id, 'versao' => $k['versao'], 'user_id' => Auth::id(), 'acao' => mb_substr($acao, 0, 40), 'dados' => json_encode($k, JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }

    public static function mudar(array $k, string $status, string $motivo = ''): void
    {
        $de = ['aprovada' => ['pendente', 'reprovada', 'suspensa'], 'reprovada' => ['pendente'], 'suspensa' => ['aprovada'], 'removida' => ['pendente', 'aprovada', 'reprovada', 'suspensa']][$status];
        if (!in_array($k['status'], $de, true)) throw new RuntimeException('A campanha está "' . self::STATUS[$k['status']][0] . '" e não pode mudar assim.');
        if (in_array($status, ['reprovada', 'suspensa'], true) && mb_strlen($motivo) < 3) throw new RuntimeException('Informe o motivo. A clínica recebe esse texto.');
        DB::update('campaigns', ['status' => $status, 'motivo' => $motivo !== '' ? mb_substr($motivo, 0, 250) : null, 'updated_at' => now()] + ($status === 'aprovada' ? ['publicada_em' => $k['publicada_em'] ?: now()] : []), 'id = :id', ['id' => $k['id']]);
        self::historico((int)$k['id'], $status);
    }

    /** Números por campanha entre duas datas. */
    public static function numeros(string $de, string $ate, ?int $clinicId = null): array
    {
        $w = $clinicId ? ' AND k.clinic_id = ' . $clinicId : '';
        $l = DB::all("SELECT k.*, c.nome AS clinica, (SELECT COALESCE(SUM(views),0) FROM campaign_stats s WHERE s.campaign_id = k.id AND s.dia BETWEEN ? AND ?) AS views,
                (SELECT COALESCE(SUM(cliques),0) FROM campaign_stats s WHERE s.campaign_id = k.id AND s.dia BETWEEN ? AND ?) AS cliques,
                (SELECT COUNT(DISTINCT o.id) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.campaign_id = k.id AND o.paid_at BETWEEN ? AND ? AND o.status NOT IN ('cancelado','estornado')) AS vendas,
                (SELECT COALESCE(SUM(i.total),0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.campaign_id = k.id AND o.paid_at BETWEEN ? AND ? AND o.status NOT IN ('cancelado','estornado')) AS valor
            FROM campaigns k JOIN clinics c ON c.id = k.clinic_id WHERE k.inicio <= ? AND k.fim >= ?$w ORDER BY k.id DESC LIMIT 500",
            [$de, $ate, $de, $ate, "$de 00:00:00", "$ate 23:59:59", "$de 00:00:00", "$ate 23:59:59", "$ate 23:59:59", "$de 00:00:00"]);
        foreach ($l as &$k) $k['conversao'] = (int)$k['cliques'] > 0 ? (int)$k['vendas'] / (int)$k['cliques'] * 100 : 0.0;
        return $l;
    }
}
