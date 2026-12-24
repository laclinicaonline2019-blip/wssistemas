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

    /** Orçamento pelo site é para quem tem conta. Sem conta, o caminho é o WhatsApp. */
    public function form(): void
    {
        $u = Auth::requireRole('cliente');
        $slug = is_string($_GET['clinica'] ?? null) ? $_GET['clinica'] : '';
        view('public/quote_form', ['clinic' => $slug ? DB::one("SELECT id, nome, slug FROM clinics WHERE slug = ? AND status = 'ativa'", [$slug]) : null,
            'servico' => is_string($_GET['servico'] ?? null) ? mb_substr($_GET['servico'], 0, 150) : '', 'procs' => DB::all("SELECT nome FROM procedures WHERE status = 'aprovado' AND ativo = 1 ORDER BY nome"),
            'cats' => Catalog::arvore(), 'u' => $u, 'title' => 'Pedir orçamento']);
    }

    public function submit(): void
    {
        $u = Auth::requireRole('cliente');
        Security::throttle('orcamento', 6, 3600, 3600);
        keep_old();
        $slug = (string)input('clinica');
        $volta = 'pedir-orcamento' . ($slug !== '' ? '?clinica=' . rawurlencode($slug) : '');
        if (Security::isBot()) { flash('erro', 'Não foi possível enviar. Tente de novo.'); redirect($volta); }
        if (!input('aceite')) { flash('erro', 'Autorize o uso dos seus dados para receber o orçamento.'); redirect($volta); }
        $itens = array_values(array_filter(array_map('trim', preg_split('/[\n;]+/', (string)input('servico')))));
        $temArq = !empty(array_filter((array)($_FILES['arquivos']['name'] ?? [])));
        if (!$itens && !($temArq && $slug === '')) { flash('erro', 'Informe a consulta ou o exame que você procura, ou anexe o pedido médico.'); redirect($volta); }
        if (array_filter($itens, fn($i) => mb_strlen($i) > 190)) { flash('erro', 'Escreva um procedimento por linha.'); redirect($volta); }
        try {
            $c = Contacts::upsert($u['nome'], (string)(input('telefone') ?: $u['telefone']), 'site', ['bairro' => mb_substr((string)(input('bairro') ?: $u['bairro']), 0, 100), 'cidade' => mb_substr((string)(input('cidade') ?: $u['cidade']), 0, 100), 'user_id' => $u['id'],
                'indicacao' => (string)input('indicacao'), 'consentimento_em' => now()]);
            // Telefone de um contato que já é de outra conta: o pedido não pode cair na conta errada
            if ($c['user_id'] && (int)$c['user_id'] !== (int)$u['id']) throw new RuntimeException('Este telefone está ligado a outra conta. Use o seu número ou entre com a outra conta.');
            if ($slug !== '' && ($cid = (int)DB::value("SELECT id FROM clinics WHERE slug = ? AND status = 'ativa'", [$slug]))) {
                $r = Referrals::create((int)$c['id'], implode(', ', $itens), (int)input('category_id') ?: null, (string)input('detalhes'));
                Referrals::send($r, [$cid]); // se a clínica não puder receber, o pedido fica para a Facilit encaminhar
                unset($_SESSION['_old']);
                flash('ok', 'Pedido enviado! Guarde esta página: o orçamento aparece aqui.');
                redirect('orcamento/' . $r['grupo']);
            }
            if ($temArq && !input('aceite_docs')) throw new RuntimeException('Autorize o uso do documento para fazermos o orçamento.');
            $q = DB::tx(function () use ($c, $u, $itens) {
                $q = Central::criar($c, 'site', ['pedido' => (string)input('detalhes'), 'uf' => input('uf') ?: $u['uf'], 'cidade' => input('cidade') ?: $u['cidade'], 'bairro' => input('bairro') ?: $u['bairro']], (int)$u['id']);
                foreach (array_slice($itens, 0, 30) as $i) Central::addItem($q, $i, null, null);
                Documentos::receber((int)$q['id'], 'arquivos');
                return $q;
            });
        } catch (RuntimeException $e) {
            $this->fail($e, $volta);
        }
        unset($_SESSION['_old']);
        flash('ok', 'Pedido enviado! Nossa equipe pesquisa entre as clínicas e o orçamento aparece nesta página.');
        redirect('proposta/' . $q['token']);
    }

    /* ---------- Cliente ---------- */

    private function group(string $grupo): array
    {
        $l = preg_match('/^[a-f0-9]{40}$/', $grupo) ? DB::all(Referrals::SELECT . ' WHERE r.grupo = ? ORDER BY r.valor IS NULL, r.valor, r.id', [$grupo]) : [];
        if (!$l) abort(404, 'Orçamento não encontrado.');
        return $l;
    }

    /** O primeiro cliente que entra pelo link fica como dono do contato; outra conta não vê os valores. */
    private function dono(array $r, array $u): void
    {
        $de = DB::value('SELECT user_id FROM contacts WHERE id = ?', [$r['contact_id']]);
        if ($de === null) DB::run('UPDATE contacts SET user_id = ? WHERE id = ? AND user_id IS NULL', [$u['id'], $r['contact_id']]);
        elseif ((int)$de !== (int)$u['id']) { Security::audit('orcamento.outra_conta', 'referral', (int)$r['id']); abort(403, 'Este orçamento está ligado a outra conta.'); }
    }

    public function client(string $grupo): void
    {
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
        $l = $this->group($grupo);
        if ($l[0]['quote_id'] && ($t = DB::value('SELECT token FROM quotes WHERE id = ?', [$l[0]['quote_id']]))) redirect('proposta/' . $t); // cotação interna da Central
        if (Auth::role() === 'cliente') $this->dono($l[0], Auth::user());
        // Sem login, o valor nem chega à página
        else foreach ($l as &$x) { $x['tem_valor'] = $x['valor'] !== null; $x['valor'] = null; $x['resposta'] = Contatos::semPreco($x['resposta']); }
        unset($x);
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
        $l = $this->group($grupo);
        // Aceitar mostra e compromete valores: precisa da conta
        if (!Auth::check()) { $_SESSION['intended'] = (string)parse_url(url($volta), PHP_URL_PATH); flash('info', 'Cadastre-se gratuitamente ou entre para aceitar o orçamento.'); redirect('entrar'); }
        $u = Auth::requireRole('cliente');
        $this->dono($l[0], $u);
        foreach ($l as $x) if ((int)$x['id'] === (int)input('id')) $r = $x;
        if (!$r) abort(404);
        try {
            if (input('forma') !== 'site') {
                Referrals::accept($r, 'clinica');
                flash('ok', 'Combinado! A equipe Facilit Saúde vai falar com você para marcar o horário na clínica.');
                redirect($volta);
            }
            if (!valid_cpf((string)$u['cpf'])) $u = AuthController::gravarCpf($u, (string)input('cpf'));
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
