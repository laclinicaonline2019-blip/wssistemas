<?php
declare(strict_types=1);

/** Páginas abertas do orçamento: pedido do cliente, escolha da clínica e resposta da clínica por link. */
final class QuoteController
{
    private function fail(RuntimeException $e, string $para): never
    {
        flash('erro', $e->getMessage());
        redirect($para);
    }

    public function form(): void
    {
        $slug = is_string($_GET['clinica'] ?? null) ? $_GET['clinica'] : '';
        view('public/quote_form', ['clinic' => $slug ? DB::one("SELECT id, nome, slug FROM clinics WHERE slug = ? AND status = 'ativa'", [$slug]) : null,
            'cats' => DB::all('SELECT id, nome FROM categories WHERE ativo = 1 ORDER BY ordem, nome'), 'u' => Auth::user(), 'title' => 'Pedir orçamento']);
    }

    public function submit(): void
    {
        Security::throttle('orcamento', 6, 3600, 3600);
        keep_old();
        $slug = (string)input('clinica');
        $volta = 'pedir-orcamento' . ($slug !== '' ? '?clinica=' . rawurlencode($slug) : '');
        if (Security::isBot()) { flash('erro', 'Não foi possível enviar. Tente de novo.'); redirect($volta); }
        if (!input('aceite')) { flash('erro', 'Autorize o uso dos seus dados para receber o orçamento.'); redirect($volta); }
        $nome = (string)input('nome');
        if (mb_strlen($nome) < 3) { flash('erro', 'Informe seu nome.'); redirect($volta); }
        if (trim((string)input('servico')) === '') { flash('erro', 'Informe a consulta ou o exame que você procura.'); redirect($volta); }
        try {
            $u = Auth::role() === 'cliente' ? Auth::user() : null;
            $c = Contacts::upsert($nome, (string)input('telefone'), 'site', ['bairro' => mb_substr((string)input('bairro'), 0, 100), 'user_id' => $u['id'] ?? null,
                'indicacao' => (string)input('indicacao'), 'consentimento_em' => now()]);
            $r = Referrals::create((int)$c['id'], (string)input('servico'), (int)input('category_id') ?: null, (string)input('detalhes'));
        } catch (RuntimeException $e) {
            $this->fail($e, $volta);
        }
        $cid = $slug !== '' ? (int)DB::value('SELECT id FROM clinics WHERE slug = ?', [$slug]) : 0;
        if ($cid) Referrals::send($r, [$cid]); // se a clínica não puder receber, o pedido fica para a Facilit encaminhar
        unset($_SESSION['_old']);
        flash('ok', 'Pedido enviado! Guarde esta página: o orçamento aparece aqui.');
        redirect('orcamento/' . $r['grupo']);
    }

    /* ---------- Cliente ---------- */

    private function group(string $grupo): array
    {
        $l = preg_match('/^[a-f0-9]{40}$/', $grupo) ? DB::all(Referrals::SELECT . ' WHERE r.grupo = ? ORDER BY r.valor IS NULL, r.valor, r.id', [$grupo]) : [];
        if (!$l) abort(404, 'Orçamento não encontrado.');
        return $l;
    }

    public function client(string $grupo): void
    {
        $l = $this->group($grupo);
        $online = [];
        foreach ($l as $r) {
            if (!$r['clinic_id']) continue;
            $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$r['clinic_id']]);
            $online[$r['id']] = $c['status'] === 'ativa' && PaymentGateway::resolveForClinic($c) !== null;
        }
        $o = null;
        foreach ($l as $r) if ($r['order_id'] && Auth::check()) $o = DB::one('SELECT codigo, status FROM orders WHERE id = ? AND user_id = ?', [$r['order_id'], Auth::id()]) ?? $o;
        $ids = implode(',', array_map('intval', array_column($l, 'id')));
        view('public/quote_client', ['cupons' => DB::all("SELECT mes, numero FROM raffle_coupons WHERE origem = 'pagamento' AND cancelado_em IS NULL AND referral_id IN ($ids) ORDER BY id"),
            'informado' => DB::one("SELECT * FROM payment_claims WHERE referral_id IN ($ids) ORDER BY id DESC LIMIT 1"),'l' => $l, 'grupo' => $grupo, 'online' => $online, 'pedido' => $o, 'u' => Auth::user(),
            'indicacao' => DB::value('SELECT codigo FROM contacts WHERE id = ?', [$l[0]['contact_id']]), 'title' => 'Seu orçamento']);
    }

    public function accept(string $grupo): void
    {
        Security::throttle('orcamento-aceite', 20, 3600, 900);
        $volta = 'orcamento/' . $grupo;
        $r = null;
        foreach ($this->group($grupo) as $x) if ((int)$x['id'] === (int)input('id')) $r = $x;
        if (!$r) abort(404);
        try {
            if (input('forma') !== 'site') {
                Referrals::accept($r, 'clinica');
                flash('ok', 'Combinado! A equipe Facilit Saúde vai falar com você para marcar o horário na clínica.');
                redirect($volta);
            }
            if (!Auth::check()) {
                $_SESSION['intended'] = (string)parse_url(url($volta), PHP_URL_PATH);
                flash('info', 'Entre ou crie sua conta para pagar pelo site com segurança.');
                redirect('entrar');
            }
            $u = Auth::requireRole('cliente');
            if (!valid_cpf((string)$u['cpf'])) {
                $cpf = only_digits((string)input('cpf'));
                if (!valid_cpf($cpf)) throw new RuntimeException('Informe um CPF válido para emitir a cobrança.');
                DB::update('users', ['cpf' => AuthController::fmtCpf($cpf)], 'id = :id', ['id' => $u['id']]);
            }
            if ((int)DB::value("SELECT COUNT(*) FROM orders WHERE user_id = ? AND status = 'aguardando_pagamento'", [$u['id']]) >= 3) {
                throw new RuntimeException('Você já tem 3 pedidos aguardando pagamento. Pague ou cancele algum antes.');
            }
            $o = Referrals::payOnline($r, $u);
        } catch (RuntimeException $e) {
            $this->fail($e, $volta);
        }
        redirect('pagamento/' . $o['codigo']); // a página de pagamento gera a cobrança
    }

    /** O cliente informa quanto pagou na clínica, para conferir com a clínica (e receber os cupons, se houver sorteio). */
    public function paid(string $grupo): void
    {
        Security::throttle('orcamento-pagou', 10, 3600, 900);
        $r = null;
        foreach ($this->group($grupo) as $x) if ((int)$x['id'] === (int)input('id')) $r = $x;
        if (!$r) abort(404);
        try {
            $st = Premiacao::claim($r, parse_money(input('valor')), 'link');
            flash('ok', $st === 'confirmado' ? 'Pagamento confirmado. Obrigado!' : 'Recebido! Avisaremos quando a clínica confirmar o valor.');
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('orcamento/' . $grupo);
    }

    /* ---------- Clínica, pelo link recebido no WhatsApp ---------- */

    private function byToken(string $token): array
    {
        $r = preg_match('/^[a-f0-9]{40}$/', $token) ? DB::one(Referrals::SELECT . ' WHERE r.token_clinica = ? AND r.clinic_id IS NOT NULL', [$token]) : null;
        if (!$r) abort(404, 'Orçamento não encontrado.');
        return $r;
    }

    public function clinicForm(string $token): void
    {
        view('public/quote_clinic', ['r' => $this->byToken($token), 'title' => 'Responder orçamento']);
    }

    public function clinicAnswer(string $token): void
    {
        Security::throttle('orcamento-resposta', 40, 3600, 900);
        $r = $this->byToken($token);
        try {
            if (input('acao') === 'recusar') {
                Referrals::refuse($r, (string)input('resposta'));
                flash('ok', 'Registrado. Obrigado por avisar.');
            } else {
                Referrals::answer($r, parse_money(input('valor')), (string)input('resposta'), (string)input('valido_ate') ?: null, 'link');
                flash('ok', 'Orçamento enviado ao cliente.');
            }
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('responder-orcamento/' . $token);
    }
}
