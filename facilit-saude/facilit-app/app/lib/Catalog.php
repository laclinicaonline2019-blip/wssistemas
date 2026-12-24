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

    public static function categories(): array
    {
        return DB::all('SELECT * FROM categories WHERE ativo = 1 ORDER BY ordem, nome');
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
                       cl.rating_avg, cl.rating_count, c.nome AS categoria, c.slug AS categoria_slug, c.icone AS categoria_icone,
                       s.nome AS especialidade, d.nome AS medico
                FROM offers o
                JOIN clinics cl ON cl.id = o.clinic_id
                JOIN categories c ON c.id = o.category_id
                LEFT JOIN specialties s ON s.id = o.specialty_id
                LEFT JOIN doctors d ON d.id = o.doctor_id';
    }

    /**
     * Filtros: q, categoria (slug), especialidade (id), bairro, medico (texto), clinica (id), ordem, pagina.
     * A ordem "relevancia" é a sugestão da plataforma: bairro do paciente, destaque patrocinado,
     * avaliação da clínica, desconto e popularidade.
     */
    public static function search(array $f, ?string $bairroPaciente = null, int $perPage = 24): array
    {
        $where = ['o.ativo = 1', self::sellableClinicSql(), '(o.estoque IS NULL OR o.estoque > 0)', 'c.ativo = 1'];
        $p = [];
        if (!empty($f['q'])) {
            $where[] = '(o.titulo LIKE :q1 OR cl.nome LIKE :q2 OR d.nome LIKE :q3 OR s.nome LIKE :q4 OR c.nome LIKE :q5 OR o.itens_pacote LIKE :q6)';
            $like = '%' . $f['q'] . '%';
            foreach (range(1, 6) as $i) $p["q$i"] = $like;
        }
        if (!empty($f['categoria'])) { $where[] = 'c.slug = :cat'; $p['cat'] = $f['categoria']; }
        if (!empty($f['especialidade'])) { $where[] = 'o.specialty_id = :esp'; $p['esp'] = (int)$f['especialidade']; }
        if (!empty($f['bairro'])) { $where[] = 'cl.bairro = :bairro'; $p['bairro'] = $f['bairro']; }
        if (!empty($f['medico'])) { $where[] = 'd.nome LIKE :med'; $p['med'] = '%' . $f['medico'] . '%'; }
        if (!empty($f['clinica'])) { $where[] = 'cl.id = :cli'; $p['cli'] = (int)$f['clinica']; }
        if (!empty($f['preco_max'])) { $where[] = 'o.preco <= :pmax'; $p['pmax'] = (float)$f['preco_max']; }

        $agora = now();
        $bairroRef = $f['bairro'] ?? '' ?: ($bairroPaciente ?? '');
        $score = '(CASE WHEN o.destaque_ate IS NOT NULL AND o.destaque_ate > :agora THEN 40 ELSE 0 END)'
            . ' + (CASE WHEN cl.bairro = :bref THEN 30 ELSE 0 END)'
            . ' + (cl.rating_avg * 6)'
            . ' + ((o.preco_cheio - o.preco) / o.preco_cheio * 30)'
            . ' + (CASE WHEN o.vendidos > 100 THEN 10 WHEN o.vendidos > 20 THEN 5 ELSE 0 END)';
        $p['agora'] = $agora;
        $p['bref'] = $bairroRef;

        $order = match ($f['ordem'] ?? 'relevancia') {
            'menor_preco' => 'o.preco ASC',
            'maior_desconto' => '((o.preco_cheio - o.preco) / o.preco_cheio) DESC',
            'avaliacao' => 'cl.rating_avg DESC, cl.rating_count DESC',
            'mais_vendidos' => 'o.vendidos DESC',
            default => 'score DESC, o.preco ASC',
        };

        $whereSql = implode(' AND ', $where);
        $joins = 'FROM offers o JOIN clinics cl ON cl.id = o.clinic_id JOIN categories c ON c.id = o.category_id
                  LEFT JOIN specialties s ON s.id = o.specialty_id LEFT JOIN doctors d ON d.id = o.doctor_id';
        $countParams = array_diff_key($p, ['agora' => 1, 'bref' => 1]);
        $total = (int)DB::value("SELECT COUNT(*) $joins WHERE $whereSql", $countParams);

        $page = max(1, (int)($f['pagina'] ?? 1));
        $offset = ($page - 1) * $perPage;
        $rows = DB::all(self::baseSelect(", ($score) AS score") . " WHERE $whereSql ORDER BY $order LIMIT $perPage OFFSET $offset", $p);

        return ['items' => array_map([self::class, 'limpa'], $rows), 'total' => $total, 'page' => $page, 'pages' => (int)ceil($total / $perPage)];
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
        return self::limpa(DB::one(self::baseSelect() . ' WHERE o.id = ? AND o.ativo = 1 AND ' . self::sellableClinicSql(), [$id]));
    }

    public static function featured(int $limit = 8): array
    {
        return array_map([self::class, 'limpa'], DB::all(self::baseSelect() . ' WHERE o.ativo = 1 AND ' . self::sellableClinicSql()
            . ' AND (o.estoque IS NULL OR o.estoque > 0) AND o.destaque_ate > ? ORDER BY o.destaque_ate DESC LIMIT ' . $limit, [now()]));
    }

    public static function bestDeals(int $limit = 8): array
    {
        return array_map([self::class, 'limpa'], DB::all(self::baseSelect() . ' WHERE o.ativo = 1 AND ' . self::sellableClinicSql()
            . ' AND (o.estoque IS NULL OR o.estoque > 0) ORDER BY ((o.preco_cheio - o.preco) / o.preco_cheio) DESC, o.vendidos DESC LIMIT ' . $limit));
    }

    public static function topClinics(int $limit = 6): array
    {
        return array_map([Contatos::class, 'publica'], DB::all('SELECT cl.*, (SELECT COUNT(*) FROM offers o WHERE o.clinic_id = cl.id AND o.ativo = 1) AS ofertas,
                               (SELECT MIN(preco) FROM offers o WHERE o.clinic_id = cl.id AND o.ativo = 1) AS menor_preco
                        FROM clinics cl WHERE ' . self::sellableClinicSql() . ' ORDER BY cl.rating_avg DESC, cl.rating_count DESC LIMIT ' . $limit));
    }

    /**
     * Serviço que a clínica oferece e não estava na lista: cria na hora, já ativo,
     * usando a comissão padrão da plataforma (o admin pode ajustar depois).
     */
    public static function createServiceFromClinic(string $nome, int $clinicId): ?int
    {
        $nome = trim(preg_replace('/\s+/', ' ', $nome));
        if (mb_strlen($nome) < 3 || mb_strlen($nome) > 80) return null;
        $nome = mb_strtoupper(mb_substr($nome, 0, 1)) . mb_substr($nome, 1);
        $slug = slugify($nome);
        if ($id = DB::value('SELECT id FROM categories WHERE slug = ?', [$slug])) {
            DB::run('UPDATE categories SET ativo = 1 WHERE id = ?', [$id]);
            return (int)$id;
        }
        $id = DB::insert('categories', [
            'nome' => $nome, 'slug' => $slug, 'icone' => 'tag', 'descricao' => null, 'commission_pct' => null,
            'ordem' => 100, 'ativo' => 1, 'criada_por_clinic_id' => $clinicId, 'created_at' => now(),
        ]);
        log_app('Novo serviço criado por clínica', ['clinica' => $clinicId, 'servico' => $nome]);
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
