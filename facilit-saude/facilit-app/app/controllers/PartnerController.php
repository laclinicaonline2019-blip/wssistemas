<?php
declare(strict_types=1);

/** Clínicas parceiras: cadastro pelo administrador, filiais, equipe, comissões por regra, gerenciamento e planilhas. */
final class PartnerController
{
    private function falha(array $erros, string $para): never
    {
        keep_old();
        foreach ($erros as $e) flash('erro', $e);
        redirect($para);
    }

    /* ---------- Administrador: cadastro e edição ---------- */

    private function alvo(string $id): array
    {
        Auth::requireRole('admin');
        return DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$id]) ?? abort(404);
    }

    public function adminForm(?string $id = null): void
    {
        Auth::requireRole('admin');
        $c = $id ? $this->alvo($id) : null;
        view('admin/clinic_form', ['c' => $c, 'matrizes' => DB::all('SELECT id, nome, cidade FROM clinics WHERE matriz_id IS NULL AND id <> ? ORDER BY nome', [(int)$id]), 'cats' => Catalog::categories(),
            'sel' => $c ? array_column(Catalog::clinicServices((int)$c['id']), 'id') : [], 'title' => $c ? 'Editar ' . $c['nome'] : 'Cadastrar Clínica Parceira'], 'panel');
    }

    public function adminSave(): void
    {
        Auth::requireRole('admin');
        $c = (int)input('id') ? $this->alvo((string)input('id')) : null;
        $volta = $c ? 'admin/clinicas/' . $c['id'] . '/editar' : 'admin/clinicas/nova';
        $matriz = !$c && (int)input('matriz_id') ? DB::one('SELECT * FROM clinics WHERE id = ? AND matriz_id IS NULL', [(int)input('matriz_id')]) : null;
        $erros = [];
        $d = Clinicas::ler($_POST, $erros, $c, $matriz);
        foreach (['lat', 'lng'] as $k) if (trim((string)input($k)) !== '') {
            $v = (float)str_replace(',', '.', (string)input($k));
            if ($k === 'lat' ? ($v < -34.5 || $v > 6) : ($v < -74.5 || $v > -28)) $erros[] = 'A posição no mapa precisa ser no Brasil.'; else $d[$k] = round($v, 6);
        }
        if ($erros) $this->falha($erros, $volta);
        try {
            foreach (['logo', 'capa'] as $k) if ($img = save_image_upload($k, 'clinicas')) $d[$k] = $img;
            $servicos = array_map('intval', array_filter((array)($_POST['servicos'] ?? []), 'is_numeric'));
            if ($c) {
                $mudou = array_diff_assoc(array_intersect_key($d, array_flip(['endereco', 'numero', 'bairro', 'cidade', 'uf'])), $c);
                DB::update('clinics', $d, 'id = :id', ['id' => $c['id']]);
                if ($servicos) Catalog::saveClinicServices((int)$c['id'], $servicos, '');
                if (($mudou && !isset($d['lat'])) || $c['lat'] === null) Geo::clinica((int)$c['id']);
                Security::audit('clinica.editar', 'clinic', (int)$c['id'], ['mudou' => array_keys(array_diff_assoc($d, array_intersect_key($c, $d)))]);
                notify(null, (int)$c['id'], 'A equipe Facilit Saúde atualizou os dados da sua clínica.', 'painel/perfil', 'conta');
                flash('ok', 'Dados salvos.');
                redirect('admin/clinicas/' . $c['id']);
            }
            [$id, $link] = DB::tx(function () use ($d, $matriz, $servicos) {
                $st = input('ativa') ? 'ativa' : 'pendente';
                if ($matriz) { $id = Clinicas::criar($d, (int)$matriz['user_id'], $st, $matriz, (bool)input('mesma_conta')); $link = null; }
                else {
                    $r = Clinicas::convidar([], (string)input('resp_nome'), (string)input('resp_email'), (string)input('resp_telefone'), 'responsavel', []);
                    $id = Clinicas::criar($d, $r['user_id'], $st); $link = $r['link'];
                }
                Catalog::saveClinicServices($id, $servicos, '');
                return [$id, $link];
            });
            Geo::clinica($id);
            flash('ok', ($matriz ? 'Filial cadastrada.' : 'Clínica cadastrada.') . ($link ? ' Mandamos o convite por e-mail. Se preferir, copie o link de primeiro acesso (vale 7 dias): ' . $link : ''));
            redirect('admin/clinicas/' . $id);
        } catch (RuntimeException $e) { $this->falha([$e->getMessage()], $volta); }
    }

    /** Autorização da clínica para a Facilit mexer em preços e ofertas em nome dela. */
    public function adminAuthorize(string $id): void
    {
        $c = $this->alvo($id);
        $obs = mb_substr(trim((string)input('obs')), 0, 200);
        if (input('acao') === 'retirar') DB::update('clinics', ['autoriza_admin' => 0, 'autoriza_obs' => null], 'id = :id', ['id' => $c['id']]);
        else {
            if (mb_strlen($obs) < 10) { flash('erro', 'Descreva como a clínica autorizou. Ex.: e-mail da responsável Ana em 10/07.'); redirect('admin/clinicas/' . $c['id'] . '#autorizacao'); }
            DB::update('clinics', ['autoriza_admin' => 1, 'autoriza_obs' => $obs . ' (registrado por ' . Auth::user()['nome'] . ' em ' . date('d/m/Y H:i') . ')'], 'id = :id', ['id' => $c['id']]);
            notify(null, (int)$c['id'], 'Registramos a sua autorização para a Facilit Saúde alterar preços e ofertas. Se não autorizou, desligue em Perfil.', 'painel/perfil', 'conta');
        }
        Security::audit(input('acao') === 'retirar' ? 'clinica.autorizacao_retirada' : 'clinica.autorizacao', 'clinic', (int)$c['id'], ['obs' => $obs]);
        flash('ok', 'Autorização atualizada.');
        redirect('admin/clinicas/' . $c['id'] . '#autorizacao');
    }

    public function adminFeature(string $id): void
    {
        $c = $this->alvo($id);
        $dias = max(0, min(365, (int)input('dias')));
        DB::update('clinics', ['destaque_ate' => $dias ? date('Y-m-d 23:59:59', strtotime("+$dias days")) : null], 'id = :id', ['id' => $c['id']]);
        Security::audit('clinica.destaque', 'clinic', (int)$c['id'], ['dias' => $dias]);
        flash('ok', $dias ? "Clínica em destaque por $dias dias." : 'Destaque retirado.');
        redirect('admin/clinicas/' . $c['id']);
    }

    /* ---------- Administrador dentro do painel da clínica ---------- */

    public function manage(string $id): void
    {
        $c = $this->alvo($id);
        $_SESSION['gerenciar'] = (int)$c['id'];
        Security::audit('gerenciar.entrar', 'clinic', (int)$c['id']);
        redirect('painel');
    }

    public function leave(): void
    {
        Auth::requireRole('admin');
        $id = (int)($_SESSION['gerenciar'] ?? 0);
        unset($_SESSION['gerenciar']);
        if ($id) Security::audit('gerenciar.sair', 'clinic', $id);
        redirect('admin/clinicas' . ($id ? '/' . $id : ''));
    }

    /* ---------- Comissões por regra ---------- */

    public function ruleSave(string $id): void
    {
        $c = $this->alvo($id);
        if (!Auth::adminPode('comissoes')) abort(403, 'Só administradores com a área "Definir comissões" podem alterar.');
        $volta = 'admin/clinicas/' . $c['id'] . '#comissoes';
        try {
            $tipo = (string)input('tipo');
            if (!in_array($tipo, ['categoria', 'procedimento', 'campanha'], true)) throw new RuntimeException('Escolha o tipo da regra.');
            $alvo = (int)input($tipo . '_id');
            if (!$alvo) throw new RuntimeException('Escolha para qual ' . $tipo . ' a regra vale.');
            $pct = input('acao') === 'herdar' ? null : Commission::ler(input('pct'));
            if ($pct === null && input('acao') !== 'herdar') throw new RuntimeException('Digite a comissão. 0 é comissão zero; para voltar a herdar, use o botão da lista.');
            $m = Commission::schedule('cl_' . $tipo, $alvo, $pct, (string)input('vigencia', date('Y-m-d')), trim((string)input('motivo')), (int)$c['id']);
            Security::audit('comissao.regra', 'clinic', (int)$c['id'], ['tipo' => $tipo, 'alvo' => $alvo, 'pct' => $pct, 'vigencia' => input('vigencia')]);
            flash('ok', $m ? 'Registrado e clínica avisada: ' . $m : 'A comissão já é essa.');
        } catch (RuntimeException $e) { flash('erro', $e->getMessage()); }
        redirect($volta);
    }

    /* ---------- Equipe ---------- */

    public function adminTeam(string $id): void
    {
        $c = $this->alvo($id);
        $this->equipeSalvar($c, 'admin/clinicas/' . $c['id'] . '#equipe', true);
    }

    public function team(): void
    {
        $c = Auth::requireClinic();
        view('clinic/team', ['c' => $c, 'equipe' => Clinicas::equipe((int)$c['id']), 'unidades' => Auth::unidades(), 'link' => $_SESSION['convite'] ?? null, 'title' => 'Equipe'], 'panel');
        unset($_SESSION['convite']);
    }

    public function teamSave(): void
    {
        $this->equipeSalvar(Auth::requireClinic(), 'painel/equipe', false);
    }

    private function equipeSalvar(array $c, string $volta, bool $admin): never
    {
        Security::throttle('equipe', 40, 3600);
        $areas = array_filter((array)($_POST['areas'] ?? []), 'is_string');
        try {
            $uid = (int)input('user_id');
            if (input('acao') === 'convidar') {
                // Só unidades em que quem convida é responsável
                $minhas = $admin ? [(int)$c['id']] : (Auth::gerenciando() ? [(int)$c['id']] : array_map(fn($u) => (int)$u['id'], array_filter(Auth::unidades(), fn($u) => $u['papel'] === 'responsavel')));
                $em = array_values(array_intersect(array_map('intval', (array)($_POST['unidades'] ?? [$c['id']])), $minhas)) ?: [(int)$c['id']];
                $r = Clinicas::convidar($em, (string)input('nome'), (string)input('email'), (string)input('telefone'), (string)input('papel'), $areas);
                flash('ok', 'Acesso criado.' . ($r['link'] ? ' O convite foi para o e-mail. Link de primeiro acesso, para enviar só a essa pessoa (vale 7 dias): ' . $r['link'] : ' A pessoa já tinha conta e entra com a mesma senha.'));
            } elseif (input('acao') === 'convite') {
                $u = DB::one('SELECT u.* FROM users u JOIN clinic_users v ON v.user_id = u.id WHERE v.clinic_id = ? AND u.id = ? AND u.last_login_at IS NULL', [$c['id'], $uid]);
                if (!$u) throw new RuntimeException('Esta pessoa já entrou. Ela mesma troca a senha em "Esqueci minha senha".');
                flash('ok', 'Novo link de primeiro acesso (vale 7 dias): ' . Clinicas::convite($uid));
            } else {
                if (!$admin && $uid === Auth::id() && (input('acao') === 'desligar' || input('papel') !== 'responsavel')) throw new RuntimeException('Você não pode retirar o próprio acesso.');
                $v = DB::one('SELECT * FROM clinic_users WHERE clinic_id = ? AND user_id = ?', [$c['id'], $uid]);
                if (!$v) throw new RuntimeException('Esta pessoa não é da equipe.');
                if (input('acao') === 'salvar') Clinicas::mudarAcesso((int)$c['id'], $uid, (string)input('papel'), $areas, true);
                else Clinicas::mudarAcesso((int)$c['id'], $uid, $v['papel'], explode(',', (string)$v['permissoes']), input('acao') === 'religar');
                flash('ok', 'Acesso atualizado. Vale já no próximo clique da pessoa.');
            }
        } catch (RuntimeException $e) { keep_old(); flash('erro', $e->getMessage()); }
        redirect($volta);
    }

    /* ---------- Unidades ---------- */

    public function units(): void
    {
        $c = Auth::requireClinic();
        $m = $c['matriz_id'] ? DB::one('SELECT * FROM clinics WHERE id = ?', [$c['matriz_id']]) : $c;
        view('clinic/units', ['c' => $c, 'm' => $m, 'list' => array_filter(Auth::gerenciando() ? DB::all('SELECT * FROM clinics WHERE id = ? OR matriz_id = ?', [$m['id'], $m['id']]) : Auth::unidades(), fn($u) => (int)$u['id'] === (int)$m['id'] || (int)$u['matriz_id'] === (int)$m['id']), 'title' => 'Unidades'], 'panel');
    }

    public function unitSave(): void
    {
        $c = Auth::requireClinic();
        $m = $c['matriz_id'] ? DB::one('SELECT * FROM clinics WHERE id = ?', [$c['matriz_id']]) : $c;
        if (!Auth::gerenciando() && !DB::value("SELECT COUNT(*) FROM clinic_users WHERE clinic_id = ? AND user_id = ? AND papel = 'responsavel' AND ativo = 1", [$m['id'], Auth::id()])) abort(403, 'Só o responsável pela matriz cadastra unidades.');
        $erros = [];
        $d = Clinicas::ler($_POST, $erros, null, $m);
        if ($erros) $this->falha($erros, 'painel/unidades');
        $id = Clinicas::criar($d, (int)$m['user_id'], 'pendente', $m, (bool)input('mesma_conta'));
        Auth::avisarAdmins('Nova filial aguardando aprovação: ' . $d['nome'], 'admin/clinicas/' . $id, 'conta');
        flash('ok', 'Unidade enviada para aprovação. Você já pode trocar para ela e cadastrar procedimentos.');
        redirect('painel/unidades');
    }

    public function switchUnit(): void
    {
        Auth::requireRole('clinica');
        Auth::trocarUnidade((int)input('unidade'));
        redirect('painel');
    }

    /* ---------- Planilhas ---------- */

    private function contexto(): array
    {
        $admin = str_contains((string)$_SERVER['REQUEST_URI'], '/admin/importar');
        if ($admin) { Auth::requireRole('admin'); return [null, 'admin/importar', true]; }
        return [Auth::requireClinic(), 'painel/importar', false];
    }

    public function importIndex(): void
    {
        [$c, $base, $admin] = $this->contexto();
        view('partials/import_page', ['c' => $c, 'base' => $base, 'admin' => $admin, 'clinicas' => $admin ? DB::all("SELECT id, nome, cidade, autoriza_admin FROM clinics ORDER BY nome") : [],
            'list' => DB::all('SELECT b.*, u.nome AS quem, cl.nome AS clinica FROM import_batches b JOIN users u ON u.id = b.user_id LEFT JOIN clinics cl ON cl.id = b.clinic_id' . ($c ? ' WHERE b.clinic_id = ' . (int)$c['id'] : '') . ' ORDER BY b.id DESC LIMIT 30'), 'title' => 'Importar planilha'], 'panel');
    }

    public function importModel(): void
    {
        [, , $admin] = $this->contexto();
        Importacao::modelo($admin && ($_GET['tipo'] ?? '') === 'catalogo' ? 'catalogo' : 'ofertas', ($_GET['formato'] ?? '') === 'csv' ? 'csv' : 'xlsx');
    }

    public function importUpload(): void
    {
        [$c, $base, $admin] = $this->contexto();
        Security::throttle('importar', 30, 3600);
        try {
            $tipo = 'ofertas';
            if ($admin) {
                if (input('clinic_id') === 'catalogo') { $tipo = 'catalogo'; if (!Auth::adminPode('conteudo')) throw new RuntimeException('Importar o catálogo exige a área "Conteúdo do site e catálogo".'); }
                else {
                    $c = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)input('clinic_id')]);
                    if (!$c) throw new RuntimeException('Escolha a clínica.');
                    if (!(int)$c['autoriza_admin']) throw new RuntimeException('Esta clínica ainda não autorizou a Facilit Saúde a mexer em preços. Registre a autorização na ficha dela.');
                }
            }
            $f = $_FILES['planilha'] ?? null;
            if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Escolha a planilha.');
            if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Falha no envio da planilha. Tente de novo.');
            redirect($base . '/' . Importacao::previa($tipo, $c, $f['tmp_name'], (string)$f['name']));
        } catch (RuntimeException $e) { flash('erro', $e->getMessage()); redirect($base); }
    }

    private function lote(string $id): array
    {
        [$c, $base, $admin] = $this->contexto();
        $b = DB::one('SELECT * FROM import_batches WHERE id = ?', [(int)$id]);
        if (!$b || ($c && (int)$b['clinic_id'] !== (int)$c['id'])) abort(404);
        return [$b, $b['clinic_id'] ? DB::one('SELECT * FROM clinics WHERE id = ?', [$b['clinic_id']]) : null, $base, $admin];
    }

    public function importShow(string $id): void
    {
        [$b, $c, $base] = $this->lote($id);
        $l = json_decode($b['linhas'], true) ?: [];
        if (($_GET['exportar'] ?? '') === 'csv') csv_out('importacao-' . $b['id'], ['Linha', 'Procedimento', 'Resultado', 'Preço', 'Observação'], array_map(fn($x) => [$x['linha'], $x['titulo'], ['criar' => 'Novo', 'atualizar' => 'Atualizado', 'rejeitar' => 'Rejeitado'][$x['acao']], $x['preco'] === null ? '' : (float)$x['preco'], $x['obs']], $l));
        view('partials/import_show', ['b' => $b, 'c' => $c, 'base' => $base, 'linhas' => $l, 'title' => 'Importação ' . $b['id']], 'panel');
    }

    public function importConfirm(string $id): void
    {
        [$b, $c, $base, $admin] = $this->lote($id);
        try {
            if (input('acao') === 'descartar') { DB::run("UPDATE import_batches SET status = 'descartada' WHERE id = ? AND status = 'previa'", [$b['id']]); flash('ok', 'Prévia descartada. Nada mudou.'); redirect($base); }
            if ($admin && $c && !(int)$c['autoriza_admin']) throw new RuntimeException('A autorização da clínica foi retirada.');
            $n = Importacao::confirmar($b, $c);
            if ($admin && $c) notify(null, (int)$c['id'], 'A equipe Facilit Saúde importou uma planilha: ' . $n['criados'] . ' oferta(s) nova(s) e ' . $n['atualizados'] . ' atualizada(s).', 'painel/importar/' . $b['id'], 'conta');
            flash('ok', "Importação concluída: {$n['criados']} novo(s), {$n['atualizados']} atualizado(s), {$n['rejeitados']} rejeitado(s).");
        } catch (RuntimeException $e) { flash('erro', $e->getMessage()); }
        redirect($base . '/' . $b['id']);
    }
}
