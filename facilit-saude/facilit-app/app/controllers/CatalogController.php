<?php
declare(strict_types=1);

/** Administração → Serviços e Categorias, Procedimentos (catálogo mestre) e Banners. */
final class CatalogController
{
    public function __construct()
    {
        Auth::requireRole('admin');
    }

    private function dono(string $msg, string $para): never
    {
        keep_old();
        flash('erro', $msg);
        redirect($para);
    }

    private static function lista(string $k): ?string
    {
        return mb_substr(implode(', ', array_unique(array_filter(array_map('trim', preg_split('/[,;\n]+/', (string)input($k)))))), 0, 2000) ?: null;
    }

    private static function apagarImagem(?string $arq): void
    {
        $f = PUBLIC_DIR . '/uploads/' . $arq;
        if ($arq && is_file($f) && str_starts_with((string)realpath($f), (string)realpath(PUBLIC_DIR . '/uploads'))) @unlink($f);
    }

    /* ---------- Categorias e subcategorias ---------- */

    public function categories(): void
    {
        $cats = DB::all('SELECT ca.*, m.nome AS mae, cl.nome AS clinica_criadora, (SELECT COUNT(*) FROM offers o WHERE o.category_id = ca.id AND o.ativo = 1) AS ofertas, (SELECT COUNT(*) FROM procedures p WHERE p.category_id = ca.id AND p.status = \'aprovado\') AS procs
            FROM categories ca LEFT JOIN categories m ON m.id = ca.parent_id LEFT JOIN clinics cl ON cl.id = ca.criada_por_clinic_id
            ORDER BY ca.situacao = \'pendente\' DESC, COALESCE(m.ordem, ca.ordem), COALESCE(m.nome, ca.nome), ca.parent_id IS NOT NULL, ca.ordem, ca.nome');
        view('admin/categories', ['cats' => $cats, 'esps' => DB::all('SELECT * FROM specialties ORDER BY nome'), 'padrao' => Commission::padrao(), 'title' => 'Serviços e Categorias'], 'panel');
    }

    public function categoryForm(?string $id = null): void
    {
        $c = $id ? DB::one('SELECT * FROM categories WHERE id = ?', [(int)$id]) : null;
        if ($id && !$c) abort(404);
        view('admin/category', ['c' => $c, 'maes' => DB::all('SELECT id, nome FROM categories WHERE parent_id IS NULL AND id <> ? ORDER BY ordem, nome', [(int)$id]), 'padrao' => Commission::padrao(), 'title' => $c ? $c['nome'] : 'Nova categoria'], 'panel');
    }

    public function categorySave(): void
    {
        $id = (int)input('id');
        $c = $id ? DB::one('SELECT * FROM categories WHERE id = ?', [$id]) : null;
        if ($id && !$c) abort(404);
        $volta = 'admin/categorias/' . ($id ?: 'nova');
        $nome = mb_substr(trim((string)input('nome')), 0, 100);
        if (mb_strlen($nome) < 3) $this->dono('Nome inválido.', $volta);
        $mae = (int)input('parent_id') ?: null;
        if ($mae && ($mae === $id || !DB::value('SELECT COUNT(*) FROM categories WHERE id = ? AND parent_id IS NULL', [$mae]) || DB::value('SELECT COUNT(*) FROM categories WHERE parent_id = ?', [$id ?: 0]))) $this->dono('A categoria principal escolhida não serve. Subcategorias têm um nível só.', $volta);
        $d = ['nome' => $nome, 'parent_id' => $mae, 'icone' => preg_replace('/[^a-z]/', '', (string)input('icone')) ?: 'tag', 'descricao' => mb_substr(trim((string)input('descricao')), 0, 250) ?: null, 'sinonimos' => self::lista('sinonimos') ?? '', 'ordem' => (int)input('ordem', 50),
            'destaque' => input('destaque') ? 1 : 0, 'requer_avaliacao' => input('requer_avaliacao') ? 1 : 0, 'exige_habilitacao' => input('exige_habilitacao') ? 1 : 0, 'permite_campanha' => input('permite_campanha') ? 1 : 0, 'aviso' => mb_substr(trim((string)input('aviso')), 0, 500) ?: null,
            'ativo' => input('ativo') ? 1 : 0, 'situacao' => input('ativo') ? 'aprovada' : ($c['situacao'] ?? 'rascunho')];
        try {
            $pct = Commission::ler(input('commission_pct'));
            if ($img = save_image_upload('imagem', 'categorias', 1000)) { $d['imagem'] = $img; self::apagarImagem($c['imagem'] ?? null); }
            elseif (input('sem_imagem')) { $d['imagem'] = null; self::apagarImagem($c['imagem'] ?? null); }
        } catch (RuntimeException $e) { $this->dono($e->getMessage(), $volta); }
        if (!$id) {
            $d['slug'] = slugify($nome);
            if (DB::value('SELECT COUNT(*) FROM categories WHERE slug = ?', [$d['slug']])) $this->dono('Já existe uma categoria com esse nome.', $volta);
            $id = DB::insert('categories', $d + ['created_at' => now()]);
        } else DB::update('categories', $d, 'id = :id', ['id' => $id]);
        $atual = $c && $c['commission_pct'] !== null ? (float)$c['commission_pct'] : null;
        if ($pct !== $atual || !$c) {
            if (!Auth::adminPode('comissoes')) { if ($pct !== $atual) flash('warn', 'A comissão não mudou: só administradores com a área "Definir comissões" podem alterar.'); }
            elseif ($msg = Commission::schedule('categoria', $id, $pct, (string)input('vigencia', date('Y-m-d')), trim((string)input('motivo')))) flash('ok', 'Clínicas avisadas: ' . $msg);
        }
        Security::audit('categoria.salvar', 'category', $id, $d);
        flash('ok', $d['ativo'] ? 'Categoria salva e no ar.' : 'Categoria salva como rascunho. Veja a prévia e marque "Publicada" quando estiver pronta.');
        redirect($d['ativo'] ? 'admin/categorias' : 'admin/categorias/' . $id);
    }

    public function categoryAction(string $id): void
    {
        $c = DB::one('SELECT * FROM categories WHERE id = ?', [(int)$id]);
        if (!$c) abort(404);
        $a = (string)input('acao');
        if ($a === 'alternar' || $a === 'aprovar') {
            $on = $a === 'aprovar' || !(int)$c['ativo'];
            DB::update('categories', ['ativo' => $on ? 1 : 0, 'situacao' => $on ? 'aprovada' : $c['situacao']], 'id = :id', ['id' => $c['id']]);
            if ($a === 'aprovar' && $c['criada_por_clinic_id']) notify(null, (int)$c['criada_por_clinic_id'], 'A categoria "' . $c['nome'] . '" foi aprovada.', 'painel/servicos', 'catalogo');
            flash('ok', $on ? 'Categoria no ar.' : 'Categoria desativada. O histórico continua guardado.');
        } elseif ($a === 'recusar') {
            DB::update('categories', ['ativo' => 0, 'situacao' => 'recusada'], 'id = :id', ['id' => $c['id']]);
            if ($c['criada_por_clinic_id']) notify(null, (int)$c['criada_por_clinic_id'], 'A categoria "' . $c['nome'] . '" não foi aprovada. ' . mb_substr(trim((string)input('motivo')), 0, 120), 'painel/servicos', 'catalogo');
            flash('ok', 'Sugestão recusada e clínica avisada.');
        } elseif ($a === 'excluir') {
            $i = (int)$c['id'];
            $usos = (int)DB::value("SELECT (SELECT COUNT(*) FROM offers WHERE category_id = ?) + (SELECT COUNT(*) FROM procedures WHERE category_id = ?) + (SELECT COUNT(*) FROM categories WHERE parent_id = ?) + (SELECT COUNT(*) FROM order_items WHERE category_id = ?) + (SELECT COUNT(*) FROM referrals WHERE category_id = ?) + (SELECT COUNT(*) FROM commission_rules WHERE tipo = 'categoria' AND alvo_id = ?) + (SELECT COUNT(*) FROM quote_items WHERE category_id = ?)", array_fill(0, 7, $i));
            if ($usos) { flash('erro', 'Esta categoria tem procedimentos ou histórico ligados. Desative em vez de excluir.'); redirect('admin/categorias'); }
            DB::run('DELETE FROM clinic_services WHERE category_id = ?', [$i]);
            DB::run('DELETE FROM categories WHERE id = ?', [$i]);
            self::apagarImagem($c['imagem']);
            flash('ok', 'Categoria excluída.');
        }
        Security::audit('categoria.' . preg_replace('/[^a-z]/', '', $a), 'category', (int)$c['id'], ['nome' => $c['nome']]);
        redirect('admin/categorias');
    }

    /* ---------- Procedimentos ---------- */

    public function procedures(): void
    {
        $st = (string)($_GET['status'] ?? ''); $q = trim((string)($_GET['q'] ?? '')); $cat = (int)($_GET['categoria'] ?? 0);
        $pag = max(1, (int)($_GET['pagina'] ?? 1));
        $w = "p.status <> 'recusado'"; $p = [];
        if ($st === 'pendente') $w = "p.status = 'pendente'";
        if ($st === 'recusado') $w = "p.status = 'recusado'";
        if ($cat) { $w .= ' AND p.category_id = ?'; $p[] = $cat; }
        if ($q !== '') { $e = array_column(DB::all('SELECT id FROM procedures WHERE nome LIKE ? OR sinonimos LIKE ? OR chave LIKE ?', ["%$q%", "%$q%", '%' . Procedimentos::chave($q) . '%']), 'id'); $w .= ' AND p.id IN (' . (implode(',', array_map('intval', $e)) ?: '0') . ')'; }
        $total = (int)DB::value("SELECT COUNT(*) FROM procedures p WHERE $w", $p);
        $list = DB::all("SELECT p.*, c.nome AS categoria, cl.nome AS clinica, (SELECT COUNT(*) FROM offers o WHERE o.procedure_id = p.id AND o.ativo = 1) AS ofertas FROM procedures p JOIN categories c ON c.id = p.category_id LEFT JOIN clinics cl ON cl.id = p.sugerido_por_clinic_id
            WHERE $w ORDER BY p.status = 'pendente' DESC, c.ordem, p.ordem, p.nome LIMIT 50 OFFSET " . ($pag - 1) * 50, $p);
        foreach ($list as &$x) $x['parecidos'] = $x['status'] === 'pendente' ? Procedimentos::parecidos($x['nome'], (int)$x['id']) : [];
        view('admin/procedures', ['list' => $list, 'total' => $total, 'pag' => $pag, 'st' => $st, 'q' => $q, 'cat' => $cat, 'cats' => Catalog::arvore(true),
            'hab' => DB::all("SELECT o.*, c.nome AS clinica, d.nome AS prof, d.conselho FROM offers o JOIN clinics c ON c.id = o.clinic_id LEFT JOIN doctors d ON d.id = o.doctor_id WHERE o.habilitacao = 'pendente' ORDER BY o.id"),
            'npend' => (int)DB::value("SELECT COUNT(*) FROM procedures WHERE status = 'pendente'"), 'title' => 'Procedimentos'], 'panel');
    }

    public function procedureForm(?string $id = null): void
    {
        $p = $id ? DB::one('SELECT * FROM procedures WHERE id = ?', [(int)$id]) : null;
        if ($id && !$p) abort(404);
        view('admin/procedure', ['p' => $p, 'cats' => Catalog::arvore(true), 'parecidos' => $p ? Procedimentos::parecidos($p['nome'], (int)$p['id']) : [],
            'ofertas' => $p ? DB::all('SELECT o.*, c.nome AS clinica, c.bairro, c.cidade FROM offers o JOIN clinics c ON c.id = o.clinic_id WHERE o.procedure_id = ? ORDER BY o.ativo DESC, o.preco LIMIT 100', [$p['id']]) : [], 'title' => $p ? $p['nome'] : 'Novo procedimento'], 'panel');
    }

    public function procedureSave(): void
    {
        $id = (int)input('id');
        $p = $id ? DB::one('SELECT * FROM procedures WHERE id = ?', [$id]) : null;
        if ($id && !$p) abort(404);
        $volta = 'admin/procedimentos/' . ($id ?: 'novo');
        $nome = mb_substr(trim((string)input('nome')), 0, 190);
        $cat = DB::one('SELECT * FROM categories WHERE id = ?', [(int)input('category_id')]);
        if (mb_strlen($nome) < 4 || !$cat) $this->dono('Informe o nome e a categoria.', $volta);
        $k = Procedimentos::chave($nome);
        if ($dup = DB::one("SELECT * FROM procedures WHERE chave = ? AND id <> ? AND status <> 'recusado'", [$k, $id])) $this->dono('Já existe: "' . $dup['nome'] . '". Um nome só por procedimento evita duplicidade; use sinônimos.', $volta);
        $d = ['nome' => $nome, 'chave' => $k, 'category_id' => $cat['id'], 'sinonimos' => self::lista('sinonimos'), 'descricao' => mb_substr(trim((string)input('descricao')), 0, 3000) ?: null, 'preparo' => mb_substr(trim((string)input('preparo')), 0, 3000) ?: null,
            'aviso' => mb_substr(trim((string)input('aviso')), 0, 500) ?: null, 'ordem' => (int)input('ordem', 50), 'requer_avaliacao' => input('requer_avaliacao') ? 1 : 0, 'exige_habilitacao' => input('exige_habilitacao') ? 1 : 0, 'permite_campanha' => input('permite_campanha') ? 1 : 0,
            'destaque' => input('destaque') ? 1 : 0, 'ativo' => input('ativo') ? 1 : 0, 'updated_at' => now()];
        try {
            if ($img = save_image_upload('imagem', 'procedimentos', 1000)) { $d['imagem'] = $img; self::apagarImagem($p['imagem'] ?? null); }
            elseif (input('sem_imagem')) { $d['imagem'] = null; self::apagarImagem($p['imagem'] ?? null); }
        } catch (RuntimeException $e) { $this->dono($e->getMessage(), $volta); }
        DB::tx(function () use (&$id, $p, $d, $nome, $cat) {
            if (!$p) { $id = DB::insert('procedures', $d + ['slug' => Procedimentos::slugLivre($nome), 'status' => 'aprovado', 'created_at' => now()]); return; }
            DB::update('procedures', $d, 'id = :id', ['id' => $id]);
            // O nome vale para todas as clínicas; o que já foi vendido guarda o nome antigo no pedido
            DB::run("UPDATE offers SET titulo = ?, slug = ?, category_id = ? WHERE procedure_id = ? AND tipo = 'procedimento'", [$nome, slugify($nome), $cat['id'], $id]);
            DB::run("UPDATE offers SET titulo = CONCAT(?, ' (', sessoes, ' sessões)'), category_id = ? WHERE procedure_id = ? AND tipo = 'sessoes'", [$nome, $cat['id'], $id]);
        });
        Security::audit('procedimento.salvar', 'procedure', $id, ['nome' => $nome]);
        flash('ok', $d['ativo'] ? 'Procedimento salvo e no ar.' : 'Procedimento salvo sem publicar. Confira a prévia abaixo.');
        redirect('admin/procedimentos/' . $id);
    }

    public function procedureAction(string $id): void
    {
        $p = DB::one('SELECT * FROM procedures WHERE id = ?', [(int)$id]);
        if (!$p) abort(404);
        $a = (string)input('acao'); $para = 'admin/procedimentos';
        $avisa = fn(string $t) => $p['sugerido_por_clinic_id'] ? notify(null, (int)$p['sugerido_por_clinic_id'], mb_substr($t, 0, 250), 'painel/ofertas', 'catalogo') : null;
        try {
            if ($a === 'aprovar') { DB::update('procedures', ['status' => 'aprovado', 'ativo' => 1, 'motivo' => null, 'updated_at' => now()], 'id = :id', ['id' => $p['id']]); $avisa('O procedimento "' . $p['nome'] . '" foi aprovado e já aparece no site.'); flash('ok', 'Aprovado.'); $para .= '?status=pendente'; }
            elseif ($a === 'recusar') {
                $m = mb_substr(trim((string)input('motivo')), 0, 200);
                if (mb_strlen($m) < 3) throw new RuntimeException('Informe o motivo. A clínica recebe esse texto.');
                DB::update('procedures', ['status' => 'recusado', 'motivo' => $m, 'updated_at' => now()], 'id = :id', ['id' => $p['id']]); $avisa('O procedimento "' . $p['nome'] . '" não entrou no catálogo: ' . $m); flash('ok', 'Recusado e clínica avisada.'); $para .= '?status=pendente';
            } elseif ($a === 'juntar') { Procedimentos::juntar((int)$p['id'], (int)input('para')); $avisa('"' . $p['nome'] . '" já existia no catálogo. Sua oferta foi ligada ao nome oficial.'); flash('ok', 'Procedimentos unidos. As ofertas foram para o nome oficial.'); }
            elseif ($a === 'alternar') { DB::update('procedures', ['ativo' => $p['ativo'] ? 0 : 1, 'updated_at' => now()], 'id = :id', ['id' => $p['id']]); flash('ok', $p['ativo'] ? 'Desativado. As ofertas saem do site, e o histórico continua.' : 'Ativado.'); }
            elseif ($a === 'excluir') {
                if (Procedimentos::emUso((int)$p['id'])) throw new RuntimeException('Este procedimento tem ofertas ou histórico. Desative em vez de excluir.');
                DB::run('DELETE FROM procedures WHERE id = ?', [$p['id']]); self::apagarImagem($p['imagem']); flash('ok', 'Procedimento excluído.');
            }
            Security::audit('procedimento.' . preg_replace('/[^a-z]/', '', $a), 'procedure', (int)$p['id'], ['nome' => $p['nome']]);
        } catch (RuntimeException $e) { flash('erro', $e->getMessage()); }
        redirect($para);
    }

    /** Conferência do registro profissional de uma oferta (odontologia, estética...). */
    public function qualification(string $id): void
    {
        $o = DB::one("SELECT * FROM offers WHERE id = ? AND habilitacao = 'pendente'", [(int)$id]);
        if (!$o) abort(404);
        $ok = input('acao') === 'aprovar'; $m = mb_substr(trim((string)input('motivo')), 0, 150);
        if (!$ok && mb_strlen($m) < 3) { flash('erro', 'Informe o motivo. A clínica recebe esse texto.'); redirect('admin/procedimentos?status=habilitacao'); }
        DB::update('offers', ['habilitacao' => $ok ? 'ok' : 'recusada'], 'id = :id', ['id' => $o['id']]);
        notify(null, (int)$o['clinic_id'], mb_substr($ok ? 'Habilitação conferida: "' . $o['titulo'] . '" já aparece no site.' : 'Habilitação não aceita em "' . $o['titulo'] . '": ' . $m, 0, 250), 'painel/ofertas', 'catalogo');
        Security::audit($ok ? 'habilitacao.aprovar' : 'habilitacao.recusar', 'offer', (int)$o['id'], ['motivo' => $m]);
        flash('ok', $ok ? 'Habilitação aprovada.' : 'Habilitação recusada.');
        redirect('admin/procedimentos?status=habilitacao');
    }

    /* ---------- Banners e textos da página inicial ---------- */

    public function banners(): void
    {
        $e = isset($_GET['editar']) ? DB::one('SELECT * FROM banners WHERE id = ?', [(int)$_GET['editar']]) : null;
        view('admin/banners', ['list' => DB::all("SELECT * FROM banners ORDER BY tipo = 'whatsapp' DESC, ordem, id"), 'e' => $e, 'title' => 'Página inicial e banners'], 'panel');
    }

    public function bannerSave(): void
    {
        $id = (int)input('id');
        $b = $id ? DB::one('SELECT * FROM banners WHERE id = ?', [$id]) : null;
        if ($id && !$b) abort(404);
        if ($b && input('acao') === 'excluir' && $b['tipo'] !== 'whatsapp') { DB::run('DELETE FROM banners WHERE id = ?', [$id]); self::apagarImagem($b['imagem']); Security::audit('banner.excluir', 'banner', $id); flash('ok', 'Banner excluído.'); redirect('admin/banners'); }
        $volta = 'admin/banners' . ($id ? '?editar=' . $id : '');
        $t = fn($k, $n) => mb_substr(trim((string)input($k)), 0, $n) ?: null;
        $dt = function (string $k, string $h) { $v = trim((string)input($k)); $x = $v ? strtotime("$v $h") : false; return $x ? date('Y-m-d H:i:s', $x) : null; };
        $d = ['titulo' => $t('titulo', 150), 'descricao' => $t('descricao', 500), 'botao' => $t('botao', 80), 'link' => $t('link', 250), 'telefone' => $t('telefone', 20), 'mensagem' => $t('mensagem', 500), 'horario' => $t('horario', 150),
            'cidade' => $t('cidade', 100), 'bairro' => $t('bairro', 100), 'inicio' => $dt('inicio', '00:00:00'), 'fim' => $dt('fim', '23:59:59'), 'ordem' => (int)input('ordem', 10), 'ativo' => input('ativo') ? 1 : 0];
        if (!$d['titulo']) $this->dono('Informe o título.', $volta);
        if ($d['link'] && !preg_match('#^(https://[^\s]+|/?[a-z0-9][^\s:]*)$#i', $d['link'])) $this->dono('O link precisa ser uma página do site (ex.: campanhas) ou começar com https://', $volta);
        if ($d['fim'] && $d['inicio'] && $d['fim'] < $d['inicio']) $this->dono('O fim precisa ser depois do início.', $volta);
        if (preg_match('/(?:menor|melhor) preço (?:garantido|do (?:brasil|mercado))|garant\w+ o menor|100% garantido|cura garantida|resultado garantido/iu', $d['titulo'] . ' ' . $d['descricao'])) $this->dono('Evite promessa absoluta (menor preço garantido, resultado garantido): publicidade em saúde não permite.', $volta);
        try { if ($img = save_image_upload('imagem', 'banners', 1600)) { $d['imagem'] = $img; self::apagarImagem($b['imagem'] ?? null); } elseif (input('sem_imagem')) { $d['imagem'] = null; self::apagarImagem($b['imagem'] ?? null); } } catch (RuntimeException $e) { $this->dono($e->getMessage(), $volta); }
        if ($b) DB::update('banners', $d, 'id = :id', ['id' => $id]); else $id = DB::insert('banners', $d + ['tipo' => 'banner', 'created_at' => now()]);
        Security::audit('banner.salvar', 'banner', $id);
        flash('ok', 'Salvo.' . ($d['ativo'] ? '' : ' Está desligado e não aparece no site.'));
        redirect('admin/banners');
    }

    /** Ordem e quais faixas aparecem na página inicial. */
    public function homeSave(): void
    {
        $o = (array)($_POST['ordem'] ?? []); $l = (array)($_POST['ligada'] ?? []);
        $f = array_keys(PublicController::FAIXAS);
        usort($f, fn($a, $b) => (int)($o[$a] ?? 99) <=> (int)($o[$b] ?? 99));
        set_setting('home_faixas', implode(',', array_map(fn($x) => (isset($l[$x]) ? '' : '-') . $x, $f)));
        Security::audit('home.organizar', 'setting');
        flash('ok', 'Página inicial organizada.');
        redirect('admin/banners');
    }
}
