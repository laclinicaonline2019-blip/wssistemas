<?php
declare(strict_types=1);

final class CustomerController
{
    private function customer(): array
    {
        return Auth::requireRole('cliente');
    }

    private function ownOrder(string $codigo): array
    {
        $o = DB::one('SELECT * FROM orders WHERE codigo = ? AND user_id = ?', [$codigo, Auth::id()]);
        if (!$o) abort(404, 'Pedido não encontrado.');
        return $o;
    }

    /* ---------------- Sacola ---------------- */

    public function cart(): void
    {
        $u = Auth::user();
        if ($u && $u['role'] !== 'cliente') abort(403, 'A sacola é só para contas de paciente.');
        $g = Cart::grupos($u ? (int)$u['id'] : 0);
        if ($g['erro_cupom']) { flash('warn', $g['erro_cupom']); Cart::setCoupon(null); }
        foreach ($g['grupos'] as &$x) $x['clinic'] = Contatos::publica($x['clinic']);
        view('customer/cart', $g + ['u' => $u, 'cupom' => $g['erro_cupom'] ? null : Cart::get()['cupom'], 'title' => 'Sacola']);
    }

    public function cartAdd(): void
    {
        $this->customer();
        $o = Catalog::offer((int)input('offer_id'));
        if (!$o) { flash('erro', 'Esta oferta não está mais disponível.'); back(); }
        if ($o['estoque'] !== null && (int)$o['estoque'] < 1) { flash('erro', 'Acabaram as vagas desta oferta.'); back(); }
        $camp = (int)input('campanha') ?: null;
        if ($camp && !Campanhas::condicao($camp, (int)$o['id'])) { flash('erro', 'Esta condição da campanha acabou. Veja o preço normal do procedimento.'); redirect('oferta/' . $o['id'] . '-' . $o['slug']); }
        Cart::add($o, 1, $camp);
        if (input('comprar')) redirect('finalizar');
        flash('ok', '"' . $o['titulo'] . '" foi para a sacola.');
        back();
    }

    public function cartUpdate(): void
    {
        $this->customer();
        if (input('esvaziar')) { Cart::clear(); redirect('sacola'); }
        Cart::setQty((int)input('offer_id'), (int)input('quantidade'));
        redirect('sacola');
    }

    public function cartCoupon(): void
    {
        $u = $this->customer();
        Security::throttle('cupom', 15, 600, 900);
        $code = trim((string)input('cupom'));
        if ($code === '') { Cart::setCoupon(null); redirect('sacola'); }
        Cart::setCoupon($code);
        $g = Cart::grupos((int)$u['id']);
        if (!$g['grupos'] || $g['erro_cupom']) { Cart::setCoupon(null); flash('erro', $g['erro_cupom'] ?: 'Sua sacola está vazia.'); }
        else flash('ok', 'Cupom aplicado: ' . money($g['desconto']) . ' de desconto.');
        redirect(input('voltar') === 'finalizar' ? 'finalizar' : 'sacola');
    }

    /* ---------------- Checkout ---------------- */

    private function checkoutData(array $u): array
    {
        $g = Cart::grupos((int)$u['id']);
        if (!$g['grupos']) { flash('info', 'Sua sacola está vazia.'); redirect('sacola'); }
        foreach ($g['grupos'] as $x) {
            if (!$x['gateway']) { flash('erro', 'A clínica ' . $x['clinic']['nome'] . ' não está recebendo pedidos no momento. Retire os itens dela para continuar.'); redirect('sacola'); }
            foreach ($x['lines'] as $l) if ($l['estoque'] !== null && (int)$l['estoque'] < (int)$l['quantidade']) {
                flash('erro', 'Restam só ' . (int)$l['estoque'] . ' vagas de "' . $l['titulo'] . '". Ajuste a quantidade.');
                redirect('sacola');
            }
        }
        return $g;
    }

    public function checkout(): void
    {
        $u = $this->customer();
        AuthController::exigirContato($u, 'finalizar');
        $g = $this->checkoutData($u);
        foreach ($g['grupos'] as &$x) $x['clinic'] = Contatos::publica($x['clinic']);
        view('customer/checkout', $g + ['u' => $u, 'cupom' => Cart::get()['cupom'], 'title' => 'Finalizar pedido']);
    }

    /** Um pedido por clínica, todos na mesma compra: cada um com a própria cobrança, comissão, repasse e voucher. */
    public function placeOrder(): void
    {
        $u = $this->customer();
        // Evita robôs reservando todas as vagas com pedidos que nunca serão pagos
        Security::throttle('pedido', 10, 3600, 3600);
        AuthController::exigirContato($u, 'finalizar');
        $abertos = (int)DB::value("SELECT COUNT(DISTINCT COALESCE(compra, codigo)) FROM orders WHERE user_id = ? AND status = 'aguardando_pagamento'", [$u['id']]);
        if ($abertos >= 3) { flash('erro', 'Você já tem 3 compras aguardando pagamento. Pague ou cancele alguma antes de fazer outra.'); redirect('meus-pedidos'); }
        if (!valid_cpf((string)$u['cpf'])) {
            try { $u = AuthController::gravarCpf($u, (string)input('cpf')); } catch (RuntimeException $e) { flash('erro', $e->getMessage()); redirect('finalizar'); }
        }
        $g = $this->checkoutData($u);
        // A campanha pode ter terminado entre abrir a tela e clicar em pagar: ninguém paga um valor que não viu
        if (input('total_visto') !== null && abs((float)input('total_visto') - $g['total']) > 0.004) { flash('warn', 'O preço mudou enquanto você finalizava (a campanha pode ter terminado). Confira o novo total.'); redirect('finalizar'); }
        foreach ($g['grupos'] as $x) {
            if ($x['q']['total'] <= 0) { flash('erro', 'Valor do pedido inválido.'); redirect('sacola'); }
            foreach ($x['lines'] as $l) if ((int)($l['requer_avaliacao'] ?? 0) && !input('ciente')) { flash('erro', 'Confirme que entendeu que este procedimento depende de avaliação profissional.'); redirect('finalizar'); }
        }
        $compra = bin2hex(random_bytes(12));
        try {
            $peds = DB::tx(function () use ($g, $u, $compra) {
                $r = [];
                foreach ($g['grupos'] as $x) $r[] = Orders::create($u, $x['clinic'], $x['lines'], $x['q'], $x['gateway'], (string)input('observacao'), ['compra' => $compra]);
                return $r;
            });
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
            redirect('sacola');
        }
        Cart::clear();
        if (count($peds) > 1) redirect('compra/' . $compra); // cada pagamento é aberto de lá
        $order = $peds[0];
        // Cielo: o cartão é digitado na nossa página de pagamento
        if ($order['gateway'] === 'cielo') redirect('pagamento/' . $order['codigo']);
        try {
            $r = PaymentGateway::for($order['gateway'])->createCharge($order, reset($g['grupos'])['clinic'], $u, Orders::items((int)$order['id']));
        } catch (Throwable $e) {
            log_app('Falha ao criar cobrança', ['pedido' => $order['codigo'], 'erro' => $e->getMessage()]);
            flash('erro', 'Não conseguimos gerar a cobrança agora. Tente de novo em instantes pela página do pedido.');
            redirect('pagamento/' . $order['codigo']);
        }
        $this->saveCharge($order, $r);
        if (!empty($r['redirect'])) redirect($r['redirect']);
        redirect('pagamento/' . $order['codigo']);
    }

    /** Compra com mais de uma clínica: um pagamento para cada uma. */
    public function purchase(string $compra): void
    {
        $u = $this->customer();
        $l = preg_match('/^[a-f0-9]{24}$/', $compra) ? DB::all('SELECT o.*, c.nome AS clinica FROM orders o JOIN clinics c ON c.id = o.clinic_id WHERE o.compra = ? AND o.user_id = ? ORDER BY o.id', [$compra, $u['id']]) : [];
        if (!$l) abort(404, 'Compra não encontrada.');
        if (count($l) === 1) redirect(($l[0]['status'] === 'aguardando_pagamento' ? 'pagamento/' : 'pedido/') . $l[0]['codigo']);
        foreach ($l as &$o) $o['itens'] = Orders::items((int)$o['id']);
        view('customer/purchase', ['l' => $l, 'title' => 'Sua compra']);
    }

    private function saveCharge(array $order, array $r): void
    {
        DB::update('orders', [
            'gateway_payment_id' => $r['payment_id'] ?? (isset($r['preference_id']) ? 'pref:' . $r['preference_id'] : null),
            'payment_url' => $r['redirect'] ?? null,
            'pix_qrcode' => $r['pix_qrcode'] ?? null,
            'pix_copia_cola' => $r['pix_copia_cola'] ?? null,
            'gateway_status' => $r['status'] ?? null,
            'updated_at' => now(),
        ], 'id = :id', ['id' => $order['id']]);
    }

    public function payment(string $codigo): void
    {
        $this->customer();
        $o = $this->ownOrder($codigo);
        if ($o['status'] !== 'aguardando_pagamento') redirect('pedido/' . $o['codigo']);
        $clinic = DB::one('SELECT * FROM clinics WHERE id = ?', [$o['clinic_id']]);
        // Cobrança ainda não criada (falha anterior) — tenta de novo
        if (!$o['payment_url'] && !$o['pix_copia_cola'] && $o['gateway'] !== 'cielo') {
            try {
                $r = PaymentGateway::for($o['gateway'])->createCharge($o, $clinic, Auth::user(), Orders::items((int)$o['id']));
                $this->saveCharge($o, $r);
                $o = $this->ownOrder($codigo);
            } catch (Throwable $e) {
                log_app('Nova tentativa de cobrança falhou', ['pedido' => $codigo, 'erro' => $e->getMessage()]);
            }
        }
        view('customer/payment', ['o' => $o, 'clinic' => Contatos::doPedido($o), 'items' => Orders::items((int)$o['id']), 'title' => 'Pagamento']);
    }

    public function payCard(string $codigo): void
    {
        $u = $this->customer();
        Security::throttle('cartao', 5, 900, 1800); // contra teste de cartões roubados
        $o = $this->ownOrder($codigo);
        if ($o['status'] !== 'aguardando_pagamento' || $o['gateway'] !== 'cielo') redirect('pedido/' . $codigo);
        $clinic = DB::one('SELECT * FROM clinics WHERE id = ?', [$o['clinic_id']]);
        $exp = (string)input('card_exp');
        if (preg_match('#^(\d{2})/(\d{2})$#', $exp, $m)) $exp = $m[1] . '/20' . $m[2];
        try {
            $r = PaymentGateway::for('cielo')->createCharge($o, $clinic, $u, Orders::items((int)$o['id']), [
                'card_number' => input('card_number'), 'card_holder' => input('card_holder'),
                'card_exp' => $exp, 'card_cvv' => input('card_cvv'), 'installments' => input('installments', 1),
            ]);
        } catch (Throwable $e) {
            log_app('Cielo erro', ['pedido' => $codigo, 'erro' => $e->getMessage()]);
            $r = ['status' => 'failed', 'message' => 'Não foi possível falar com a Cielo agora. Tente novamente.'];
        }
        if (!empty($r['payment_id'])) DB::update('orders', ['gateway_payment_id' => $r['payment_id'], 'gateway_status' => $r['status'], 'forma_pagamento' => 'cartao'], 'id = :id', ['id' => $o['id']]);
        if ($r['status'] === 'paid') {
            Orders::markPaid((int)$o['id'], 'cartao', 'PaymentConfirmed');
            flash('ok', 'Pagamento aprovado! Aguarde a clínica confirmar.');
            redirect('pedido/' . $codigo);
        }
        flash('erro', $r['message'] ?? 'Pagamento não aprovado.');
        redirect('pagamento/' . $codigo);
    }

    public function payDemo(string $codigo): void
    {
        $this->customer();
        $o = $this->ownOrder($codigo);
        if ($o['gateway'] !== 'demo' || setting('modo_demo', '0') !== '1') abort(403);
        Orders::markPaid((int)$o['id'], input('forma') === 'cartao' ? 'cartao' : 'pix', 'DEMO_APROVADO');
        flash('ok', 'Pagamento simulado aprovado. Veja como fica o seu voucher.');
        redirect('pedido/' . $codigo);
    }

    public function orderStatus(string $codigo): void
    {
        $this->customer();
        $o = $this->ownOrder($codigo);
        json_out(['status' => $o['status']]);
    }

    /* ---------------- Pedidos ---------------- */

    public function orders(): void
    {
        $u = $this->customer();
        $n = max(50, min(2000, (int)($_GET['ate'] ?? 50)));
        $orders = DB::all('SELECT o.*, c.nome AS clinica, c.slug AS clinica_slug,
                                  (SELECT ' . DB::groupConcat('titulo') . ' FROM order_items WHERE order_id = o.id) AS itens
                           FROM orders o JOIN clinics c ON c.id = o.clinic_id WHERE o.user_id = ? ORDER BY o.id DESC LIMIT ' . $n, [$u['id']]);
        view('customer/orders', ['orders' => $orders, 'n' => $n, 'title' => 'Meus pedidos']);
    }

    public function order(string $codigo): void
    {
        $this->customer();
        $o = $this->ownOrder($codigo);
        $clinic = Contatos::doPedido($o);
        $review = DB::one('SELECT * FROM reviews WHERE order_id = ?', [$o['id']]);
        DB::run('UPDATE notifications SET lida_em = ? WHERE user_id = ? AND link = ? AND lida_em IS NULL', [now(), Auth::id(), 'pedido/' . $codigo]);
        view('customer/order', [
            'o' => $o, 'clinic' => $clinic, 'vouchers' => Vouchers::doPedido((int)$o['id']), 'podeAvaliar' => Reviews::podeAvaliar($o), 'items' => Orders::items((int)$o['id']),
            'msgs' => Orders::messages((int)$o['id'], 'paciente'), 'review' => $review, 'title' => 'Pedido ' . $o['codigo'],
        ]);
    }

    public function orderMessage(string $codigo): void
    {
        $u = $this->customer();
        Security::throttle('mensagem', 30, 300, 600);
        $o = $this->ownOrder($codigo);
        if (in_array($o['status'], ['aguardando_pagamento', 'expirado'], true)) {
            flash('info', 'O chat com a clínica abre depois que o pagamento for aprovado.');
        } else {
            Orders::addMessage((int)$o['id'], 'paciente', (int)$u['id'], (string)input('texto'));
        }
        redirect('pedido/' . $codigo . '#chat');
    }

    public function orderCancel(string $codigo): void
    {
        $this->customer();
        $o = $this->ownOrder($codigo);
        if (!in_array($o['status'], ['aguardando_pagamento', 'pago', 'confirmado'], true)) {
            flash('erro', 'Este pedido já foi agendado. Fale com a clínica pelo chat para remarcar ou cancelar.');
            redirect('pedido/' . $codigo);
        }
        try {
            $st = Orders::cancel($o, (string)input('motivo', 'Cancelado pelo paciente'), 'paciente');
            flash('ok', $st === 'estornado' ? 'Pedido cancelado. O estorno foi solicitado ao meio de pagamento.' : ($o['status'] === 'aguardando_pagamento' ? 'Pedido cancelado.' : 'Pedido cancelado. A Facilit Saúde ainda vai liberar a devolução do valor. Você recebe um aviso quando sair.'));
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('pedido/' . $codigo);
    }

    public function orderReview(string $codigo): void
    {
        $u = $this->customer();
        $o = $this->ownOrder($codigo);
        if (Reviews::propria($u, (int)$o['clinic_id'])) {
            Security::audit('avaliacao.propria_clinica', 'order', (int)$o['id']);
            flash('erro', 'Contas ligadas à própria clínica não podem avaliá-la.');
            redirect('pedido/' . $codigo);
        }
        if (!Reviews::podeAvaliar($o)) {
            flash('erro', 'Você só pode avaliar uma vez, depois do atendimento.');
            redirect('pedido/' . $codigo);
        }
        $notas = [];
        foreach (array_keys(Reviews::CRITERIOS + Reviews::PLATAFORMA) as $k) {
            $v = (int)input($k);
            if ($v < 1 || $v > 5) { flash('erro', 'Dê de 1 a 5 estrelas em cada item.'); redirect('pedido/' . $codigo . '#avaliar'); }
            $notas[$k] = $v;
        }
        $daClinica = array_intersect_key($notas, Reviews::CRITERIOS);
        $nota = round(array_sum($daClinica) / count($daClinica), 2);
        DB::tx(function () use ($o, $u, $nota, $notas) {
            DB::insert('reviews', $notas + ['order_id' => $o['id'], 'user_id' => $u['id'], 'clinic_id' => $o['clinic_id'], 'nota' => $nota,
                'recomenda' => input('recomenda') === '0' ? 0 : 1,
                'comentario' => mb_substr(trim((string)input('comentario')), 0, 1000) ?: null, 'created_at' => now()]);
            Reviews::recalc((int)$o['clinic_id']);
        });
        notify(null, (int)$o['clinic_id'], 'Nova avaliação (' . number_format($nota, 1, ',', '') . ' estrelas) no pedido ' . $o['codigo'] . '. Responda em público.', 'painel/avaliacoes', 'avaliacao');
        flash('ok', 'Obrigado pela avaliação!');
        redirect('pedido/' . $codigo);
    }

    /* ---------------- Conta ---------------- */

    public function account(): void
    {
        $u = $this->customer();
        $favs = array_map([Contatos::class, 'publica'], DB::all('SELECT cl.*, (SELECT COUNT(*) FROM offers o WHERE o.clinic_id = cl.id AND o.ativo = 1) AS ofertas
                         FROM favorites f JOIN clinics cl ON cl.id = f.clinic_id WHERE f.user_id = ?', [$u['id']]));
        view('customer/account', ['orcamentos' => (int)DB::value('SELECT COUNT(*) FROM quotes WHERE user_id = ?', [$u['id']]), 'u' => $u, 'favs' => $favs, 'title' => 'Minha conta']);
    }

    public function accountSave(): void
    {
        $u = $this->customer();
        $data = [
            'nome' => trim((string)input('nome')) ?: $u['nome'],
            'telefone' => trim((string)input('telefone')),
            'bairro' => trim((string)input('bairro')),
            'cidade' => trim((string)input('cidade')),
            'uf' => in_array(mb_strtoupper((string)input('uf')), Geo::UFS, true) ? mb_strtoupper((string)input('uf')) : $u['uf'],
            'aceita_whatsapp_em' => input('aceita_whatsapp') ? ($u['aceita_whatsapp_em'] ?: now()) : null,
        ];
        unset($_SESSION['local']);
        DB::update('users', $data, 'id = :id', ['id' => $u['id']]);
        flash('ok', 'Dados atualizados.');
        redirect('minha-conta');
    }

    /* ---------------- LGPD ---------------- */

    /** Cópia de tudo o que guardamos sobre a pessoa. */
    public function myData(): void
    {
        $u = $this->customer();
        Security::throttle('meus-dados', 5, 3600);
        if (!password_verify((string)($_POST['senha'] ?? ''), $u['password_hash'])) { flash('erro', 'Senha incorreta.'); redirect('minha-conta#dados'); }
        $id = (int)$u['id'];
        $r = ['gerado_em' => now(), 'conta' => array_intersect_key($u, array_flip(['nome', 'email', 'cpf', 'telefone', 'nascimento', 'bairro', 'cidade', 'uf', 'aceite_termos_em', 'aceita_whatsapp_em', 'email_verificado_em', 'created_at', 'last_login_at'])),
            'pedidos' => DB::all('SELECT o.codigo, o.status, o.total, o.forma_pagamento, o.paid_at, o.created_at, c.nome AS clinica, (SELECT ' . DB::groupConcat('titulo') . ' FROM order_items WHERE order_id = o.id) AS itens FROM orders o JOIN clinics c ON c.id = o.clinic_id WHERE o.user_id = ?', [$id]),
            'avaliacoes' => DB::all('SELECT nota, comentario, created_at FROM reviews WHERE user_id = ?', [$id]),
            'orcamentos' => DB::all('SELECT codigo, status, pedido, cidade, bairro, created_at FROM quotes WHERE user_id = ?', [$id]),
            'documentos' => DB::all('SELECT f.nome, f.mime, f.created_at, f.apagar_em, f.apagado_em FROM quote_files f JOIN quotes q ON q.id = f.quote_id WHERE q.user_id = ?', [$id]),
            'mensagens' => DB::all('SELECT m.autor, m.texto, m.created_at FROM messages m JOIN orders o ON o.id = m.order_id WHERE o.user_id = ?', [$id]),
            'clinicas_favoritas' => array_column(DB::all('SELECT c.nome FROM favorites f JOIN clinics c ON c.id = f.clinic_id WHERE f.user_id = ?', [$id]), 'nome'),
            'acessos' => DB::all("SELECT acao, ip, created_at FROM audit_log WHERE user_id = ? ORDER BY id DESC LIMIT 200", [$id])];
        Security::audit('lgpd.copia', 'user', $id);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="meus-dados-facilit.json"');
        header('Cache-Control: private, no-store');
        echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Encerra a conta. Pedidos pagos ficam (obrigação fiscal), sem o contato da pessoa; o resto é apagado. */
    public function deleteAccount(): void
    {
        $u = $this->customer();
        Security::throttle('excluir-conta', 5, 3600);
        if (!password_verify((string)($_POST['senha'] ?? ''), $u['password_hash'])) { flash('erro', 'Senha incorreta.'); redirect('minha-conta#dados'); }
        $id = (int)$u['id'];
        if ((int)DB::value("SELECT COUNT(*) FROM orders WHERE user_id = ? AND (status IN ('pago','confirmado','agendado') OR (status = 'cancelado' AND paid_at IS NOT NULL))", [$id])) { flash('erro', 'Você tem pedido pago em andamento ou devolução pendente. Use, cancele ou espere concluir antes de encerrar a conta.'); redirect('minha-conta#dados'); }
        foreach (DB::all("SELECT * FROM orders WHERE user_id = ? AND status = 'aguardando_pagamento'", [$id]) as $o) Orders::cancel($o, 'Conta encerrada', 'paciente');
        foreach (DB::all('SELECT f.* FROM quote_files f JOIN quotes q ON q.id = f.quote_id WHERE q.user_id = ? AND f.apagado_em IS NULL', [$id]) as $f) Documentos::apagar($f);
        DB::tx(function () use ($id) {
            DB::run("UPDATE quotes SET pedido = NULL, nota_interna = NULL, mensagem = NULL, status = CASE WHEN status = 'pago' THEN 'pago' ELSE 'cancelado' END WHERE user_id = ?", [$id]);
            foreach (DB::all('SELECT id FROM contacts WHERE user_id = ?', [$id]) as $c) {
                DB::run("UPDATE contacts SET nome = 'Conta encerrada', telefone = '', telefone_chave = ?, bairro = NULL, cidade = NULL, observacao = NULL, user_id = NULL WHERE id = ?", ['x' . $c['id'], $c['id']]);
                DB::run("UPDATE wa_messages SET texto = '[apagada a pedido do cliente]' WHERE contact_id = ?", [$c['id']]);
            }
            DB::run('DELETE FROM favorites WHERE user_id = ?', [$id]);
            DB::run('DELETE FROM notifications WHERE user_id = ?', [$id]);
            DB::run('UPDATE reviews SET comentario = NULL WHERE user_id = ?', [$id]);
            DB::run("UPDATE messages m JOIN orders o ON o.id = m.order_id SET m.texto = '[apagada a pedido do cliente]' WHERE o.user_id = ? AND m.autor = 'paciente'", [$id]);
            $comprou = DB::value('SELECT COUNT(*) FROM orders WHERE user_id = ? AND paid_at IS NOT NULL', [$id]);
            DB::update('users', ['nome' => $comprou ? DB::value('SELECT nome FROM users WHERE id = ?', [$id]) : 'Conta encerrada', 'email' => 'encerrada' . $id . '@invalid', 'telefone' => null, 'nascimento' => null, 'bairro' => null, 'password_hash' => password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT), 'totp_secret' => null, 'totp_reserva' => null, 'totp_ativo' => 0,
                'aceita_whatsapp_em' => null, 'ativo' => 0, 'anonimizado_em' => now()] + ($comprou ? [] : ['cpf' => null]), 'id = :id', ['id' => $id]);
        });
        Security::audit('lgpd.conta_encerrada', 'user', $id);
        Auth::logout();
        flash('ok', 'Conta encerrada. Apagamos seus dados e documentos; notas de compras pagas ficam guardadas pelo prazo que a lei exige.');
        redirect('/');
    }

    public function favorite(string $id): void
    {
        $u = $this->customer();
        $cid = (int)$id;
        if (DB::value('SELECT COUNT(*) FROM favorites WHERE user_id = ? AND clinic_id = ?', [$u['id'], $cid])) {
            DB::run('DELETE FROM favorites WHERE user_id = ? AND clinic_id = ?', [$u['id'], $cid]);
        } else {
            DB::insert('favorites', ['user_id' => $u['id'], 'clinic_id' => $cid, 'created_at' => now()]);
        }
        back();
    }

    public function notifications(): void
    {
        $u = Auth::requireLogin();
        $list = DB::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$u['id']]);
        DB::run('UPDATE notifications SET lida_em = ? WHERE user_id = ? AND lida_em IS NULL', [now(), $u['id']]);
        view('customer/notifications', ['list' => $list, 'title' => 'Avisos']);
    }
}
