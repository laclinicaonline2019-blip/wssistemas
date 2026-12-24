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
        $cart = Cart::get();
        $lines = Cart::lines();
        $clinic = $cart['clinic_id'] ? DB::one('SELECT * FROM clinics WHERE id = ?', [$cart['clinic_id']]) : null;
        $q = ($clinic && $lines && $u) ? Orders::quote($clinic, $lines, $cart['cupom'], (int)$u['id']) : null;
        if ($q && $q['coupon_error']) { flash('warn', $q['coupon_error']); Cart::setCoupon(null); }
        view('customer/cart', ['lines' => $lines, 'clinic' => $clinic ? Contatos::publica($clinic) : null, 'q' => $q, 'cart' => $cart, 'title' => 'Sacola']);
    }

    public function cartAdd(): void
    {
        $this->customer();
        $o = Catalog::offer((int)input('offer_id'));
        if (!$o) { flash('erro', 'Esta oferta não está mais disponível.'); back(); }
        if ($o['estoque'] !== null && (int)$o['estoque'] < 1) { flash('erro', 'Acabaram as vagas desta oferta.'); back(); }
        $camp = (int)input('campanha') ?: null;
        if ($camp && !Campanhas::condicao($camp, (int)$o['id'])) { flash('erro', 'Esta condição da campanha acabou. Veja o preço normal do procedimento.'); redirect('oferta/' . $o['id'] . '-' . $o['slug']); }
        if (!Cart::add($o, 1, (bool)input('substituir'), $camp)) {
            $_SESSION['pendente_sacola'] = (int)$o['id'];
            $_SESSION['pendente_campanha'] = $camp;
            flash('warn', 'Sua sacola tem procedimentos de outra clínica. Cada pedido é de uma clínica só: finalize o pedido atual ou esvazie a sacola para adicionar este.');
            redirect('sacola');
        }
        unset($_SESSION['pendente_sacola']);
        if (input('comprar')) redirect('finalizar');
        flash('ok', '"' . $o['titulo'] . '" foi para a sacola.');
        back();
    }

    public function cartUpdate(): void
    {
        $this->customer();
        if (input('esvaziar')) {
            Cart::clear();
            if ($id = ($_SESSION['pendente_sacola'] ?? null)) {
                unset($_SESSION['pendente_sacola']);
                if ($o = Catalog::offer((int)$id)) { Cart::add($o, 1, false, $_SESSION['pendente_campanha'] ?? null); flash('ok', 'Sacola atualizada com "' . $o['titulo'] . '".'); }
            }
            redirect('sacola');
        }
        Cart::setQty((int)input('offer_id'), (int)input('quantidade'));
        redirect('sacola');
    }

    public function cartCoupon(): void
    {
        $u = $this->customer();
        Security::throttle('cupom', 15, 600, 900);
        $code = trim((string)input('cupom'));
        if ($code === '') { Cart::setCoupon(null); redirect('sacola'); }
        $cart = Cart::get();
        $lines = Cart::lines();
        $clinic = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$cart['clinic_id']]);
        if (!$clinic || !$lines) redirect('sacola');
        $q = Orders::quote($clinic, $lines, $code, (int)$u['id']);
        if ($q['coupon_error']) flash('erro', $q['coupon_error']);
        else { Cart::setCoupon($code); flash('ok', 'Cupom aplicado: ' . money($q['desconto']) . ' de desconto.'); }
        redirect(input('voltar') === 'finalizar' ? 'finalizar' : 'sacola');
    }

    /* ---------------- Checkout ---------------- */

    private function checkoutData(array $u): array
    {
        $cart = Cart::get();
        $lines = Cart::lines();
        if (!$lines) { flash('info', 'Sua sacola está vazia.'); redirect('sacola'); }
        $clinic = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$cart['clinic_id']]);
        $gateway = $clinic ? PaymentGateway::resolveForClinic($clinic) : null;
        if (!$clinic || $clinic['status'] !== 'ativa' || !$gateway) {
            flash('erro', 'Esta clínica não está recebendo pedidos no momento.');
            redirect('sacola');
        }
        foreach ($lines as $l) {
            if ($l['estoque'] !== null && (int)$l['estoque'] < (int)$l['quantidade']) {
                flash('erro', 'Restam só ' . (int)$l['estoque'] . ' vagas de "' . $l['titulo'] . '". Ajuste a quantidade.');
                redirect('sacola');
            }
        }
        $q = Orders::quote($clinic, $lines, $cart['cupom'], (int)$u['id']);
        return [$cart, $lines, $clinic, $gateway, $q];
    }

    public function checkout(): void
    {
        $u = $this->customer();
        [$cart, $lines, $clinic, $gateway, $q] = $this->checkoutData($u);
        $clinic = Contatos::publica($clinic);
        view('customer/checkout', compact('lines', 'clinic', 'gateway', 'q', 'u') + ['title' => 'Finalizar pedido']);
    }

    public function placeOrder(): void
    {
        $u = $this->customer();
        // Evita robôs reservando todas as vagas com pedidos que nunca serão pagos
        Security::throttle('pedido', 10, 3600, 3600);
        $abertos = (int)DB::value("SELECT COUNT(*) FROM orders WHERE user_id = ? AND status = 'aguardando_pagamento'", [$u['id']]);
        if ($abertos >= 3) { flash('erro', 'Você já tem 3 pedidos aguardando pagamento. Pague ou cancele algum antes de fazer outro.'); redirect('meus-pedidos'); }
        // CPF é obrigatório para emitir a cobrança
        if (!valid_cpf((string)$u['cpf'])) {
            $cpf = only_digits((string)input('cpf'));
            if (!valid_cpf($cpf)) { flash('erro', 'Informe um CPF válido para emitir a cobrança.'); redirect('finalizar'); }
            DB::update('users', ['cpf' => AuthController::fmtCpf($cpf)], 'id = :id', ['id' => $u['id']]);
            $u = DB::one('SELECT * FROM users WHERE id = ?', [$u['id']]);
        }
        [$cart, $lines, $clinic, $gateway, $q] = $this->checkoutData($u);
        // A campanha pode ter terminado entre abrir a tela e clicar em pagar: ninguém paga um valor que não viu
        if (input('total_visto') !== null && abs((float)input('total_visto') - $q['total']) > 0.004) { flash('warn', 'O preço mudou enquanto você finalizava (a campanha pode ter terminado). Confira o novo total.'); redirect('finalizar'); }
        if ($q['total'] <= 0) { flash('erro', 'Valor do pedido inválido.'); redirect('sacola'); }

        try {
            $order = Orders::create($u, $clinic, $lines, $q, $gateway, (string)input('observacao'));
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
            redirect('sacola');
        }
        Cart::clear();

        // Cielo: o cartão é digitado na nossa página de pagamento
        if ($gateway === 'cielo') redirect('pagamento/' . $order['codigo']);

        try {
            $r = PaymentGateway::for($gateway)->createCharge($order, $clinic, $u, Orders::items((int)$order['id']));
        } catch (Throwable $e) {
            log_app('Falha ao criar cobrança', ['pedido' => $order['codigo'], 'erro' => $e->getMessage()]);
            flash('erro', 'Não conseguimos gerar a cobrança agora. Tente de novo em instantes pela página do pedido.');
            redirect('pagamento/' . $order['codigo']);
        }
        $this->saveCharge($order, $r);
        if (!empty($r['redirect'])) redirect($r['redirect']);
        redirect('pagamento/' . $order['codigo']);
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
        $orders = DB::all('SELECT o.*, c.nome AS clinica, c.slug AS clinica_slug,
                                  (SELECT ' . DB::groupConcat('titulo') . ' FROM order_items WHERE order_id = o.id) AS itens
                           FROM orders o JOIN clinics c ON c.id = o.clinic_id WHERE o.user_id = ? ORDER BY o.id DESC', [$u['id']]);
        view('customer/orders', ['orders' => $orders, 'title' => 'Meus pedidos']);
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
        view('customer/account', ['u' => $u, 'favs' => $favs, 'title' => 'Minha conta']);
    }

    public function accountSave(): void
    {
        $u = $this->customer();
        $data = [
            'nome' => trim((string)input('nome')) ?: $u['nome'],
            'telefone' => trim((string)input('telefone')),
            'bairro' => trim((string)input('bairro')),
            'cidade' => trim((string)input('cidade')),
            'aceita_whatsapp_em' => input('aceita_whatsapp') ? ($u['aceita_whatsapp_em'] ?: now()) : null,
        ];
        unset($_SESSION['local']);
        DB::update('users', $data, 'id = :id', ['id' => $u['id']]);
        flash('ok', 'Dados atualizados.');
        redirect('minha-conta');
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
