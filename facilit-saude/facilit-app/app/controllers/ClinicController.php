<?php
declare(strict_types=1);

/** Painel da clínica associada (Central do Vendedor + Gestor de Pedidos). */
final class ClinicController
{
    private function clinicOrder(string $id): array
    {
        $c = Auth::requireClinic();
        $o = DB::one('SELECT * FROM orders WHERE id = ? AND clinic_id = ?', [(int)$id, $c['id']]);
        if (!$o) abort(404, 'Pedido não encontrado.');
        return $o;
    }

    /** Textos públicos da clínica não podem levar telefone, e-mail, link ou rede social. */
    private function semContato(array $campos, string $volta): void
    {
        try {
            Contatos::exigir($campos);
        } catch (RuntimeException $e) {
            keep_old();
            flash('erro', $e->getMessage());
            redirect($volta);
        }
    }

    /* ---------------- Início ---------------- */

    public function dashboard(): void
    {
        $c = Auth::requireClinic();
        $mes = date('Y-m-01 00:00:00');
        $vendasMes = DB::one("SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS bruto, COALESCE(SUM(clinic_value),0) AS liquido
                              FROM orders WHERE clinic_id = ? AND paid_at >= ? AND status NOT IN ('cancelado','estornado')", [$c['id'], $mes]);
        $pendentes = (int)DB::value("SELECT COUNT(*) FROM orders WHERE clinic_id = ? AND status = 'pago'", [$c['id']]);
        $hoje = DB::all("SELECT o.*, u.nome AS paciente FROM orders o JOIN users u ON u.id = o.user_id
                         WHERE o.clinic_id = ? AND o.status = 'agendado' AND " . DB::dateOf('o.agendado_para') . " = ? ORDER BY o.agendado_para", [$c['id'], date('Y-m-d')]);
        $ofertas = (int)DB::value('SELECT COUNT(*) FROM offers WHERE clinic_id = ? AND ativo = 1', [$c['id']]);
        $fotos = (int)DB::value('SELECT COUNT(*) FROM clinic_photos WHERE clinic_id = ?', [$c['id']]);
        $semVaga = DB::all('SELECT id, titulo FROM offers WHERE clinic_id = ? AND ativo = 1 AND estoque IS NOT NULL AND estoque <= 3', [$c['id']]);
        $gw = PaymentGateway::resolveForClinic($c);
        $checklist = [
            ['Cadastro aprovado pela Facilit Saúde', $c['status'] === 'ativa', null],
            ['Recebimento configurado (split)', $gw !== null && $gw !== 'demo', 'painel/recebimento'],
            ['Pelo menos um procedimento publicado', $ofertas > 0, 'painel/ofertas/nova'],
            ['Logo e horário de atendimento', $c['logo'] && $c['horario'], 'painel/perfil'],
            ['Fotos do ambiente e da fachada', $fotos >= 3, 'painel/fotos'],
        ];
        $notifs = DB::all('SELECT * FROM notifications WHERE clinic_id = ? ORDER BY id DESC LIMIT 8', [$c['id']]);
        view('clinic/dashboard', compact('c', 'vendasMes', 'pendentes', 'hoje', 'ofertas', 'semVaga', 'checklist', 'notifs', 'gw') + ['title' => 'Início'], 'panel');
    }

    /* ---------------- Gestor de pedidos ---------------- */

    public function orders(): void
    {
        $c = Auth::requireClinic();
        $sel = 'SELECT o.*, u.nome AS paciente, (SELECT ' . DB::groupConcat('titulo') . ' FROM order_items WHERE order_id = o.id) AS itens,
                       (SELECT COUNT(*) FROM messages m WHERE m.order_id = o.id AND m.autor = \'paciente\' AND m.lida_em IS NULL) AS nao_lidas
                FROM orders o JOIN users u ON u.id = o.user_id WHERE o.clinic_id = ? ';
        $novos = DB::all($sel . "AND o.status = 'pago' ORDER BY o.paid_at", [$c['id']]);
        $aceitos = DB::all($sel . "AND o.status = 'confirmado' ORDER BY o.confirmed_at", [$c['id']]);
        $agendados = DB::all($sel . "AND o.status = 'agendado' ORDER BY o.agendado_para", [$c['id']]);
        $filtro = $_GET['status'] ?? '';
        $hist = DB::all($sel . "AND o.status IN ('realizado','cancelado','estornado'" . ($filtro === 'todos' ? ",'aguardando_pagamento','expirado'" : '') . ") ORDER BY o.id DESC LIMIT 50", [$c['id']]);
        $ultimo = (int)DB::value("SELECT COALESCE(MAX(id),0) FROM orders WHERE clinic_id = ? AND status <> 'aguardando_pagamento'", [$c['id']]);
        view('clinic/orders', compact('c', 'novos', 'aceitos', 'agendados', 'hist', 'ultimo', 'filtro') + ['title' => 'Pedidos'], 'panel');
    }

    /** Usado pelo painel a cada 15 s para tocar o alerta de novo pedido. */
    public function ordersFeed(): void
    {
        $c = Auth::requireClinic();
        $desde = (int)($_GET['desde'] ?? 0);
        $n = DB::all("SELECT codigo, total FROM orders WHERE clinic_id = ? AND id > ? AND status = 'pago'", [$c['id'], $desde]);
        json_out(['novos' => count($n), 'texto' => $n ? 'Pedido ' . $n[0]['codigo'] . ' — ' . money($n[0]['total']) : '']);
    }

    public function order(string $id): void
    {
        $o = $this->clinicOrder($id);
        $c = Auth::clinic();
        $pac = DB::one('SELECT nome, bairro' . ($o['paid_at'] ? ', telefone, cpf' : '') . ' FROM users WHERE id = ?', [$o['user_id']]);
        DB::run('UPDATE notifications SET lida_em = ? WHERE clinic_id = ? AND link = ? AND lida_em IS NULL', [now(), $c['id'], 'painel/pedido/' . $o['id']]);
        view('clinic/order', ['o' => $o, 'c' => $c, 'pac' => $pac, 'items' => Orders::items((int)$o['id']),
            'vouchers' => Vouchers::doPedido((int)$o['id']), 'msgs' => Orders::messages((int)$o['id'], 'clinica'), 'title' => 'Pedido ' . $o['codigo']], 'panel');
    }

    private function act(string $id, callable $fn, string $ok): never
    {
        $o = $this->clinicOrder($id);
        try {
            $fn($o);
            flash('ok', $ok);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('painel/pedido/' . $o['id']);
    }

    public function orderAccept(string $id): void
    {
        $this->act($id, function ($o) {
            Orders::confirm($o);
            if ($msg = trim((string)input('mensagem'))) Orders::addMessage((int)$o['id'], 'clinica', Auth::id(), $msg);
        }, 'Pedido aceito. Combine o horário com o paciente.');
    }

    public function orderSchedule(string $id): void
    {
        $this->act($id, function ($o) {
            $quando = (string)input('agendado_para');
            Orders::schedule($o, $quando);
            Orders::addMessage((int)$o['id'], 'clinica', Auth::id(),
                'Seu atendimento foi agendado para ' . date('d/m/Y \à\s H:i', strtotime($quando)) . '.' . (trim((string)input('obs')) ? ' ' . trim((string)input('obs')) : ''));
        }, 'Agendamento salvo e enviado ao paciente.');
    }

    public function orderComplete(string $id): void
    {
        Security::throttle('voucher_validar', 20, 600, 900);
        $o = $this->clinicOrder($id);
        try {
            flash('ok', Orders::complete($o, (string)input('voucher')));
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('painel/pedido/' . $o['id']);
    }

    public function orderCancel(string $id): void
    {
        $this->act($id, function ($o) {
            $motivo = trim((string)input('motivo'));
            if ($motivo === '') throw new RuntimeException('Informe o motivo para o paciente.');
            Orders::cancel($o, $motivo, 'clínica');
        }, 'Pedido cancelado. O paciente foi avisado e o valor pago será devolvido.');
    }

    public function orderMessage(string $id): void
    {
        $o = $this->clinicOrder($id);
        Orders::addMessage((int)$o['id'], 'clinica', Auth::id(), (string)input('texto'));
        redirect('painel/pedido/' . $o['id'] . '#chat');
    }

    /* ---------------- Procedimentos (ofertas) ---------------- */

    public function offers(): void
    {
        $c = Auth::requireClinic();
        $list = DB::all('SELECT o.*, ca.nome AS categoria, d.nome AS medico FROM offers o JOIN categories ca ON ca.id = o.category_id
                         LEFT JOIN doctors d ON d.id = o.doctor_id WHERE o.clinic_id = ? ORDER BY o.ativo DESC, ca.ordem, o.titulo', [$c['id']]);
        view('clinic/offers', ['c' => $c, 'list' => $list, 'title' => 'Procedimentos'], 'panel');
    }

    public function offerForm(?string $id = null): void
    {
        $c = Auth::requireClinic();
        $o = $id ? DB::one('SELECT * FROM offers WHERE id = ? AND clinic_id = ?', [(int)$id, $c['id']]) : null;
        if ($id && !$o) abort(404);
        view('clinic/offer_form', [
            'c' => $c, 'o' => $o ?? ['id' => null, 'category_id' => $_GET['categoria'] ?? null, 'specialty_id' => null, 'doctor_id' => null,
                'titulo' => '', 'descricao' => '', 'itens_pacote' => '', 'preparo' => '', 'prazo_resultado' => '',
                'preco_cheio' => '', 'preco' => '', 'estoque' => '', 'validade_dias' => 60, 'sessoes' => 1, 'requer_agendamento' => 1, 'ativo' => 1],
            'cats' => Catalog::categories(), 'esps' => Catalog::specialties(),
            'docs' => DB::all('SELECT * FROM doctors WHERE clinic_id = ? AND ativo = 1 ORDER BY nome', [$c['id']]),
            'title' => $o ? 'Editar procedimento' : 'Novo procedimento',
        ], 'panel');
    }

    public function offerSave(): void
    {
        $c = Auth::requireClinic();
        $id = (int)input('id');
        $old = $id ? DB::one('SELECT * FROM offers WHERE id = ? AND clinic_id = ?', [$id, $c['id']]) : null;
        if ($id && !$old) abort(404);

        $cheio = parse_money(input('preco_cheio'));
        $preco = parse_money(input('preco'));
        if ($cheio <= 0) $cheio = $preco;
        $docId = (int)input('doctor_id') ?: null;
        if ($docId && !DB::value('SELECT COUNT(*) FROM doctors WHERE id = ? AND clinic_id = ?', [$docId, $c['id']])) $docId = null;
        $estoque = trim((string)input('estoque'));
        if ((string)input('category_id') === 'novo') {
            $novoId = Catalog::createServiceFromClinic((string)input('novo_servico'), (int)$c['id']);
            if (!$novoId) { keep_old(); flash('erro', 'Digite o nome do serviço novo (3 a 80 letras).'); redirect($id ? "painel/ofertas/$id/editar" : 'painel/ofertas/nova'); }
            $_POST['category_id'] = $novoId;
            if (!DB::value('SELECT COUNT(*) FROM clinic_services WHERE clinic_id = ? AND category_id = ?', [$c['id'], $novoId])) {
                DB::insert('clinic_services', ['clinic_id' => $c['id'], 'category_id' => $novoId]);
            }
        }
        $d = [
            'category_id' => (int)input('category_id'), 'specialty_id' => (int)input('specialty_id') ?: null, 'doctor_id' => $docId,
            'titulo' => trim((string)input('titulo')), 'descricao' => trim((string)input('descricao')) ?: null,
            'itens_pacote' => trim((string)input('itens_pacote')) ?: null, 'preparo' => trim((string)input('preparo')) ?: null,
            'prazo_resultado' => trim((string)input('prazo_resultado')) ?: null, 'requer_agendamento' => input('requer_agendamento') ? 1 : 0,
            'preco_cheio' => $cheio, 'preco' => $preco, 'estoque' => $estoque === '' ? null : max(0, (int)$estoque),
            'validade_dias' => max(7, min(365, (int)input('validade_dias', 60))), 'sessoes' => max(1, min(200, (int)input('sessoes', 1))), 'ativo' => input('ativo') ? 1 : 0,
        ];
        $erros = [];
        try {
            Contatos::exigir(['Nome' => $d['titulo'], 'Descrição' => $d['descricao'], 'Itens do pacote' => $d['itens_pacote'], 'Preparo' => $d['preparo'], 'Prazo do resultado' => $d['prazo_resultado']]);
        } catch (RuntimeException $e) { $erros[] = $e->getMessage(); }
        if (mb_strlen($d['titulo']) < 4) $erros[] = 'Dê um nome claro ao procedimento.';
        if (!DB::value('SELECT COUNT(*) FROM categories WHERE id = ? AND ativo = 1', [$d['category_id']])) $erros[] = 'Escolha a categoria.';
        if ($preco < 1) $erros[] = 'Informe o preço Facilit (valor que o paciente paga).';
        if ($preco > $cheio) $erros[] = 'O preço Facilit não pode ser maior que o preço de balcão.';
        if ($erros) {
            keep_old();
            foreach ($erros as $e) flash('erro', $e);
            redirect($id ? "painel/ofertas/$id/editar" : 'painel/ofertas/nova');
        }
        $d['slug'] = slugify($d['titulo']);
        $d['updated_at'] = now();
        if ($old) {
            DB::update('offers', $d, 'id = :id', ['id' => $id]);
            flash('ok', 'Procedimento atualizado.');
        } else {
            DB::insert('offers', $d + ['clinic_id' => $c['id'], 'created_at' => now()]);
            flash('ok', 'Procedimento publicado.' . ($c['status'] !== 'ativa' ? ' Ele aparece na vitrine assim que a clínica for aprovada.' : ''));
        }
        redirect(input('mais') ? 'painel/ofertas/nova?categoria=' . $d['category_id'] : 'painel/ofertas');
    }

    public function offerToggle(string $id): void
    {
        $c = Auth::requireClinic();
        DB::run('UPDATE offers SET ativo = 1 - ativo, updated_at = ? WHERE id = ? AND clinic_id = ?', [now(), (int)$id, $c['id']]);
        back();
    }

    public function offerDuplicate(string $id): void
    {
        $c = Auth::requireClinic();
        $o = DB::one('SELECT * FROM offers WHERE id = ? AND clinic_id = ?', [(int)$id, $c['id']]);
        if (!$o) abort(404);
        unset($o['id']);
        $o['titulo'] .= ' (cópia)';
        $o['vendidos'] = 0;
        $o['ativo'] = 0;
        $o['destaque_ate'] = null;
        $o['created_at'] = now();
        $new = DB::insert('offers', $o);
        flash('ok', 'Cópia criada (pausada). Ajuste e publique.');
        redirect("painel/ofertas/$new/editar");
    }

    /* ---------------- Médicos ---------------- */

    public function doctors(): void
    {
        $c = Auth::requireClinic();
        $list = DB::all('SELECT d.*, s.nome AS especialidade, (SELECT COUNT(*) FROM offers o WHERE o.doctor_id = d.id AND o.ativo = 1) AS ofertas
                         FROM doctors d LEFT JOIN specialties s ON s.id = d.specialty_id WHERE d.clinic_id = ? ORDER BY d.ativo DESC, d.nome', [$c['id']]);
        $edit = isset($_GET['editar']) ? DB::one('SELECT * FROM doctors WHERE id = ? AND clinic_id = ?', [(int)$_GET['editar'], $c['id']]) : null;
        view('clinic/doctors', ['c' => $c, 'list' => $list, 'edit' => $edit, 'esps' => Catalog::specialties(), 'title' => 'Médicos'], 'panel');
    }

    public function doctorSave(): void
    {
        $c = Auth::requireClinic();
        $id = (int)input('id');
        $d = ['nome' => trim((string)input('nome')), 'conselho' => trim((string)input('conselho')) ?: null,
            'rqe' => trim((string)input('rqe')) ?: null, 'specialty_id' => (int)input('specialty_id') ?: null, 'bio' => trim((string)input('bio')) ?: null];
        if (mb_strlen($d['nome']) < 4) { flash('erro', 'Informe o nome do médico.'); redirect('painel/medicos'); }
        $this->semContato(['Nome' => $d['nome'], 'Conselho' => $d['conselho'], 'RQE' => $d['rqe'], 'Apresentação' => $d['bio']], 'painel/medicos');
        if ($id) {
            DB::update('doctors', $d, 'id = :id AND clinic_id = :cid', ['id' => $id, 'cid' => $c['id']]);
        } else {
            DB::insert('doctors', $d + ['clinic_id' => $c['id'], 'ativo' => 1, 'created_at' => now()]);
        }
        flash('ok', 'Médico salvo.');
        redirect('painel/medicos');
    }

    public function doctorToggle(string $id): void
    {
        $c = Auth::requireClinic();
        DB::run('UPDATE doctors SET ativo = 1 - ativo WHERE id = ? AND clinic_id = ?', [(int)$id, $c['id']]);
        back();
    }

    /* ---------------- Financeiro ---------------- */

    public function finance(): void
    {
        $c = Auth::requireClinic();
        $de = $_GET['de'] ?? date('Y-m-01');
        $ate = $_GET['ate'] ?? date('Y-m-d');
        $p = [$c['id'], $de . ' 00:00:00', $ate . ' 23:59:59'];
        $tot = DB::one("SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS bruto, COALESCE(SUM(commission_value),0) AS comissao, COALESCE(SUM(clinic_value),0) AS liquido
                        FROM orders WHERE clinic_id = ? AND paid_at BETWEEN ? AND ? AND status NOT IN ('cancelado','estornado')", $p);
        $estornos = DB::one("SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS v FROM orders WHERE clinic_id = ? AND paid_at BETWEEN ? AND ? AND status IN ('cancelado','estornado')", $p);
        $list = DB::all("SELECT o.*, u.nome AS paciente FROM orders o JOIN users u ON u.id = o.user_id
                         WHERE o.clinic_id = ? AND o.paid_at BETWEEN ? AND ? ORDER BY o.paid_at DESC", $p);
        $porMes = DB::all('SELECT ' . DB::monthOf('paid_at') . " AS mes, SUM(clinic_value) AS liquido, COUNT(*) AS n FROM orders
                          WHERE clinic_id = ? AND paid_at IS NOT NULL AND status NOT IN ('cancelado','estornado') GROUP BY mes ORDER BY mes DESC LIMIT 6", [$c['id']]);
        if (($_GET['exportar'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="facilit-financeiro-' . $de . '-a-' . $ate . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Pedido', 'Pago em', 'Paciente', 'Status', 'Gateway', 'Forma', 'Total', 'Comissão', 'Líquido clínica'], ';');
            foreach ($list as $o) fputcsv($out, [$o['codigo'], date_br($o['paid_at']), $o['paciente'], order_status_label($o['status']), gateway_label($o['gateway']),
                $o['forma_pagamento'], number_format((float)$o['total'], 2, ',', ''), number_format((float)$o['commission_value'], 2, ',', ''),
                number_format((float)$o['clinic_value'], 2, ',', '')], ';');
            exit;
        }
        view('clinic/finance', compact('c', 'de', 'ate', 'tot', 'estornos', 'list', 'porMes') + ['title' => 'Financeiro'], 'panel');
    }

    /* ---------------- Recebimento (split) ---------------- */

    public function payout(): void
    {
        $c = Auth::requireClinic();
        $ativos = explode(',', (string)setting('gateways_ativos', 'asaas,mercadopago,cielo'));
        view('clinic/payout', ['c' => $c, 'ativos' => $ativos, 'resolved' => PaymentGateway::resolveForClinic($c),
            'mpPronto' => (bool)setting('mp_client_id'), 'asaasPronto' => (bool)setting('asaas_api_key'),
            'cieloPronto' => setting('cielo_merchant_id') && setting('cielo_client_secret'), 'title' => 'Recebimento'], 'panel');
    }

    public function payoutSave(): void
    {
        $c = Auth::requireClinic();
        $g = (string)input('gateway');
        if (!in_array($g, ['asaas', 'mercadopago', 'cielo'], true)) { flash('erro', 'Escolha um meio de recebimento.'); redirect('painel/recebimento'); }
        $d = ['gateway' => $g];
        if ($g === 'asaas' && input('asaas_wallet_id') !== null) {
            $w = trim((string)input('asaas_wallet_id'));
            if ($w !== '' && !preg_match('/^[0-9a-f-]{36}$/i', $w)) { flash('erro', 'O Wallet ID do Asaas tem o formato 00000000-0000-0000-0000-000000000000.'); redirect('painel/recebimento'); }
            if ($w !== '' && $w !== $c['asaas_wallet_id']) {
                try {
                    if (in_array(strtolower($w), (new AsaasGateway())->ownWallets(), true)) { flash('erro', 'Esta é a carteira da Facilit Saúde. Informe o Wallet ID da conta Asaas da clínica.'); redirect('painel/recebimento'); }
                } catch (RuntimeException $e) {
                    log_app('Carteira Asaas não conferida', ['clinica' => $c['id'], 'erro' => $e->getMessage()]);
                }
            }
            $d['asaas_wallet_id'] = $w ?: null;
        }
        if ($g === 'cielo' && input('cielo_subordinate_id') !== null) {
            $s = trim((string)input('cielo_subordinate_id'));
            if ($s !== '' && !preg_match('/^[0-9a-f-]{36}$/i', $s)) { flash('erro', 'O código de seller (Subordinate MerchantId) da Cielo deve ter 36 caracteres.'); redirect('painel/recebimento'); }
            $d['cielo_subordinate_id'] = $s ?: null;
        }
        DB::update('clinics', $d, 'id = :id', ['id' => $c['id']]);
        flash('ok', 'Forma de recebimento salva.');
        redirect('painel/recebimento');
    }

    public function asaasSubaccount(): void
    {
        $c = Auth::requireClinic();
        if ($c['asaas_wallet_id']) { flash('info', 'A clínica já tem uma carteira Asaas vinculada.'); redirect('painel/recebimento'); }
        try {
            [$wallet, $acc] = (new AsaasGateway())->createSubaccount($c, Auth::user(), max(1000, parse_money(input('faturamento'))));
            if (!$wallet) throw new RuntimeException('O Asaas não devolveu a carteira.');
            DB::update('clinics', ['gateway' => 'asaas', 'asaas_wallet_id' => $wallet, 'asaas_account_id' => $acc], 'id = :id', ['id' => $c['id']]);
            flash('ok', 'Conta Asaas criada e vinculada. O Asaas vai enviar um e-mail para a clínica definir a senha e enviar os documentos.');
        } catch (Throwable $e) {
            flash('erro', $e->getMessage());
        }
        redirect('painel/recebimento');
    }

    public function mpConnect(): void
    {
        Auth::requireClinic();
        if (!setting('mp_client_id')) { flash('erro', 'A plataforma ainda não configurou o Mercado Pago.'); redirect('painel/recebimento'); }
        $_SESSION['mp_state'] = bin2hex(random_bytes(16));
        redirect(MercadoPagoGateway::authorizeUrl($_SESSION['mp_state']));
    }

    public function mpCallback(): void
    {
        $c = Auth::requireClinic();
        $state = (string)($_GET['state'] ?? '');
        if (empty($_SESSION['mp_state']) || !hash_equals($_SESSION['mp_state'], $state)) { flash('erro', 'Conexão expirada. Tente novamente.'); redirect('painel/recebimento'); }
        unset($_SESSION['mp_state']);
        if (empty($_GET['code'])) { flash('erro', 'A autorização no Mercado Pago foi cancelada.'); redirect('painel/recebimento'); }
        try {
            $t = MercadoPagoGateway::exchangeCode((string)$_GET['code']);
            DB::update('clinics', [
                'gateway' => 'mercadopago', 'mp_user_id' => (string)($t['user_id'] ?? ''),
                'mp_access_token' => encrypt_secret($t['access_token']), 'mp_refresh_token' => encrypt_secret($t['refresh_token'] ?? null),
                'mp_token_expires' => date('Y-m-d H:i:s', time() + (int)($t['expires_in'] ?? 15552000)),
            ], 'id = :id', ['id' => $c['id']]);
            flash('ok', 'Conta Mercado Pago conectada! As vendas caem direto na sua conta, já sem a comissão.');
        } catch (Throwable $e) {
            flash('erro', $e->getMessage());
        }
        redirect('painel/recebimento');
    }

    public function mpDisconnect(): void
    {
        $c = Auth::requireClinic();
        DB::update('clinics', ['mp_user_id' => null, 'mp_access_token' => null, 'mp_refresh_token' => null, 'mp_token_expires' => null], 'id = :id', ['id' => $c['id']]);
        flash('ok', 'Mercado Pago desconectado.');
        redirect('painel/recebimento');
    }

    /* ---------------- Avaliações e perfil ---------------- */

    public function reviews(): void
    {
        $c = Auth::requireClinic();
        $filtro = $_GET['filtro'] ?? '';
        $where = $filtro === 'sem_resposta' ? ' AND r.resposta IS NULL' : ($filtro === 'baixas' ? ' AND r.nota < 3.5' : '');
        $list = DB::all('SELECT r.*, u.nome, o.codigo FROM reviews r JOIN users u ON u.id = r.user_id JOIN orders o ON o.id = r.order_id
                         WHERE r.clinic_id = ?' . $where . ' ORDER BY r.resposta IS NULL DESC, r.id DESC', [$c['id']]);
        view('clinic/reviews', ['c' => $c, 'list' => $list, 'filtro' => $filtro, 'resumo' => Reviews::summary((int)$c['id']), 'title' => 'Avaliações'], 'panel');
    }

    public function reviewReply(string $id): void
    {
        $c = Auth::requireClinic();
        $r = DB::one('SELECT r.*, o.codigo FROM reviews r JOIN orders o ON o.id = r.order_id WHERE r.id = ? AND r.clinic_id = ?', [(int)$id, $c['id']]);
        if (!$r) abort(404);
        $txt = mb_substr(trim((string)input('resposta')), 0, 1000);
        $this->semContato(['Resposta' => $txt], 'painel/avaliacoes');
        DB::update('reviews', ['resposta' => $txt ?: null, 'respondida_em' => $txt ? now() : null], 'id = :id', ['id' => $r['id']]);
        if ($txt && !$r['resposta']) notify((int)$r['user_id'], null, $c['nome'] . ' respondeu à sua avaliação.', 'pedido/' . $r['codigo'] . '#avaliar', 'avaliacao');
        flash('ok', $txt ? 'Resposta publicada na página da clínica.' : 'Resposta removida.');
        redirect('painel/avaliacoes');
    }

    /* ---------------- Serviços, comissões e fotos ---------------- */

    public function services(): void
    {
        $c = Auth::requireClinic();
        $sel = array_column(Catalog::clinicServices((int)$c['id']), 'id');
        view('clinic/services', ['c' => $c, 'cats' => Catalog::categories(), 'sel' => $sel,
            'comissao' => (float)setting('comissao_padrao', 15), 'title' => 'Serviços oferecidos'], 'panel');
    }

    public function servicesSave(): void
    {
        $c = Auth::requireClinic();
        $this->semContato(['Serviços novos' => (string)input('novos_servicos')], 'painel/servicos');
        $criados = Catalog::saveClinicServices((int)$c['id'], array_filter((array)($_POST['servicos'] ?? []), 'is_numeric'), (string)input('novos_servicos'));
        flash('ok', 'Serviços salvos.' . ($criados ? ' Novo(s) serviço(s) criado(s): ' . implode(', ', $criados) . ', com a comissão padrão de ' . pct(setting('comissao_padrao', 15)) . '.' : ''));
        redirect('painel/servicos');
    }

    public function commissions(): void
    {
        $c = Auth::requireClinic();
        DB::run("UPDATE notifications SET lida_em = ? WHERE clinic_id = ? AND tipo = 'comissao' AND lida_em IS NULL", [now(), $c['id']]);
        view('clinic/commissions', ['c' => $c, 'tabela' => Commission::tableForClinic($c), 'mudancas' => Commission::changesForClinic($c),
            'title' => 'Comissões'], 'panel');
    }

    public function photos(): void
    {
        $c = Auth::requireClinic();
        view('clinic/photos', ['c' => $c, 'fotos' => Catalog::photos((int)$c['id'], true), 'title' => 'Fotos da clínica'], 'panel');
    }

    public function photoUpload(): void
    {
        $c = Auth::requireClinic();
        $total = (int)DB::value('SELECT COUNT(*) FROM clinic_photos WHERE clinic_id = ?', [$c['id']]);
        $files = $_FILES['fotos'] ?? null;
        if (!$files || !is_array($files['name'])) { flash('erro', 'Escolha uma ou mais fotos.'); redirect('painel/fotos'); }
        $this->semContato(['Legenda' => (string)input('legenda')], 'painel/fotos');
        $ok = 0; $erros = []; $livre = true;
        foreach ($files['name'] as $i => $nome) {
            if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            if ($total + $ok >= 20) { $erros[] = 'Limite de 20 fotos atingido.'; break; }
            $_FILES['_foto'] = ['name' => $nome, 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
            try {
                $path = save_image_upload('_foto', 'clinicas/' . $c['id'], 1600);
                $fid = DB::insert('clinic_photos', ['aprovada' => Moderacao::ligada() ? 0 : 1, 'clinic_id' => $c['id'], 'arquivo' => $path, 'legenda' => mb_substr(trim((string)input('legenda')), 0, 150) ?: null,
                    'ordem' => $total + $ok, 'created_at' => now()]);
                $livre = Moderacao::imagem((int)$c['id'], 'foto', $path, $fid);
                $ok++;
            } catch (RuntimeException $e) {
                $erros[] = $nome . ': ' . $e->getMessage();
            }
        }
        if ($ok) flash('ok', $ok . ' foto(s) ' . ($livre ? 'adicionada(s) à página da clínica.' : 'enviada(s). Elas aparecem depois da conferência da Facilit Saúde.'));
        foreach ($erros as $e) flash('erro', $e);
        redirect('painel/fotos');
    }

    public function photoDelete(string $id): void
    {
        $c = Auth::requireClinic();
        $f = DB::one('SELECT * FROM clinic_photos WHERE id = ? AND clinic_id = ?', [(int)$id, $c['id']]);
        if ($f) {
            DB::run('DELETE FROM clinic_photos WHERE id = ?', [$f['id']]);
            $file = PUBLIC_DIR . '/uploads/' . $f['arquivo'];
            if (is_file($file) && str_starts_with(realpath($file), realpath(PUBLIC_DIR . '/uploads'))) @unlink($file);
            flash('ok', 'Foto removida.');
        }
        redirect('painel/fotos');
    }

    public function photoCaption(string $id): void
    {
        $c = Auth::requireClinic();
        $this->semContato(['Legenda' => (string)input('legenda')], 'painel/fotos');
        DB::update('clinic_photos', ['legenda' => mb_substr(trim((string)input('legenda')), 0, 150) ?: null, 'ordem' => (int)input('ordem')],
            'id = :id AND clinic_id = :cid', ['id' => (int)$id, 'cid' => $c['id']]);
        flash('ok', 'Foto atualizada.');
        redirect('painel/fotos');
    }

    public function profile(): void
    {
        $c = Auth::requireClinic();
        view('clinic/profile', ['c' => $c, 'title' => 'Perfil da clínica'], 'panel');
    }

    public function profileSave(): void
    {
        $c = Auth::requireClinic();
        $d = [];
        foreach (['nome', 'razao_social', 'descricao', 'responsavel_tecnico', 'registro_conselho', 'telefone', 'whatsapp', 'email',
                     'cep', 'endereco', 'numero', 'complemento', 'bairro', 'cidade', 'uf', 'horario'] as $k) {
            $d[$k] = trim((string)input($k));
        }
        $d['uf'] = mb_strtoupper(mb_substr($d['uf'], 0, 2));
        if (mb_strlen($d['nome']) < 3 || $d['bairro'] === '' || $d['endereco'] === '') { flash('erro', 'Nome, endereço e bairro são obrigatórios.'); redirect('painel/perfil'); }
        $this->semContato(['Nome fantasia' => $d['nome'], 'Sobre a clínica' => $d['descricao'], 'Horário' => $d['horario'], 'Complemento' => $d['complemento'], 'Responsável técnico' => $d['responsavel_tecnico'], 'Endereço' => $d['endereco'], 'Bairro' => $d['bairro']], 'painel/perfil');
        $espera = false;
        try {
            foreach (['logo', 'capa'] as $k) if ($img = save_image_upload($k, 'clinicas')) {
                if (Moderacao::imagem((int)$c['id'], $k, $img)) $d[$k] = $img; else $espera = true;
            }
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
            redirect('painel/perfil');
        }
        DB::update('clinics', $d, 'id = :id', ['id' => $c['id']]);
        flash('ok', 'Perfil atualizado.' . ($espera ? ' A imagem nova aparece depois da conferência da Facilit Saúde.' : ''));
        redirect('painel/perfil');
    }
}
