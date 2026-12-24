<?php
declare(strict_types=1);

/** Busca e vitrine (estilo Mercado Livre / Shopee). */
final class Catalog
{
    /** Clínicas aptas a vender: aprovadas e com recebimento configurado (ou modo demonstração). */
    public static function sellableClinicSql(string $alias = 'cl'): string
    {
        $parts = ["$alias.status = 'ativa'"];
        $ok = ["($alias.gateway = 'asaas' AND $alias.asaas_wallet_id IS NOT NULL AND $alias.asaas_wallet_id <> '')",
               "($alias.gateway = 'mercadopago' AND $alias.mp_access_token IS NOT NULL)",
               "($alias.gateway = 'cielo' AND $alias.cielo_subordinate_id IS NOT NULL AND $alias.cielo_subordinate_id <> '')"];
        if (setting('modo_demo', '0') === '1') $ok[] = '1=1';
        $parts[] = '(' . implode(' OR ', $ok) . ')';
        return implode(' AND ', $parts);
    }

    /** Oferta liberada para o site: ativa, procedimento aprovado no catálogo, categoria ligada e habilitação conferida. */
    public static function visivelSql(string $o = 'o'): string
    {
        return "$o.ativo = 1 AND $o.habilitacao = 'ok' AND ($o.procedure_id IS NULL OR EXISTS (SELECT 1 FROM procedures pv WHERE pv.id = $o.procedure_id AND pv.status = 'aprovado' AND pv.ativo = 1))
            AND EXISTS (SELECT 1 FROM categories cv WHERE cv.id = $o.category_id AND cv.ativo = 1)";
    }

    public static function categories(): array
    {
        return DB::all('SELECT * FROM categories WHERE ativo = 1 ORDER BY ordem, nome');
    }

    /** Categorias principais (sem as subcategorias), as em destaque primeiro. */
    public static function principais(): array
    {
        return DB::all('SELECT * FROM categories WHERE ativo = 1 AND parent_id IS NULL ORDER BY destaque DESC, ordem, nome');
    }

    /** Subcategoria aparece com o nome da principal: "Odontologia › Ortodontia". */
    public static function arvore(bool $todas = false): array
    {
        $l = DB::all('SELECT c.*, m.nome AS mae FROM categories c LEFT JOIN categories m ON m.id = c.parent_id' . ($todas ? '' : ' WHERE c.ativo = 1') . ' ORDER BY COALESCE(m.ordem, c.ordem), COALESCE(m.nome, c.nome), c.parent_id IS NOT NULL, c.ordem, c.nome');
        foreach ($l as &$c) $c['rotulo'] = $c['mae'] ? $c['mae'] . ' › ' . $c['nome'] : $c['nome'];
        return $l;
    }

    /** Estados, cidades e bairros onde há clínica vendendo. */
    public static function locais(string $campo, array $f = []): array
    {
        $w = self::sellableClinicSql(); $p = [];
        foreach (['uf', 'cidade'] as $k) if ($k !== $campo && !empty($f[$k])) { $w .= " AND cl.$k = :$k"; $p[$k] = $f[$k]; }
        return array_column(DB::all("SELECT DISTINCT cl.$campo AS v FROM clinics cl WHERE $w AND cl.$campo IS NOT NULL AND cl.$campo <> '' ORDER BY v", $p), 'v');
    }

    public static function specialties(): array
    {
        return DB::all('SELECT * FROM specialties WHERE ativo = 1 ORDER BY nome');
    }

    public static function bairros(): array
    {
        return DB::all('SELECT bairro, cidade, COUNT(*) AS total FROM clinics cl WHERE ' . self::sellableClinicSql()
            . " AND bairro IS NOT NULL AND bairro <> '' GROUP BY bairro, cidade ORDER BY bairro");
    }

    /** Textos escritos pelas clínicas: sem contato para ninguém e sem preço para quem não entrou na conta. */
    private static function limpa(?array $o): ?array
    {
        if ($o) foreach (['titulo', 'descricao', 'itens_pacote', 'preparo', 'prazo_resultado', 'clinica', 'medico'] as $k) if (isset($o[$k])) $o[$k] = Contatos::publico($o[$k]);
        return $o;
    }

    private static function baseSelect(string $extra = ''): string
    {
        return 'SELECT o.*' . $extra . ', cl.nome AS clinica, cl.slug AS clinica_slug, cl.bairro, cl.cidade, cl.logo AS clinica_logo,
                       cl.uf, cl.lat, cl.lng, cl.horarios,
                       cl.rating_avg, cl.rating_count, c.nome AS categoria, c.slug AS categoria_slug, c.icone AS categoria_icone, c.imagem AS categoria_imagem, pr.imagem AS proc_imagem, pr.slug AS proc_slug,
                       GREATEST(c.requer_avaliacao, COALESCE(pr.requer_avaliacao, 0)) AS requer_avaliacao, COALESCE(pr.aviso, c.aviso) AS aviso,
                       s.nome AS especialidade, d.nome AS medico
                FROM offers o
                JOIN clinics cl ON cl.id = o.clinic_id
                JOIN categories c ON c.id = o.category_id
                LEFT JOIN procedures pr ON pr.id = o.procedure_id
                LEFT JOIN specialties s ON s.id = o.specialty_id
                LEFT JOIN doctors d ON d.id = o.doctor_id';
    }

    /** Procedimentos e categorias que combinam com o que a pessoa digitou: nome, abreviação, sinônimo ou nome popular. */
    public static function entender(string $q): array
    {
        static $cache = [];
        if (isset($cache[$q])) return $cache[$q];
        $pal = array_filter(explode(' ', Procedimentos::chave($q)), fn($x) => strlen($x) > 1);
        $r = ['procs' => [], 'cats' => []];
        if (!$pal) return $cache[$q] = $r;
        $bate = function (string $texto) use ($pal): bool {
            $t = ' ' . $texto;
            foreach ($pal as $x) if (!str_contains($t, ' ' . $x)) return false;
            return true;
        };
        foreach (['procs' => "SELECT id, nome, sinonimos FROM procedures WHERE status = 'aprovado' AND ativo = 1", 'cats' => 'SELECT id, nome, sinonimos FROM categories WHERE ativo = 1'] as $k => $sql) {
            foreach (DB::all($sql) as $x) {
                foreach ([$x['nome'], ...explode(',', (string)$x['sinonimos'])] as $n) if (trim($n) !== '' && $bate(Procedimentos::chave($n))) { $r[$k][] = (int)$x['id']; break; }
            }
        }
        return $cache[$q] = $r;
    }

    /** Distância em km (linha reta) até o ponto escolhido. */
    private static function distancia(): string
    {
        return '(6371 * 2 * ASIN(SQRT(POWER(SIN(RADIANS(cl.lat - :lat1) / 2), 2) + COS(RADIANS(:lat2)) * COS(RADIANS(cl.lat)) * POWER(SIN(RADIANS(cl.lng - :lng1) / 2), 2))))';
    }

    /** Filtros da clínica (lugar, nota, horário), iguais na busca de procedimentos e na de clínicas. */
    private static function filtroClinica(array $f, array &$w, array &$p): void
    {
        foreach (['uf', 'cidade', 'bairro'] as $k) if (!empty($f[$k])) { $w[] = "cl.$k = :$k"; $p[$k] = $f[$k]; }
        if (!empty($f['clinica'])) { $w[] = 'cl.id = :cli'; $p['cli'] = (int)$f['clinica']; }
        if (!empty($f['clinica_nome'])) { $w[] = 'cl.nome LIKE :cln'; $p['cln'] = '%' . $f['clinica_nome'] . '%'; }
        if (!empty($f['nota'])) { $w[] = 'cl.rating_avg >= :nota'; $p['nota'] = (float)$f['nota']; }
        $dias = array_keys(Geo::DIAS);
        switch ($f['horario'] ?? '') {
            case 'agora': $d = $dias[(int)date('w')]; $w[] = "JSON_UNQUOTE(JSON_EXTRACT(cl.horarios, '$.{$d}[0]')) <= :h1 AND JSON_UNQUOTE(JSON_EXTRACT(cl.horarios, '$.{$d}[1]')) > :h2"; $p['h1'] = $p['h2'] = date('H:i'); break;
            case 'sab': case 'dom': $w[] = "JSON_EXTRACT(cl.horarios, '$.{$f['horario']}') IS NOT NULL"; break;
            case 'noite': $w[] = "JSON_UNQUOTE(JSON_EXTRACT(cl.horarios, '$.seg[1]')) > '18:00'"; break;
            case 'cedo': $w[] = "JSON_UNQUOTE(JSON_EXTRACT(cl.horarios, '$.seg[0]')) <= '07:00'"; break;
        }
    }

    private static function noRaio(array $f, array &$where, array &$p): void
    {
        if (empty($f['raio'])) return;
        // Um retângulo primeiro (rápido), a distância exata depois
        $g = (float)$f['raio'] / 111; $h = $g / max(0.2, cos(deg2rad((float)$f['lat'])));
        $where[] = 'cl.lat BETWEEN :la AND :lb AND cl.lng BETWEEN :ga AND :gb AND ' . strtr(self::distancia(), [':lat1' => ':lat3', ':lat2' => ':lat4', ':lng1' => ':lng3']) . ' <= :raio';
        $p += ['la' => (float)$f['lat'] - $g, 'lb' => (float)$f['lat'] + $g, 'ga' => (float)$f['lng'] - $h, 'gb' => (float)$f['lng'] + $h, 'raio' => (float)$f['raio'], 'lat3' => (float)$f['lat'], 'lat4' => (float)$f['lat'], 'lng3' => (float)$f['lng']];
    }

    /**
     * Filtros: q, categoria (slug), procedimento (slug), especialidade, uf, cidade, bairro, medico, clinica, nota, horario, promocao, tipo, lat, lng, raio (km), preco_max, ordem, pagina.
     * A ordem "relevancia" é a sugestão da plataforma: bairro do paciente, destaque, avaliação e popularidade (o desconto só conta para quem já vê preço).
     */
    public static function search(array $f, ?string $bairroPaciente = null, int $perPage = 24): array
    {
        $ve = Auth::check();
        $where = [self::visivelSql(), self::sellableClinicSql(), '(o.estoque IS NULL OR o.estoque > 0)'];
        $p = [];
        if (!empty($f['q'])) {
            $e = self::entender($f['q']);
            $m = '(o.titulo LIKE :q1 OR cl.nome LIKE :q2 OR d.nome LIKE :q3 OR s.nome LIKE :q4 OR c.nome LIKE :q5 OR o.itens_pacote LIKE :q6';
            if ($e['procs']) $m .= ' OR o.procedure_id IN (' . implode(',', $e['procs']) . ')';
            if ($e['cats']) $m .= ' OR o.category_id IN (' . ($x = implode(',', $e['cats'])) . ") OR c.parent_id IN ($x)";
            $where[] = $m . ')';
            foreach (range(1, 6) as $i) $p["q$i"] = '%' . $f['q'] . '%';
        }
        if (!empty($f['categoria'])) { $where[] = '(c.slug = :cat OR c.parent_id = (SELECT id FROM categories WHERE slug = :cat2))'; $p['cat'] = $p['cat2'] = $f['categoria']; }
        if (!empty($f['procedimento'])) { $where[] = 'pr.slug = :proc'; $p['proc'] = $f['procedimento']; }
        if (!empty($f['especialidade'])) { $where[] = 'o.specialty_id = :esp'; $p['esp'] = (int)$f['especialidade']; }
        if (!empty($f['medico'])) { $where[] = 'd.nome LIKE :med'; $p['med'] = '%' . $f['medico'] . '%'; }
        if (!empty($f['promocao'])) $where[] = '(o.preco_normal IS NOT NULL OR EXISTS (SELECT 1 FROM campaign_items ci JOIN campaigns k ON k.id = ci.campaign_id WHERE ci.offer_id = o.id AND ci.ativo = 1 AND k.status = \'aprovada\' AND k.inicio <= NOW() AND k.fim >= NOW()))';
        if (!empty($f['tipo'])) $where[] = $f['tipo'] === 'pacote' ? "o.tipo IN ('pacote','sessoes')" : "o.tipo = 'procedimento'";
        if (!empty($f['preco_max']) && $ve) { $where[] = 'o.preco <= :pmax'; $p['pmax'] = (float)$f['preco_max']; }
        self::filtroClinica($f, $where, $p);

        $bairroRef = $f['bairro'] ?? '' ?: ($bairroPaciente ?? '');
        $score = '(CASE WHEN o.destaque_ate IS NOT NULL AND o.destaque_ate > :agora THEN 40 ELSE 0 END)'
            . ' + (CASE WHEN cl.bairro = :bref THEN 30 ELSE 0 END)'
            . ' + (cl.rating_avg * 6)'
            . ($ve ? ' + ((o.preco_cheio - o.preco) / o.preco_cheio * 30)' : '')
            . ' + (CASE WHEN o.vendidos > 100 THEN 10 WHEN o.vendidos > 20 THEN 5 ELSE 0 END)';
        $extra = ['agora' => now(), 'bref' => $bairroRef];
        $temPonto = isset($f['lat'], $f['lng']) && $f['lat'] !== '' && $f['lng'] !== '';
        $dist = 'NULL';
        if ($temPonto) {
            $dist = self::distancia();
            $extra += ['lat1' => (float)$f['lat'], 'lat2' => (float)$f['lat'], 'lng1' => (float)$f['lng']];
            self::noRaio($f, $where, $p);
        }
        $ordem = $f['ordem'] ?? 'relevancia';
        if (!$ve && in_array($ordem, ['menor_preco', 'maior_desconto'], true)) $ordem = 'relevancia';
        $order = match ($ordem) {
            'menor_preco' => 'o.preco ASC, o.id',
            'maior_desconto' => '((o.preco_cheio - o.preco) / o.preco_cheio) DESC, o.id',
            'avaliacao' => 'cl.rating_avg DESC, cl.rating_count DESC, o.id',
            'mais_vendidos' => 'o.vendidos DESC, o.id',
            'distancia' => $temPonto ? 'distancia IS NULL, distancia, score DESC, o.id' : 'score DESC, o.id',
            default => 'score DESC, ' . ($ve ? 'o.preco ASC, ' : '') . 'o.id',
        };
        $whereSql = implode(' AND ', $where);
        $total = (int)DB::value('SELECT COUNT(*) FROM offers o JOIN clinics cl ON cl.id = o.clinic_id JOIN categories c ON c.id = o.category_id LEFT JOIN procedures pr ON pr.id = o.procedure_id
                  LEFT JOIN specialties s ON s.id = o.specialty_id LEFT JOIN doctors d ON d.id = o.doctor_id WHERE ' . $whereSql, $p);

        $page = max(1, (int)($f['pagina'] ?? 1));
        $offset = ($page - 1) * $perPage;
        $rows = DB::all(self::baseSelect(", ($score) AS score, $dist AS distancia") . " WHERE $whereSql ORDER BY $order LIMIT $perPage OFFSET $offset", $p + $extra);
        return ['items' => array_map([self::class, 'limpa'], $rows), 'total' => $total, 'page' => $page, 'pages' => (int)ceil($total / $perPage)];
    }

    /** Clínicas parceiras: por nome, lugar, categoria, procedimento, distância, nota ou horário. */
    public static function clinicas(array $f, int $perPage = 24): array
    {
        $w = [self::sellableClinicSql()]; $p = [];
        self::filtroClinica($f, $w, $p);
        $of = '';
        if (!empty($f['categoria'])) { $of .= ' AND (c.slug = :cat OR c.parent_id = (SELECT id FROM categories WHERE slug = :cat2))'; $p['cat'] = $p['cat2'] = $f['categoria']; }
        if (!empty($f['procedimento'])) { $of .= ' AND pr.slug = :proc'; $p['proc'] = $f['procedimento']; }
        if (!empty($f['tipo'])) $of .= $f['tipo'] === 'pacote' ? " AND o.tipo IN ('pacote','sessoes')" : " AND o.tipo = 'procedimento'";
        if (!empty($f['promocao'])) $of .= " AND (o.preco_normal IS NOT NULL OR EXISTS (SELECT 1 FROM campaign_items ci JOIN campaigns k ON k.id = ci.campaign_id WHERE ci.offer_id = o.id AND ci.ativo = 1 AND k.status = 'aprovada' AND k.inicio <= NOW() AND k.fim >= NOW()))";
        if ($of) $w[] = 'EXISTS (SELECT 1 FROM offers o JOIN categories c ON c.id = o.category_id LEFT JOIN procedures pr ON pr.id = o.procedure_id WHERE o.clinic_id = cl.id AND ' . self::visivelSql() . $of . ')';
        $dist = 'NULL'; $x = [];
        if (isset($f['lat'], $f['lng']) && $f['lat'] !== '' && $f['lng'] !== '') { $dist = self::distancia(); $x = ['lat1' => (float)$f['lat'], 'lat2' => (float)$f['lat'], 'lng1' => (float)$f['lng']]; self::noRaio($f, $w, $p); }
        $sql = implode(' AND ', $w);
        $total = (int)DB::value("SELECT COUNT(*) FROM clinics cl WHERE $sql", $p);
        $page = max(1, (int)($f['pagina'] ?? 1));
        $v = self::visivelSql('oo');
        $rows = DB::all("SELECT cl.*, $dist AS distancia, CASE WHEN cl.destaque_ate >= NOW() THEN 1 ELSE 0 END AS em_destaque, (SELECT COUNT(*) FROM offers oo WHERE oo.clinic_id = cl.id AND $v) AS ofertas, (SELECT MIN(preco) FROM offers oo WHERE oo.clinic_id = cl.id AND $v) AS menor_preco
            FROM clinics cl WHERE $sql ORDER BY " . ($dist !== 'NULL' ? 'distancia IS NULL, distancia, ' : 'em_destaque DESC, ') . 'cl.rating_avg DESC, cl.rating_count DESC, cl.nome LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $p + $x);
        return ['items' => array_map([Contatos::class, 'publica'], $rows), 'total' => $total, 'page' => $page, 'pages' => (int)ceil($total / $perPage)];
    }

    /** Listas ligadas da pesquisa (Categoria → Procedimento → Cidade → Bairro). Nunca leva preço. */
    public static function opcoes(array $f): array
    {
        $w = self::visivelSql() . ' AND ' . self::sellableClinicSql(); $p = [];
        if (!empty($f['categoria'])) { $w .= ' AND (c.slug = :cat OR c.parent_id = (SELECT id FROM categories WHERE slug = :cat2))'; $p['cat'] = $p['cat2'] = $f['categoria']; }
        $de = 'FROM offers o JOIN clinics cl ON cl.id = o.clinic_id JOIN categories c ON c.id = o.category_id LEFT JOIN procedures pr ON pr.id = o.procedure_id WHERE ' . $w;
        $procs = DB::all("SELECT DISTINCT pr.slug, pr.nome $de AND pr.id IS NOT NULL ORDER BY pr.nome", $p);
        if (!empty($f['procedimento']) && in_array($f['procedimento'], array_column($procs, 'slug'), true)) { $de .= ' AND pr.slug = :proc'; $p['proc'] = $f['procedimento']; }
        $lista = function (string $k) use (&$de, &$p) { return array_column(DB::all("SELECT DISTINCT cl.$k AS v $de AND cl.$k IS NOT NULL AND cl.$k <> '' ORDER BY v", $p), 'v'); };
        $r = ['procedimentos' => $procs, 'ufs' => $lista('uf')];
        if (!empty($f['uf'])) { $de .= ' AND cl.uf = :uf'; $p['uf'] = $f['uf']; }
        $r['cidades'] = $lista('cidade');
        if (!empty($f['cidade'])) { $de .= ' AND cl.cidade = :cid'; $p['cid'] = $f['cidade']; }
        $r['bairros'] = $lista('bairro');
        return $r;
    }

    /** Anota o que foi procurado, sem dizer quem procurou. Uma vez por visita para cada pesquisa. */
    public static function anotar(array $f, int $total): void
    {
        if (in_array(Auth::role(), ['admin', 'clinica'], true) || (!$f['q'] && !$f['categoria'] && !$f['procedimento'])) return;
        $k = md5(date('Ymd') . mb_strtolower($f['q'] . '|' . $f['categoria'] . '|' . $f['procedimento'] . '|' . $f['cidade'] . '|' . $f['bairro']));
        if (isset($_SESSION['procurou'][$k]) || count($_SESSION['procurou'] ?? []) > 60) return;
        $_SESSION['procurou'][$k] = 1;
        // Telefone, e-mail ou documento digitado na busca não é guardado
        $termo = preg_match('/@|\d{6,}/', (string)$f['q']) ? null : (mb_strtolower(mb_substr(trim((string)$f['q']), 0, 120)) ?: null);
        $proc = $f['procedimento'] ? DB::value('SELECT id FROM procedures WHERE slug = ?', [$f['procedimento']]) : null;
        if (!$proc && $termo) { $e = self::entender($termo)['procs']; $proc = count($e) === 1 ? $e[0] : null; }
        DB::insert('search_log', ['dia' => date('Y-m-d'), 'termo' => $termo, 'category_id' => $f['categoria'] ? DB::value('SELECT id FROM categories WHERE slug = ?', [$f['categoria']]) : null, 'procedure_id' => $proc ?: null,
            'uf' => mb_substr((string)$f['uf'], 0, 2) ?: null, 'cidade' => mb_substr((string)$f['cidade'], 0, 100) ?: null, 'bairro' => mb_substr((string)$f['bairro'], 0, 100) ?: null, 'resultados' => $total]);
    }

    /** Clínicas sugeridas para a busca (agrupa resultados por clínica, como o iFood). */
    public static function suggestedClinics(array $f, ?string $bairroPaciente, int $limit = 6): array
    {
        $res = self::search(array_merge($f, ['pagina' => 1]), $bairroPaciente, 200)['items'];
        $by = [];
        foreach ($res as $r) {
            $id = $r['clinic_id'];
            if (!isset($by[$id])) {
                $by[$id] = ['id' => $id, 'nome' => $r['clinica'], 'slug' => $r['clinica_slug'], 'bairro' => $r['bairro'],
                    'cidade' => $r['cidade'], 'logo' => $r['clinica_logo'], 'rating_avg' => $r['rating_avg'],
                    'rating_count' => $r['rating_count'], 'ofertas' => 0, 'menor_preco' => PHP_FLOAT_MAX,
                    'max_desc' => 0, 'perto' => $bairroPaciente && $r['bairro'] === $bairroPaciente, 'score' => 0];
            }
            $by[$id]['ofertas']++;
            $by[$id]['menor_preco'] = min($by[$id]['menor_preco'], (float)$r['preco']);
            $by[$id]['max_desc'] = max($by[$id]['max_desc'], discount_pct((float)$r['preco_cheio'], (float)$r['preco']));
            $by[$id]['score'] = max($by[$id]['score'], (float)$r['score']);
        }
        usort($by, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice(array_values($by), 0, $limit);
    }

    public static function offer(int $id): ?array
    {
        return self::limpa(DB::one(self::baseSelect() . ' WHERE o.id = ? AND ' . self::visivelSql() . ' AND ' . self::sellableClinicSql(), [$id]));
    }

    public static function featured(int $limit = 8): array
    {
        return array_map([self::class, 'limpa'], DB::all(self::baseSelect() . ' WHERE ' . self::visivelSql() . ' AND ' . self::sellableClinicSql()
            . ' AND (o.estoque IS NULL OR o.estoque > 0) AND o.destaque_ate > ? ORDER BY o.destaque_ate DESC LIMIT ' . $limit, [now()]));
    }

    public static function bestDeals(int $limit = 8): array
    {
        return array_map([self::class, 'limpa'], DB::all(self::baseSelect() . ' WHERE ' . self::visivelSql() . ' AND ' . self::sellableClinicSql()
            . ' AND (o.estoque IS NULL OR o.estoque > 0) ORDER BY ' . (Auth::check() ? '((o.preco_cheio - o.preco) / o.preco_cheio) DESC, ' : '') . 'o.vendidos DESC, o.id LIMIT ' . $limit));
    }

    /** Promoções com prazo e pacotes, para as faixas da página inicial. */
    public static function faixa(string $qual, array $local, int $limit = 8): array
    {
        $w = $qual === 'promocoes' ? 'o.preco_normal IS NOT NULL' : "o.tipo IN ('pacote','sessoes')";
        return array_map([self::class, 'limpa'], DB::all(self::baseSelect() . ' WHERE ' . self::visivelSql() . ' AND ' . self::sellableClinicSql() . " AND $w AND (o.estoque IS NULL OR o.estoque > 0)
            ORDER BY CASE WHEN cl.bairro = ? THEN 0 WHEN cl.cidade = ? THEN 1 ELSE 2 END, cl.rating_avg DESC, o.id DESC LIMIT " . $limit, [$local['bairro'], $local['cidade']]));
    }

    public static function topClinics(int $limit = 6): array
    {
        return array_map([Contatos::class, 'publica'], DB::all('SELECT cl.*, (SELECT COUNT(*) FROM offers o WHERE o.clinic_id = cl.id AND o.ativo = 1) AS ofertas,
                               (SELECT MIN(preco) FROM offers o WHERE o.clinic_id = cl.id AND o.ativo = 1) AS menor_preco, CASE WHEN cl.destaque_ate >= NOW() THEN 1 ELSE 0 END AS em_destaque
                        FROM clinics cl WHERE ' . self::sellableClinicSql() . ' ORDER BY em_destaque DESC, cl.rating_avg DESC, cl.rating_count DESC LIMIT ' . $limit));
    }

    /** Serviço que a clínica oferece e não estava na lista: fica como sugestão até o administrador aprovar. */
    public static function createServiceFromClinic(string $nome, int $clinicId): ?int
    {
        $nome = trim(preg_replace('/\s+/', ' ', $nome));
        if (mb_strlen($nome) < 3 || mb_strlen($nome) > 80) return null;
        $nome = mb_strtoupper(mb_substr($nome, 0, 1)) . mb_substr($nome, 1);
        $k = Procedimentos::chave($nome);
        foreach (DB::all('SELECT id, nome, sinonimos FROM categories') as $c) {
            foreach ([$c['nome'], ...explode(',', (string)$c['sinonimos'])] as $n) if (trim($n) !== '' && Procedimentos::chave($n) === $k) return (int)$c['id'];
        }
        $slug = $b = slugify($nome);
        for ($i = 2; DB::value('SELECT COUNT(*) FROM categories WHERE slug = ?', [$slug]); $i++) $slug = "$b-$i";
        $livre = setting('catalogo_aprovacao', '1') !== '1';
        $id = DB::insert('categories', ['nome' => $nome, 'slug' => $slug, 'icone' => 'tag', 'descricao' => null, 'commission_pct' => null, 'ordem' => 100,
            'ativo' => $livre ? 1 : 0, 'situacao' => $livre ? 'aprovada' : 'pendente', 'criada_por_clinic_id' => $clinicId, 'created_at' => now()]);
        if (!$livre) Auth::avisarAdmins('Categoria sugerida por clínica: ' . $nome, 'admin/categorias', 'catalogo');
        return $id;
    }

    /** Salva os serviços declarados pela clínica (checkbox + novos serviços digitados). */
    public static function saveClinicServices(int $clinicId, array $categoryIds, string $novos): array
    {
        $ids = array_map('intval', $categoryIds);
        $criados = [];
        foreach (preg_split('/[,;\n]+/', $novos) as $n) {
            if (trim($n) === '') continue;
            if ($id = self::createServiceFromClinic($n, $clinicId)) { $ids[] = $id; $criados[] = trim($n); }
        }
        DB::run('DELETE FROM clinic_services WHERE clinic_id = ?', [$clinicId]);
        foreach (array_unique($ids) as $id) {
            if (DB::value('SELECT COUNT(*) FROM categories WHERE id = ?', [$id])) {
                DB::insert('clinic_services', ['clinic_id' => $clinicId, 'category_id' => $id]);
            }
        }
        return $criados;
    }

    public static function clinicServices(int $clinicId): array
    {
        return DB::all('SELECT c.* FROM clinic_services s JOIN categories c ON c.id = s.category_id WHERE s.clinic_id = ? AND c.ativo = 1 ORDER BY c.ordem, c.nome', [$clinicId]);
    }

    public static function photos(int $clinicId, bool $todas = false): array
    {
        return DB::all('SELECT * FROM clinic_photos WHERE clinic_id = ?' . ($todas ? '' : ' AND aprovada = 1') . ' ORDER BY ordem, id', [$clinicId]);
    }
}
