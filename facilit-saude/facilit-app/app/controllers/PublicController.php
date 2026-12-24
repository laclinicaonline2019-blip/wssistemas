<?php
declare(strict_types=1);

final class PublicController
{
    /** Faixas da página inicial; o administrador muda a ordem e desliga as que não quer. */
    public const FAIXAS = ['categorias' => 'Categorias com imagem', 'campanhas' => 'Campanhas do dia', 'promocoes' => 'Promoções com prazo', 'pacotes' => 'Pacotes e check-ups', 'perto' => 'No bairro do cliente', 'destaques' => 'Ofertas em destaque', 'clinicas' => 'Clínicas em destaque', 'ofertas' => 'Mais procurados', 'whatsapp' => 'Orçamento pelo WhatsApp', 'parceiros' => 'Convite para clínicas'];

    public static function faixas(): array
    {
        $r = [];
        foreach (explode(',', (string)setting('home_faixas', '')) as $x) if (isset(self::FAIXAS[ltrim($x, '-')])) $r[ltrim($x, '-')] = $x[0] !== '-';
        return $r + array_fill_keys(array_keys(self::FAIXAS), true);
    }

    public function home(): void
    {
        $u = Auth::user();
        $local = Campanhas::local();
        $f = self::faixas();
        $tem = fn(string $k, callable $q) => $f[$k] ? $q() : [];
        view('public/home', [
            'faixas' => $f, 'local' => $local, 'campanhas' => $f['campanhas'] ? Campanhas::vitrine($local, 0, (int)setting('carrossel_lote', 8)) : ['itens' => []],
            'banners' => Banners::noAr($local), 'whats' => $f['whatsapp'] ? Banners::whatsapp() : null,
            'categorias' => Catalog::principais(), 'ufs' => Catalog::locais('uf'),
            'bairros' => Catalog::bairros(),
            'destaques' => $tem('destaques', fn() => Catalog::featured(8)), 'ofertas' => $tem('ofertas', fn() => Catalog::bestDeals(8)),
            'promocoes' => $tem('promocoes', fn() => Catalog::faixa('promocoes', $local)), 'pacotes' => $tem('pacotes', fn() => Catalog::faixa('pacotes', $local)),
            'perto' => $f['perto'] && $u && $u['bairro'] ? Catalog::search(['bairro' => $u['bairro']], $u['bairro'], 4)['items'] : [],
            'clinicas' => $tem('clinicas', fn() => Catalog::topClinics(6)),
            'hideTopSearch' => true,
        ]);
    }

    /** Filtros do endereço, já limpos. CEP e "perto de mim" viram ponto no mapa. */
    private static function filtros(): array
    {
        $t = fn($k, $n = 100) => is_string($_GET[$k] ?? null) ? mb_substr(trim($_GET[$k]), 0, $n) : '';
        $f = [];
        foreach (['q', 'categoria', 'procedimento', 'especialidade', 'cidade', 'bairro', 'medico', 'clinica_nome', 'cep'] as $k) $f[$k] = $t($k);
        $f['uf'] = in_array(mb_strtoupper($t('uf')), Geo::UFS, true) ? mb_strtoupper($t('uf')) : '';
        $f['nota'] = in_array($t('nota'), ['3', '4', '4.5'], true) ? $t('nota') : '';
        $f['horario'] = in_array($t('horario'), ['agora', 'sab', 'dom', 'noite', 'cedo'], true) ? $t('horario') : '';
        $f['promocao'] = $t('promocao') === '1' ? '1' : '';
        $f['tipo'] = in_array($t('tipo'), ['pacote', 'procedimento'], true) ? $t('tipo') : '';
        $f['raio'] = in_array($t('raio'), ['2', '5', '10', '25', '50', '100'], true) ? $t('raio') : '';
        $f['lat'] = is_numeric($t('lat')) && abs((float)$t('lat')) <= 90 ? (string)round((float)$t('lat'), 3) : '';
        $f['lng'] = is_numeric($t('lng')) && abs((float)$t('lng')) <= 180 ? (string)round((float)$t('lng'), 3) : '';
        if ($f['lat'] === '' || $f['lng'] === '') $f['lat'] = $f['lng'] = '';
        $f['aviso'] = '';
        if ($f['cep'] !== '') {
            // Cada CEP novo consulta um serviço de fora: limite por visitante
            $g = Security::hit('cep', 30, 600, 600) ? Geo::cep($f['cep']) : null;
            if ($g && $g['lat'] !== null) { $f['lat'] = (string)$g['lat']; $f['lng'] = (string)$g['lng']; if ($f['raio'] === '') $f['raio'] = '10'; }
            elseif ($g && $g['cidade']) { $f['uf'] = $f['uf'] ?: (string)$g['uf']; $f['cidade'] = $f['cidade'] ?: (string)$g['cidade']; $f['aviso'] = 'Não achamos o ponto exato deste CEP. Mostrando ' . $g['cidade'] . '.'; }
            else $f['aviso'] = 'CEP não encontrado. Confira o número ou escolha a cidade.';
        }
        if ($f['lat'] === '') $f['raio'] = '';
        $ordens = ['relevancia', 'avaliacao', 'mais_vendidos', 'distancia', 'menor_preco', 'maior_desconto'];
        $f['ordem'] = in_array($t('ordem'), $ordens, true) ? $t('ordem') : ($f['lat'] !== '' ? 'distancia' : 'relevancia');
        // Ordenar ou filtrar por preço também revelaria valores a quem não entrou na conta
        if (!Auth::check() && in_array($f['ordem'], ['menor_preco', 'maior_desconto'], true)) $f['ordem'] = 'relevancia';
        $f['preco_max'] = Auth::check() && $t('preco_max') !== '' ? (string)parse_money($t('preco_max')) : '';
        $f['pagina'] = max(1, min(500, (int)$t('pagina')));
        return $f;
    }

    public function search(): void
    {
        $u = Auth::user();
        $f = self::filtros();
        $bairroPaciente = $u['bairro'] ?? null;
        $res = Catalog::search($f, $bairroPaciente);
        if ($f['pagina'] === 1) Catalog::anotar($f, $res['total']);
        $sugeridas = ($f['q'] || $f['categoria'] || $f['especialidade'] || $f['medico']) && $f['pagina'] === 1 ? Catalog::suggestedClinics($f, $bairroPaciente, 4) : [];
        $cat = $f['categoria'] ? DB::one('SELECT * FROM categories WHERE slug = ? AND ativo = 1', [$f['categoria']]) : null;
        view('public/search', [
            'f' => $f, 'res' => $res, 'sugeridas' => $sugeridas, 'cat' => $cat, 'proc' => $f['procedimento'] ? DB::one("SELECT * FROM procedures WHERE slug = ? AND status = 'aprovado' AND ativo = 1", [$f['procedimento']]) : null,
            'subs' => $cat ? DB::all('SELECT nome, slug FROM categories WHERE parent_id = ? AND ativo = 1 ORDER BY ordem, nome', [$cat['id']]) : [],
            'categorias' => Catalog::arvore(), 'especialidades' => Catalog::specialties(), 'op' => Catalog::opcoes($f), 'whats' => Banners::whatsapp(),
            'title' => $cat['nome'] ?? ($f['q'] ? 'Busca: ' . $f['q'] : 'Ofertas'),
        ]);
    }

    /** Listas ligadas da pesquisa, para a tela trocar cidade e bairro sem recarregar. Sem preço. */
    public function options(): void
    {
        Security::throttle('opcoes', 240, 300, 300);
        json_out(Catalog::opcoes(self::filtros()));
    }

    /** Menu "Clínicas Parceiras". */
    public function clinics(): void
    {
        $f = self::filtros();
        $f['clinica_nome'] = $f['clinica_nome'] ?: $f['q'];
        view('public/clinics', ['f' => $f, 'res' => Catalog::clinicas($f), 'categorias' => Catalog::arvore(), 'op' => Catalog::opcoes($f), 'title' => 'Clínicas Parceiras', 'metaDesc' => 'Conheça as clínicas e laboratórios parceiros da Facilit Saúde: especialidades, horários, avaliações, promoções e pacotes.']);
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
             WHERE ' . Catalog::visivelSql() . ' AND o.id <> ? AND o.category_id = ? AND ' . Catalog::sellableClinicSql() . '
               AND (o.estoque IS NULL OR o.estoque > 0)
             ORDER BY CASE WHEN o.procedure_id = ? THEN 0 ELSE 1 END, ' . (Auth::check() ? 'o.preco' : 'cl.rating_avg DESC, o.id') . ' LIMIT 4',
            [$o['id'], $o['category_id'], (int)$o['procedure_id']]);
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
                                  WHERE o.clinic_id = ? AND ' . Catalog::visivelSql() . ' ORDER BY c.ordem', [$c['id']]);
        $medicos = DB::all('SELECT d.*, s.nome AS especialidade FROM doctors d LEFT JOIN specialties s ON s.id = d.specialty_id
                            WHERE d.clinic_id = ? AND d.ativo = 1 ORDER BY d.nome', [$c['id']]);
        $ordemAval = in_array($_GET['avaliacoes'] ?? '', ['melhores', 'piores'], true) ? $_GET['avaliacoes'] : 'recentes';
        $reviews = Reviews::list((int)$c['id'], 30, $ordemAval);
        $resumo = Reviews::summary((int)$c['id']);
        $fotos = Catalog::photos((int)$c['id']);
        $servicos = Catalog::clinicServices((int)$c['id']);
        $fav = Auth::check() && DB::value('SELECT COUNT(*) FROM favorites WHERE user_id = ? AND clinic_id = ?', [Auth::id(), $c['id']]);
        $campanhas = Campanhas::vitrine(['cidade' => '', 'bairro' => ''], 0, 12, ['clinica' => (int)$c['id']])['itens'];
        $unidades = DB::all('SELECT nome, slug, bairro, cidade FROM clinics cl WHERE (cl.id = ? OR cl.matriz_id = ?) AND cl.id <> ? AND ' . Catalog::sellableClinicSql() . ' ORDER BY nome', [$c['matriz_id'] ?: $c['id'], $c['matriz_id'] ?: $c['id'], $c['id']]);
        $aberta = Geo::aberta($c['horarios']);
        view('public/clinic', compact('campanhas', 'unidades', 'aberta', 'c', 'ofertas', 'catsDaClinica', 'catSel', 'medicos', 'reviews', 'resumo', 'fotos', 'servicos', 'ordemAval', 'fav') + ['title' => $c['nome']]);
    }

    public function forClinics(): void
    {
        view('public/for_clinics', ['title' => 'Venda seus procedimentos na Facilit Saúde']);
    }

    public function howItWorks(): void
    {
        view('public/how', ['title' => 'Como funciona']);
    }

    public function terms(): void
    {
        view('public/terms', ['title' => 'Termos de uso']);
    }

    public function privacy(): void
    {
        view('public/privacy', ['title' => 'Política de privacidade']);
    }

    /** Conta o clique do banner e segue para o destino. */
    public function banner(string $id): void
    {
        $b = DB::one("SELECT * FROM banners WHERE id = ? AND ativo = 1", [(int)$id]);
        if (!$b) redirect('/');
        if (Security::hit('banner', 20, 600, 600)) DB::run('UPDATE banners SET cliques = cliques + 1 WHERE id = ?', [$b['id']]);
        redirect($b['tipo'] === 'whatsapp' ? wa_link((string)($b['telefone'] ?: setting('contato_whatsapp')), (string)$b['mensagem']) : ($b['link'] ?: '/'));
    }
}
