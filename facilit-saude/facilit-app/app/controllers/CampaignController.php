<?php
declare(strict_types=1);

/** Campanhas promocionais: vitrine pública, cadastro pela clínica e gestão pelo administrador. */
final class CampaignController
{
    /* ---------- Público ---------- */

    private static function filtros(): array
    {
        $t = fn($k) => is_string($_GET[$k] ?? null) ? mb_substr(trim($_GET[$k]), 0, 100) : '';
        return array_filter(['categoria' => $t('categoria')]);
    }

    /** Próximo lote do carrossel ou da lista. O HTML sai pronto do servidor: sem conta, nenhum preço é enviado. */
    public function more(): void
    {
        $pular = max(0, min(100000, (int)($_GET['pular'] ?? 0)));
        $qtd = max(1, min(24, (int)setting('carrossel_lote', 8)));
        $v = Campanhas::vitrine(Campanhas::local(), $pular, $qtd, self::filtros());
        ob_start();
        foreach ($v['itens'] as $k) partial('campaign_card', ['k' => $k]);
        json_out(['html' => ob_get_clean(), 'proximo' => $pular + count($v['itens']), 'fim' => !$v['itens'] || $pular + count($v['itens']) >= $v['total']]);
    }

    public function index(): void
    {
        $local = Campanhas::local();
        $f = self::filtros();
        view('public/campaigns', ['v' => Campanhas::vitrine($local, 0, 24, $f), 'local' => $local, 'f' => $f, 'bairros' => Catalog::bairros(), 'cats' => Catalog::categories(), 'title' => 'Campanhas']);
    }

    public function show(string $id): void
    {
        $k = Campanhas::publica((int)$id);
        if (!$k) abort(404, 'Esta campanha terminou ou não está disponível.');
        Campanhas::contar([(int)$id], 'cliques');
        view('public/campaign', ['k' => $k, 'itens' => Campanhas::itens((int)$id, true), 'title' => $k['titulo'],
            'metaDesc' => 'Campanha de ' . $k['clinica'] . ', em ' . $k['bairro'] . '. Entre na sua conta para ver os preços.']);
    }

    public function seen(): void
    {
        $ids = is_string($_POST['ids'] ?? null) ? explode(',', $_POST['ids']) : [];
        Campanhas::contar($ids, 'views');
        json_out(['ok' => true]);
    }

    /* ---------- Clínica ---------- */

    private function own(string $id, array $c): array
    {
        $k = Campanhas::find((int)$id);
        if (!$k || (int)$k['clinic_id'] !== (int)$c['id']) abort(404, 'Campanha não encontrada.');
        return $k;
    }

    public function clinicIndex(): void
    {
        $c = Auth::requireClinic();
        view('clinic/campaigns', ['c' => $c, 'list' => Campanhas::numeros('2000-01-01', '2100-01-01', (int)$c['id']), 'limite' => Campanhas::limite($c), 'hoje' => Campanhas::hoje((int)$c['id']), 'title' => 'Campanhas'], 'panel');
    }

    public function clinicForm(?string $id = null): void
    {
        $c = Auth::requireClinic();
        $this->form($c, $id ? $this->own($id, $c) : null, 'painel/campanhas');
    }

    private function form(array $c, ?array $k, string $base): void
    {
        view('partials/campaign_form', ['c' => $c, 'k' => $k, 'base' => $base, 'ofertas' => DB::all('SELECT * FROM offers WHERE clinic_id = ? AND ativo = 1 ORDER BY titulo', [$c['id']]),
            'itens' => $k ? array_column(Campanhas::itens((int)$k['id']), null, 'offer_id') : [], 'title' => $k ? 'Editar campanha' : 'Nova campanha'], 'panel');
    }

    private function save(array $c, ?array $k, string $volta, bool $admin): never
    {
        $d = ['titulo' => input('titulo'), 'descricao' => input('descricao'), 'condicoes' => input('condicoes'), 'inicio' => (string)input('inicio'), 'fim' => (string)input('fim'), 'itens' => (array)($_POST['itens'] ?? [])];
        try {
            $img = save_image_upload('imagem', 'campanhas/' . $c['id'], 1200);
            $id = Campanhas::salvar($c, $k, $d, $img, $admin);
        } catch (RuntimeException $e) {
            keep_old();
            flash('erro', $e->getMessage());
            redirect($volta . '/' . ($k ? $k['id'] : 'nova' . ($admin ? '?clinica=' . $c['id'] : '')));
        }
        Security::audit($k ? 'campanha.corrigir' : 'campanha.criar', 'campaign', $id, ['clinica' => $c['id']]);
        $st = Campanhas::find($id)['status'];
        flash('ok', ($k ? 'Campanha corrigida.' : 'Campanha criada.') . ($st === 'pendente' ? ' Ela entra no ar depois da aprovação da Facilit Saúde.' : ' Ela aparece no carrossel dentro do período escolhido.'));
        redirect($volta . '/' . $id);
    }

    public function clinicSave(): void
    {
        $c = Auth::requireClinic(true);
        $this->save($c, input('id') ? $this->own((string)input('id'), $c) : null, 'painel/campanhas', false);
    }

    public function clinicAction(string $id): void
    {
        $c = Auth::requireClinic();
        $k = $this->own($id, $c);
        try {
            Campanhas::mudar($k, 'removida');
            flash('ok', 'Campanha removida. Quem já comprou continua com o voucher e as mesmas condições. Ela conta no limite do dia em que foi criada.');
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('painel/campanhas');
    }

    /** A clínica autoriza (ou não) o administrador a criar e corrigir campanhas no nome dela. */
    public function clinicAllow(): void
    {
        $c = Auth::requireClinic();
        DB::update('clinics', ['campanha_admin' => input('campanha_admin') ? 1 : 0], 'id = :id', ['id' => $c['id']]);
        Security::audit('campanha.autorizacao', 'clinic', (int)$c['id'], ['autoriza' => (bool)input('campanha_admin')]);
        flash('ok', input('campanha_admin') ? 'Autorizado: a Facilit Saúde pode criar campanhas em seu nome.' : 'Autorização retirada.');
        redirect('painel/campanhas');
    }

    /* ---------- Administrador ---------- */

    public function adminIndex(): void
    {
        Auth::requireRole('admin');
        $st = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['pendente', 'aprovada', 'reprovada', 'suspensa', 'removida'], true) ? $_GET['status'] : '';
        view('admin/campaigns', ['st' => $st, 'list' => DB::all('SELECT k.*, c.nome AS clinica FROM campaigns k JOIN clinics c ON c.id = k.clinic_id' . ($st ? ' WHERE k.status = ?' : '') . " ORDER BY k.status = 'pendente' DESC, k.ordem, k.id DESC LIMIT 300", $st ? [$st] : []),
            'clinicas' => DB::all("SELECT id, nome, campanha_limite, campanha_admin FROM clinics WHERE status = 'ativa' ORDER BY nome"), 'title' => 'Campanhas'], 'panel');
    }

    public function adminForm(string $id): void
    {
        Auth::requireRole('admin');
        if ($id === 'nova') {
            $c = DB::one("SELECT * FROM clinics WHERE id = ? AND status = 'ativa'", [(int)($_GET['clinica'] ?? 0)]);
            if (!$c) { flash('erro', 'Escolha a clínica.'); redirect('admin/campanhas'); }
            if (!(int)$c['campanha_admin']) { flash('erro', $c['nome'] . ' ainda não autorizou. Peça para ligar a opção em Campanhas, no painel da clínica.'); redirect('admin/campanhas'); }
            $this->form($c, null, 'admin/campanhas');
            return;
        }
        $k = Campanhas::find((int)$id);
        if (!$k) abort(404);
        view('admin/campaign', ['k' => $k, 'itens' => Campanhas::itens((int)$k['id']), 'c' => DB::one('SELECT * FROM clinics WHERE id = ?', [$k['clinic_id']]),
            'hist' => DB::all('SELECT h.*, u.nome FROM campaign_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.campaign_id = ? ORDER BY h.id DESC', [$k['id']]), 'title' => $k['titulo']], 'panel');
    }

    public function adminEdit(string $id): void
    {
        Auth::requireRole('admin');
        $k = Campanhas::find((int)$id);
        if (!$k) abort(404);
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$k['clinic_id']]);
        if (!(int)$c['campanha_admin']) { flash('erro', $c['nome'] . ' não autorizou a Facilit Saúde a mexer nas campanhas. Você pode aprovar, reprovar ou suspender.'); redirect('admin/campanhas/' . $k['id']); }
        $this->form($c, $k, 'admin/campanhas');
    }

    public function adminSave(): void
    {
        Auth::requireRole('admin');
        $k = input('id') ? Campanhas::find((int)input('id')) : null;
        if (input('id') && !$k) abort(404);
        $c = DB::one("SELECT * FROM clinics WHERE id = ? AND status = 'ativa'", [$k['clinic_id'] ?? (int)input('clinic_id')]);
        if (!$c || !(int)$c['campanha_admin']) abort(403, 'A clínica não autorizou a criação de campanhas em nome dela.');
        $this->save($c, $k, 'admin/campanhas', true);
    }

    public function adminAction(string $id): void
    {
        Auth::requireRole('admin');
        $k = Campanhas::find((int)$id);
        if (!$k) abort(404);
        $acao = (string)input('acao');
        try {
            if (in_array($acao, ['aprovada', 'reprovada', 'suspensa'], true)) {
                $motivo = trim((string)input('motivo'));
                Campanhas::mudar($k, $acao, $motivo);
                notify(null, (int)$k['clinic_id'], mb_substr('Campanha "' . $k['titulo'] . '" ' . $acao . ($motivo ? ': ' . $motivo : '.'), 0, 250), 'painel/campanhas/' . $k['id'], 'campanha');
                flash('ok', 'Campanha ' . $acao . '.');
            } elseif ($acao === 'vitrine') {
                $ate = (string)input('patrocinada_ate');
                if ($ate !== '' && !strtotime($ate)) throw new RuntimeException('Data do patrocínio inválida.');
                if ($ate !== '' && setting('campanha_patrocinio', '1') !== '1') throw new RuntimeException('Os destaques patrocinados estão desligados nas regras.');
                DB::update('campaigns', ['ordem' => max(-9999, min(9999, (int)input('ordem'))), 'destaque' => input('destaque') ? 1 : 0, 'patrocinada_ate' => $ate ? date('Y-m-d', strtotime($ate)) : null], 'id = :id', ['id' => $k['id']]);
                Campanhas::historico((int)$k['id'], 'posição na vitrine');
                flash('ok', 'Posição salva.');
            }
            Security::audit('campanha.' . $acao, 'campaign', (int)$k['id']);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('admin/campanhas/' . $k['id']);
    }

    public function adminRules(): void
    {
        Auth::requireRole('admin');
        if ($cid = (int)input('clinic_id')) {
            $v = trim((string)input('campanha_limite'));
            DB::update('clinics', ['campanha_limite' => $v === '' ? null : max(0, min(50, (int)$v))], 'id = :id', ['id' => $cid]);
            Security::audit('campanha.limite', 'clinic', $cid, ['limite' => $v]);
            flash('ok', 'Limite da clínica salvo.');
        } else {
            set_setting('campanha_limite_dia', (string)max(0, min(50, (int)input('campanha_limite_dia', 1))));
            set_setting('campanha_aprovacao', input('campanha_aprovacao') === '0' ? '0' : '1');
            set_setting('campanha_patrocinio', input('campanha_patrocinio') ? '1' : '0');
            set_setting('carrossel_max', (string)max(0, (int)input('carrossel_max')));
            set_setting('carrossel_lote', (string)max(3, min(24, (int)input('carrossel_lote', 8))));
            set_setting('carrossel_segundos', (string)max(0, min(60, (int)input('carrossel_segundos', 5))));
            Security::audit('campanha.regras', 'setting');
            flash('ok', 'Regras salvas.');
        }
        redirect('admin/campanhas');
    }
}
