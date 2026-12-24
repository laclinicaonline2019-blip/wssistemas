<?php
declare(strict_types=1);

/** Administração: clientes do WhatsApp e controle de quem foi para cada clínica. */
final class LeadController
{
    public function __construct()
    {
        Auth::requireRole('admin');
    }

    private function str(string $k): string
    {
        return is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    }

    public function contacts(): void
    {
        $q = $this->str('q');
        $origem = $this->str('origem');
        $w = '1=1'; $p = [];
        if ($q !== '') { $w .= ' AND (ct.nome LIKE ? OR ct.telefone LIKE ? OR ct.codigo = ?)'; array_push($p, "%$q%", "%$q%", strtoupper($q)); }
        if ($origem !== '') { $w .= ' AND ct.origem = ?'; $p[] = $origem; }
        $list = DB::all("SELECT ct.*, (SELECT COUNT(*) FROM wa_messages m WHERE m.contact_id = ct.id AND m.direcao = 'in' AND m.lida_em IS NULL) AS nao_lidas,
                (SELECT COUNT(*) FROM referrals r WHERE r.contact_id = ct.id) AS pedidos,
                (SELECT COUNT(*) FROM referrals r WHERE r.contact_id = ct.id AND r.status = 'atendido') AS atendidos
            FROM contacts ct WHERE $w ORDER BY nao_lidas > 0 DESC, ct.id DESC LIMIT 300", $p);
        if ($this->str('exportar') === 'csv') {
            Security::audit('contatos.exportar', null, null, ['linhas' => count($list)]);
            csv_out('clientes-' . date('Y-m-d'), ['Código', 'Nome', 'Telefone', 'Bairro', 'Origem', 'Pedidos', 'Atendimentos', 'Desde'],
                array_map(fn($c) => [$c['codigo'], $c['nome'], $c['telefone'], (string)$c['bairro'], Contacts::originLabel($c['origem']), (int)$c['pedidos'], (int)$c['atendidos'], date_br($c['created_at'], false)], $list));
        }
        $mes = date('Y-m-01 00:00:00');
        view('admin/contacts', ['list' => $list, 'q' => $q, 'origem' => $origem, 'cats' => $this->cats(), 'kpi' => [
            'novos' => (int)DB::value('SELECT COUNT(*) FROM contacts WHERE created_at >= ?', [$mes]),
            'pedidos' => (int)DB::value('SELECT COUNT(DISTINCT grupo) FROM referrals WHERE created_at >= ?', [$mes]),
            'atendidos' => (int)DB::value("SELECT COUNT(*) FROM referrals WHERE status = 'atendido' AND done_at >= ?", [$mes]),
        ], 'soltas' => DB::all("SELECT m.*, c.nome FROM wa_messages m JOIN clinics c ON c.id = m.clinic_id WHERE m.direcao = 'in' AND m.referral_id IS NULL ORDER BY m.id DESC LIMIT 10"),
            'title' => 'Clientes WhatsApp'], 'panel');
    }

    private function cats(): array
    {
        return DB::all('SELECT id, nome FROM categories WHERE ativo = 1 ORDER BY ordem, nome');
    }

    public function contactCreate(): void
    {
        keep_old();
        try {
            if (mb_strlen((string)input('nome')) < 2) throw new RuntimeException('Informe o nome do cliente.');
            $c = Contacts::upsert((string)input('nome'), (string)input('telefone'), 'whatsapp', ['bairro' => mb_substr((string)input('bairro'), 0, 100),
                'indicacao' => (string)input('indicacao'), 'consentimento_em' => input('aceite') ? now() : null]);
            $r = trim((string)input('servico')) !== '' ? Referrals::create((int)$c['id'], (string)input('servico'), (int)input('category_id') ?: null, (string)input('detalhes')) : null;
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
            redirect('admin/whatsapp');
        }
        unset($_SESSION['_old']);
        flash('ok', empty($c['novo']) ? 'Este telefone já era cliente: ' . $c['nome'] . '.' : 'Cliente cadastrado.');
        redirect($r ? 'admin/encaminhamentos/' . $r['id'] : 'admin/whatsapp/' . $c['id']);
    }

    private function getContact(string $id): array
    {
        $c = DB::one('SELECT ct.*, p.nome AS padrinho FROM contacts ct LEFT JOIN contacts p ON p.id = ct.indicado_por WHERE ct.id = ?', [(int)$id]);
        if (!$c) abort(404);
        return $c;
    }

    public function contact(string $id): void
    {
        $c = $this->getContact($id);
        DB::run('UPDATE wa_messages SET lida_em = ? WHERE contact_id = ? AND lida_em IS NULL', [now(), $c['id']]);
        view('admin/contact', ['c' => $c, 'msgs' => array_reverse(DB::all('SELECT * FROM wa_messages WHERE contact_id = ? ORDER BY id DESC LIMIT 200', [$c['id']])),
            'refs' => DB::all(Referrals::SELECT . ' WHERE r.contact_id = ? ORDER BY r.id DESC', [$c['id']]), 'cats' => $this->cats(),
            'cupons' => DB::all('SELECT mes, COUNT(*) AS n FROM raffle_coupons WHERE contact_id = ? AND cancelado_em IS NULL GROUP BY mes ORDER BY mes DESC', [$c['id']]),
            'indicados' => DB::all('SELECT id, nome, created_at FROM contacts WHERE indicado_por = ? ORDER BY id DESC', [$c['id']]), 'title' => $c['nome']], 'panel');
    }

    public function contactSave(string $id): void
    {
        $c = $this->getContact($id);
        $volta = 'admin/whatsapp/' . $c['id'];
        try {
            switch ((string)input('acao')) {
                case 'mensagem':
                    $t = (string)input('texto');
                    if ($t === '') break;
                    if (WhatsApp::send($c['telefone'], $t, ['contact_id' => $c['id']])) flash('ok', 'Mensagem enviada.');
                    else flash('erro', 'O WhatsApp não aceitou o envio. Se faz mais de 24 horas da última mensagem do cliente, abra a conversa pelo botão.');
                    break;
                case 'pedido':
                    $r = Referrals::create((int)$c['id'], (string)input('servico'), (int)input('category_id') ?: null, (string)input('detalhes'));
                    $volta = 'admin/encaminhamentos/' . $r['id'];
                    break;
                case 'pagou':
                    $r = DB::one(Referrals::SELECT . ' WHERE r.id = ? AND r.contact_id = ?', [(int)input('referral_id'), $c['id']]);
                    if (!$r) throw new RuntimeException('Escolha o atendimento.');
                    $st = Premiacao::claim($r, parse_money(input('valor')), 'admin');
                    flash($st === 'divergente' ? 'warn' : 'ok', ['confirmado' => 'Valor confere com a clínica.', 'divergente' => 'O valor é diferente do registrado pela clínica. Confira em Clientes nas clínicas.'][$st] ?? 'Anotado. Falta a clínica registrar o atendimento.');
                    break;
                case 'dados':
                    if (mb_strlen((string)input('nome')) < 2) throw new RuntimeException('Informe o nome do cliente.');
                    DB::update('contacts', ['nome' => mb_substr((string)input('nome'), 0, 150), 'bairro' => mb_substr((string)input('bairro'), 0, 100) ?: null,
                        'observacao' => mb_substr((string)input('observacao'), 0, 1000) ?: null], 'id = :id', ['id' => $c['id']]);
                    flash('ok', 'Dados salvos.');
            }
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect($volta);
    }

    /* ---------- Controle de encaminhamentos ---------- */

    public function referrals(): void
    {
        $per = Periodo::daTela();
        $st = $this->str('status');
        $cid = (int)$this->str('clinica');
        $w = 'r.created_at BETWEEN ? AND ?'; $p = $per['faixa'];
        if ($st !== '') { $w .= ' AND r.status = ?'; $p[] = $st; }
        if ($cid) { $w .= ' AND r.clinic_id = ?'; $p[] = $cid; }
        $list = DB::all(Referrals::SELECT . " WHERE $w ORDER BY r.status = 'novo' DESC, r.id DESC LIMIT 1000", $p);
        if ($this->str('exportar') === 'csv') {
            Security::audit('encaminhamentos.exportar', null, null, ['linhas' => count($list)]);
            csv_out('clientes-nas-clinicas-' . $per['de'] . '-a-' . $per['ate'], ['Código', 'Data', 'Cliente', 'Telefone', 'Procedimento', 'Clínica', 'Situação', 'Pagamento', 'Orçado', 'Pago', 'Comissão'],
                array_map(fn($r) => [$r['codigo'], date_br($r['created_at']), $r['cliente'], $r['cliente_telefone'], $r['servico'], (string)$r['clinica'], Referrals::statusLabel($r['status']),
                    Referrals::formaLabel($r['forma']), (float)$r['valor'], (float)$r['valor_pago'], (float)$r['commission_value']], $list));
        }
        $porClinica = DB::all("SELECT c.id, c.nome, COUNT(*) AS enviados, SUM(CASE WHEN r.answered_at IS NOT NULL THEN 1 ELSE 0 END) AS respondidos,
                SUM(CASE WHEN r.status = 'atendido' THEN 1 ELSE 0 END) AS atendidos, SUM(CASE WHEN r.status = 'atendido' THEN r.valor_pago ELSE 0 END) AS valor
            FROM referrals r JOIN clinics c ON c.id = r.clinic_id WHERE r.created_at BETWEEN ? AND ? GROUP BY c.id, c.nome ORDER BY enviados DESC, c.nome", $per['faixa']);
        $parados = DB::all(Referrals::SELECT . " WHERE (r.status = 'enviado' AND r.sent_at < ?) OR (r.status = 'aceito' AND r.forma = 'clinica' AND r.accepted_at < ?) ORDER BY r.id LIMIT 50",
            [date('Y-m-d H:i:s', strtotime('-1 day')), date('Y-m-d H:i:s', strtotime('-7 days'))]);
        view('admin/referrals', ['p' => $per, 'st' => $st, 'cid' => $cid, 'list' => $list, 'porClinica' => $porClinica, 'parados' => $parados,
            'conferir' => DB::all("SELECT pc.*, r.codigo, r.valor_pago, r.closing_id, ct.nome AS cliente, c.nome AS clinica FROM payment_claims pc JOIN referrals r ON r.id = pc.referral_id
                JOIN contacts ct ON ct.id = pc.contact_id JOIN clinics c ON c.id = r.clinic_id WHERE pc.status <> 'confirmado' AND r.status <> 'cancelado' ORDER BY pc.status, pc.id"),
            'clinicas' => DB::all('SELECT id, nome FROM clinics ORDER BY nome'), 'title' => 'Clientes nas clínicas'], 'panel');
    }

    private function getReferral(string $id): array
    {
        $r = Referrals::find((int)$id);
        if (!$r) abort(404);
        return $r;
    }

    public function referral(string $id): void
    {
        $r = $this->getReferral($id);
        // Primeiro as clínicas que oferecem o serviço e as do bairro do cliente
        $clinicas = DB::all("SELECT c.id, c.nome, c.bairro, c.inadimplente,
                (SELECT COUNT(*) FROM clinic_services s WHERE s.clinic_id = c.id AND s.category_id = ?) AS oferece
            FROM clinics c WHERE c.status = 'ativa' AND c.id NOT IN (SELECT clinic_id FROM referrals WHERE grupo = ? AND clinic_id IS NOT NULL)
            ORDER BY oferece DESC, c.bairro = ? DESC, c.nome", [(int)$r['category_id'], $r['grupo'], (string)$r['cliente_bairro']]);
        view('admin/referral', ['r' => $r, 'clinicas' => $clinicas, 'grupo' => DB::all(Referrals::SELECT . ' WHERE r.grupo = ? AND r.clinic_id IS NOT NULL ORDER BY r.id', [$r['grupo']]),
            'pedido' => $r['order_id'] ? DB::one('SELECT id, codigo, status FROM orders WHERE id = ?', [$r['order_id']]) : null, 'title' => 'Pedido ' . $r['codigo']], 'panel');
    }

    public function referralSave(string $id): void
    {
        $r = $this->getReferral($id);
        $acao = (string)input('acao');
        try {
            if ($acao === 'encaminhar') {
                $x = Referrals::send($r, (array)($_POST['clinicas'] ?? []));
                foreach ($x['avisos'] as $a) flash('warn', $a);
                if ($x['enviadas']) flash('ok', $x['enviadas'] === 1 ? 'Enviado para 1 clínica.' : 'Enviado para ' . $x['enviadas'] . ' clínicas.');
                elseif (!$x['avisos']) flash('erro', 'Escolha ao menos uma clínica.');
            } elseif ($acao === 'atendido') {
                Referrals::attend($r, parse_money(input('valor_pago')));
                flash('ok', 'Atendimento registrado.');
            } elseif ($acao === 'corrigir') {
                Referrals::fixValue($r, parse_money(input('valor_pago')));
                flash('ok', 'Valor corrigido.');
            } elseif ($acao === 'cancelar') {
                Referrals::cancel($r, (string)input('motivo'));
                flash('ok', 'Encaminhamento cancelado.');
            }
            Security::audit('encaminhamento.' . mb_substr($acao, 0, 20), 'referral', (int)$r['id']);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('admin/encaminhamentos/' . $r['id']);
    }

    /* ---------- Conexão com o WhatsApp ---------- */

    public function config(): void
    {
        view('admin/whatsapp_config', ['title' => 'Conectar WhatsApp'], 'panel');
    }

    public function configSave(): void
    {
        foreach (['wa_phone_id' => '/^\d*$/', 'wa_modelo_orcamento' => '/^[a-z0-9_]*$/', 'wa_modelo_resposta' => '/^[a-z0-9_]*$/', 'wa_modelo_voucher' => '/^[a-z0-9_]*$/', 'wa_modelo_avaliacao' => '/^[a-z0-9_]*$/', 'wa_versao' => '/^v\d{2}\.\d$/'] as $k => $re) {
            $v = (string)input($k);
            if (!preg_match($re, $v)) { flash('erro', 'Confira o formato dos campos: ' . $k . '.'); redirect('admin/whatsapp/configurar'); }
            set_setting($k, $v);
        }
        set_setting('wa_boas_vindas', mb_substr((string)input('wa_boas_vindas'), 0, 600));
        foreach (['wa_token', 'wa_app_secret'] as $k) if ((string)input($k) !== '') set_setting($k, encrypt_secret((string)input($k)));
        if (!setting('wa_verify_token')) set_setting('wa_verify_token', bin2hex(random_bytes(16)));
        Security::audit('config.whatsapp', 'setting');
        flash('ok', 'Configuração salva.');
        redirect('admin/whatsapp/configurar');
    }
}
