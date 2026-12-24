<?php
declare(strict_types=1);

final class PublicController
{
    public function home(): void
    {
        $u = Auth::user();
        $local = Campanhas::local();
        view('public/home', [
            'local' => $local, 'campanhas' => Campanhas::vitrine($local, 0, (int)setting('carrossel_lote', 8)),
            'categorias' => Catalog::categories(),
            'especialidades' => Catalog::specialties(),
            'bairros' => Catalog::bairros(),
            'destaques' => Catalog::featured(8),
            'ofertas' => Catalog::bestDeals(8),
            'perto' => $u && $u['bairro'] ? Catalog::search(['bairro' => $u['bairro']], $u['bairro'], 4)['items'] : [],
            'clinicas' => Catalog::topClinics(6),
            'hideTopSearch' => true,
        ]);
    }

    public function search(): void
    {
        $u = Auth::user();
        $f = [
            'q' => trim((string)($_GET['q'] ?? '')),
            'categoria' => $_GET['categoria'] ?? '',
            'especialidade' => $_GET['especialidade'] ?? '',
            'bairro' => $_GET['bairro'] ?? '',
            'medico' => trim((string)($_GET['medico'] ?? '')),
            // Ordenar por preço também revelaria valores a quem não entrou na conta
            'ordem' => Auth::check() || !in_array($_GET['ordem'] ?? '', ['menor_preco', 'maior_desconto'], true) ? ($_GET['ordem'] ?? 'relevancia') : 'relevancia',
            'preco_max' => Auth::check() ? ($_GET['preco_max'] ?? '') : '',
            'pagina' => $_GET['pagina'] ?? 1,
        ];
        $bairroPaciente = $u['bairro'] ?? null;
        $res = Catalog::search($f, $bairroPaciente);
        $sugeridas = ($f['q'] || $f['categoria'] || $f['especialidade'] || $f['medico']) ? Catalog::suggestedClinics($f, $bairroPaciente, 4) : [];
        $cat = $f['categoria'] ? DB::one('SELECT * FROM categories WHERE slug = ?', [$f['categoria']]) : null;
        view('public/search', [
            'f' => $f, 'res' => $res, 'sugeridas' => $sugeridas, 'cat' => $cat,
            'categorias' => Catalog::categories(), 'especialidades' => Catalog::specialties(), 'bairros' => Catalog::bairros(),
            'title' => $cat['nome'] ?? ($f['q'] ? 'Busca: ' . $f['q'] : 'Ofertas'),
        ]);
    }

    public function category(string $slug): void
    {
        $_GET['categoria'] = $slug;
        $this->search();
    }

    public function offer(string $idSlug): void
    {
        $o = Catalog::offer((int)$idSlug);
        if (!$o) abort(404, 'Esta oferta não está mais disponível.');
        $clinic = Contatos::publica(DB::one('SELECT * FROM clinics WHERE id = ?', [$o['clinic_id']]));
        $doctor = $o['doctor_id'] ? DB::one('SELECT d.*, s.nome AS especialidade FROM doctors d LEFT JOIN specialties s ON s.id = d.specialty_id WHERE d.id = ?', [$o['doctor_id']]) : null;
        // Mesmo procedimento em outras clínicas — comparação de preço como no Mercado Livre
        $similares = DB::all(
            'SELECT o.*, cl.nome AS clinica, cl.slug AS clinica_slug, cl.bairro, cl.rating_avg, cl.rating_count, cl.logo AS clinica_logo,
                    c.nome AS categoria, c.icone AS categoria_icone, s.nome AS especialidade, d.nome AS medico
             FROM offers o JOIN clinics cl ON cl.id = o.clinic_id JOIN categories c ON c.id = o.category_id
             LEFT JOIN specialties s ON s.id = o.specialty_id LEFT JOIN doctors d ON d.id = o.doctor_id
             WHERE o.ativo = 1 AND o.id <> ? AND o.category_id = ? AND ' . Catalog::sellableClinicSql() . '
               AND (o.estoque IS NULL OR o.estoque > 0)
             ORDER BY CASE WHEN o.titulo = ? THEN 0 ELSE 1 END, o.preco LIMIT 4',
            [$o['id'], $o['category_id'], $o['titulo']]);
        foreach ($similares as &$s) $s['titulo'] = Contatos::publico($s['titulo']);
        unset($s);
        $reviews = Reviews::list((int)$o['clinic_id'], 4);
        view('public/offer', ['o' => $o, 'clinic' => $clinic, 'doctor' => $doctor, 'similares' => $similares, 'reviews' => $reviews,
            'title' => $o['titulo'] . ' — ' . $o['clinica'],
            'metaDesc' => $o['titulo'] . ' na ' . $o['clinica'] . ' (' . $o['bairro'] . '). Pague online e agende com a clínica.']);
    }

    public function clinic(string $slug): void
    {
        $c = DB::one('SELECT * FROM clinics cl WHERE slug = ? AND ' . Catalog::sellableClinicSql(), [$slug]);
        if (!$c) abort(404, 'Clínica não encontrada.');
        $c = Contatos::publica($c);
        $c['descricao'] = Contatos::semPreco($c['descricao']);
        $catSel = $_GET['categoria'] ?? '';
        $ofertas = Catalog::search(['clinica' => $c['id'], 'categoria' => $catSel, 'ordem' => 'relevancia'], null, 100)['items'];
        $catsDaClinica = DB::all('SELECT DISTINCT c.slug, c.nome, c.ordem FROM offers o JOIN categories c ON c.id = o.category_id
                                  WHERE o.clinic_id = ? AND o.ativo = 1 ORDER BY c.ordem', [$c['id']]);
        $medicos = DB::all('SELECT d.*, s.nome AS especialidade FROM doctors d LEFT JOIN specialties s ON s.id = d.specialty_id
                            WHERE d.clinic_id = ? AND d.ativo = 1 ORDER BY d.nome', [$c['id']]);
        $ordemAval = in_array($_GET['avaliacoes'] ?? '', ['melhores', 'piores'], true) ? $_GET['avaliacoes'] : 'recentes';
        $reviews = Reviews::list((int)$c['id'], 30, $ordemAval);
        $resumo = Reviews::summary((int)$c['id']);
        $fotos = Catalog::photos((int)$c['id']);
        $servicos = Catalog::clinicServices((int)$c['id']);
        $fav = Auth::check() && DB::value('SELECT COUNT(*) FROM favorites WHERE user_id = ? AND clinic_id = ?', [Auth::id(), $c['id']]);
        view('public/clinic', compact('c', 'ofertas', 'catsDaClinica', 'catSel', 'medicos', 'reviews', 'resumo', 'fotos', 'servicos', 'ordemAval', 'fav') + ['title' => $c['nome']]);
    }

    public function forClinics(): void
    {
        view('public/for_clinics', ['title' => 'Venda seus procedimentos na Facilit Saúde',
            'comissao' => (float)setting('comissao_padrao', 12)]);
    }

    public function howItWorks(): void
    {
        view('public/how', ['title' => 'Como funciona']);
    }

    public function terms(): void
    {
        view('public/terms', ['title' => 'Termos de uso e privacidade']);
    }
}
