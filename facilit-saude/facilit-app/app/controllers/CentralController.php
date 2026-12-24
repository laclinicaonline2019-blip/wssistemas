<?php
declare(strict_types=1);

/** Central de Orçamentos: telas da equipe e a página do cliente. */
final class CentralController
{
    private function q(string $id): array
    {
        Auth::requireRole('admin');
        return Central::find((int)$id) ?? abort(404);
    }

    public function index(): void
    {
        Auth::requireRole('admin');
        Central::expirar();
        $st = (string)($_GET['status'] ?? 'abertos'); $b = trim((string)($_GET['q'] ?? '')); $at = (string)($_GET['atendente'] ?? '');
        $w = '1=1'; $p = [];
        if ($st === 'abertos') $w = "q.status IN ('" . implode("','", Central::ABERTOS) . "')";
        elseif (isset(Central::STATUS[$st])) { $w = 'q.status = ?'; $p[] = $st; }
        if ($b !== '') { $w .= ' AND (q.codigo LIKE ? OR ct.nome LIKE ? OR ct.telefone LIKE ?)'; array_push($p, "%$b%", "%$b%", "%$b%"); }
        if ($at === 'eu') { $w .= ' AND q.atendente_id = ?'; $p[] = Auth::id(); }
        view('admin/quotes', ['list' => DB::all(str_replace('SELECT q.*', 'SELECT q.*, (SELECT COUNT(*) FROM quote_items i WHERE i.quote_id = q.id) AS n, (SELECT SUM(i.preco * i.quantidade) FROM quote_items i WHERE i.quote_id = q.id) AS total', Central::SELECT) . " WHERE $w ORDER BY q.status = 'novo' DESC, q.id DESC LIMIT 200", $p),
            'por' => array_column(DB::all('SELECT status, COUNT(*) AS n FROM quotes GROUP BY status'), 'n', 'status'), 'st' => $st, 'b' => $b, 'at' => $at, 'title' => 'Central de Orçamentos'], 'panel');
    }

    public function form(): void
    {
        Auth::requireRole('admin');
        $ct = (int)($_GET['contato'] ?? 0) ? DB::one('SELECT * FROM contacts WHERE id = ?', [(int)$_GET['contato']]) : null;
        view('admin/quote_new', ['ct' => $ct, 'title' => 'Novo orçamento'], 'panel');
    }

    public function create(): void
    {
        Auth::requireRole('admin');
        try {
            if (mb_strlen(trim((string)input('nome'))) < 3) throw new RuntimeException('Informe o nome do cliente.');
            $o = isset(Central::ORIGENS[(string)input('origem')]) ? (string)input('origem') : 'whatsapp';
            $c = Contacts::upsert((string)input('nome'), (string)input('telefone'), $o === 'whatsapp' ? 'whatsapp' : 'manual', ['cidade' => mb_substr((string)input('cidade'), 0, 100), 'bairro' => mb_substr((string)input('bairro'), 0, 100)]);
            $q = Central::criar($c, $o, $_POST, $c['user_id'] ? (int)$c['user_id'] : null, Auth::id());
            foreach (preg_split('/[\n;]+/', (string)input('itens')) as $i) if (trim($i) !== '') Central::addItem($q, $i, null, null);
            $n = Documentos::receber((int)$q['id'], 'arquivos');
            if ($n) Central::historico((int)$q['id'], "$n arquivo(s) recebido(s)");
        } catch (RuntimeException $e) {
            keep_old(); flash('erro', $e->getMessage());
            redirect(isset($q) ? 'admin/orcamentos/' . $q['id'] : 'admin/orcamentos/novo');
        }
        redirect('admin/orcamentos/' . $q['id']);
    }

    public function show(string $id): void
    {
        $q = $this->q($id);
        DB::run('UPDATE notifications SET lida_em = ? WHERE user_id = ? AND link = ? AND lida_em IS NULL', [now(), Auth::id(), 'admin/orcamentos/' . $q['id']]);
        $itens = Central::itens((int)$q['id']);
        foreach ($itens as &$i) $i['opcoes'] = Central::opcoes($i, $q);
        unset($i);
        view('admin/quote', ['q' => $q, 'itens' => $itens, 'arquivos' => Central::arquivos((int)$q['id']), 'pedidos' => Central::pedidos((int)$q['id']), 'hist' => DB::all('SELECT h.*, u.nome FROM quote_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.quote_id = ? ORDER BY h.id DESC', [$q['id']]),
            'equipe' => DB::all("SELECT id, nome FROM users WHERE role = 'admin' AND ativo = 1 ORDER BY nome"), 'procs' => DB::all("SELECT nome FROM procedures WHERE status = 'aprovado' AND ativo = 1 ORDER BY nome"),
            'clinicas' => DB::all("SELECT cl.id, cl.nome, cl.bairro, cl.cidade, cl.uf FROM clinics cl WHERE cl.status = 'ativa' AND cl.inadimplente = 0 ORDER BY CASE WHEN cl.cidade = ? THEN 0 ELSE 1 END, cl.cidade, cl.nome LIMIT 300", [(string)$q['cidade']]), 'title' => 'Orçamento ' . $q['codigo']], 'panel');
    }

    public function action(string $id): void
    {
        $q = $this->q($id);
        $a = (string)input('acao'); $anc = '';
        $item = fn() => DB::one('SELECT * FROM quote_items WHERE id = ? AND quote_id = ?', [(int)input('item'), $q['id']]) ?? throw new RuntimeException('Item não encontrado.');
        $edita = function () use ($q) { if (!in_array($q['status'], Central::EDITAVEIS, true)) throw new RuntimeException('Este orçamento não pode mais ser alterado.'); };
        try {
            switch ($a) {
                case 'assumir':
                    $u = (int)input('atendente_id') ?: Auth::id();
                    if (!DB::value("SELECT COUNT(*) FROM users WHERE id = ? AND role = 'admin' AND ativo = 1", [$u])) throw new RuntimeException('Atendente inválido.');
                    DB::update('quotes', ['atendente_id' => $u, 'updated_at' => now()], 'id = :id', ['id' => $q['id']]);
                    if ($q['status'] === 'novo') Central::mudar($q, 'em_atendimento');
                    Central::historico((int)$q['id'], 'Atendente: ' . DB::value('SELECT nome FROM users WHERE id = ?', [$u]));
                    break;
                case 'dados':
                    DB::update('quotes', ['uf' => mb_strtoupper(mb_substr(trim((string)input('uf')), 0, 2)) ?: null, 'cidade' => mb_substr(trim((string)input('cidade')), 0, 100) ?: null, 'bairro' => mb_substr(trim((string)input('bairro')), 0, 100) ?: null, 'pedido' => mb_substr(trim((string)input('pedido')), 0, 3000) ?: null,
                        'nota_interna' => mb_substr(trim((string)input('nota_interna')), 0, 3000) ?: null, 'updated_at' => now()], 'id = :id', ['id' => $q['id']]);
                    flash('ok', 'Dados salvos.');
                    break;
                case 'item': $edita(); Central::addItem($q, (string)input('descricao'), null, null, (int)input('quantidade', 1)); if ($q['status'] === 'novo') Central::mudar($q, 'em_atendimento'); $anc = '#itens'; break;
                case 'tirar': $edita(); $i = $item(); if ($i['grupo']) DB::run("UPDATE referrals SET status = 'cancelado', motivo = 'Item retirado' WHERE grupo = ? AND status IN ('novo','enviado','respondido')", [$i['grupo']]); DB::run('DELETE FROM quote_items WHERE id = ?', [$i['id']]); $anc = '#itens'; break;
                case 'cotar':
                    $r = Central::cotar($q, $i = $item(), array_map('intval', (array)($_POST['clinicas'] ?? [])));
                    foreach ($r['avisos'] as $x) flash('warn', $x);
                    flash($r['enviadas'] ? 'ok' : 'erro', $r['enviadas'] ? 'Proposta pedida a ' . $r['enviadas'] . ' clínica(s).' : 'Escolha pelo menos uma clínica.'); $anc = '#item-' . $i['id']; break;
                case 'escolher': $i = $item(); Central::escolher($q, $i, (string)input('opcao')); $anc = '#item-' . $i['id']; break;
                case 'enviar': Central::enviar($q, (string)input('valido_ate'), (string)input('mensagem')); flash('ok', 'Orçamento pronto. Envie o link pelo WhatsApp no botão abaixo.'); $anc = '#enviar'; break;
                case 'situacao': Central::mudar($q, (string)input('status'), trim((string)input('motivo'))); break;
                case 'arquivo': $n = Documentos::receber((int)$q['id'], 'arquivos'); if ($n) Central::historico((int)$q['id'], "$n arquivo(s) recebido(s)"); $anc = '#arquivos'; break;
                case 'apagar_arquivo': $f = DB::one('SELECT * FROM quote_files WHERE id = ? AND quote_id = ?', [(int)input('arquivo_id'), $q['id']]) ?? abort(404); Documentos::apagar($f); Central::historico((int)$q['id'], 'Arquivo apagado'); $anc = '#arquivos'; break;
            }
        } catch (RuntimeException $e) { flash('erro', $e->getMessage()); }
        redirect('admin/orcamentos/' . $q['id'] . $anc);
    }

    public function file(string $id, string $fid): void
    {
        $q = $this->q($id);
        Documentos::entregar(DB::one('SELECT * FROM quote_files WHERE id = ? AND quote_id = ?', [(int)$fid, $q['id']]) ?? abort(404));
    }

    /* ---------- Cliente ---------- */

    /** O link abre para quem o recebeu; valores, aprovação e arquivos só para o cliente dono, com login. */
    private function meu(string $token, bool $exige): array
    {
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        Security::throttle('proposta', 120, 600, 600);
        $q = Central::porToken($token) ?? abort(404, 'Orçamento não encontrado.');
        if ($exige) Auth::requireRole('cliente');
        $u = Auth::role() === 'cliente' ? Auth::user() : null;
        if ($u && $q['user_id'] === null) {
            // Primeiro cliente que entra pelo link fica como dono; os próximos não veem nada
            if (DB::run('UPDATE quotes SET user_id = ? WHERE id = ? AND user_id IS NULL', [$u['id'], $q['id']])->rowCount()) {
                DB::run('UPDATE contacts SET user_id = ? WHERE id = ? AND user_id IS NULL', [$u['id'], $q['contact_id']]);
                Central::historico((int)$q['id'], 'Cliente entrou com a conta');
            }
            $q = Central::find((int)$q['id']);
        }
        if ($u && (int)$q['user_id'] !== (int)$u['id']) { Security::audit('orcamento.outra_conta', 'quote', (int)$q['id']); abort(403, 'Este orçamento está ligado a outra conta.'); }
        return [$q, $u];
    }

    public function client(string $token): void
    {
        [$q, $u] = $this->meu($token, false);
        if ($u && Central::vencido($q) && in_array($q['status'], ['enviado', 'aguardando_resposta', 'aprovado'], true)) { Central::expirar(); $q = Central::find((int)$q['id']); }
        if ($u && $q['status'] === 'enviado') { Central::mudar($q, 'aguardando_resposta'); $q = Central::find((int)$q['id']); }
        $pronto = $u && in_array($q['status'], ['enviado', 'aguardando_resposta', 'aprovado', 'aguardando_pagamento', 'pago', 'expirado'], true) && $q['enviado_em'];
        $itens = Central::itens((int)$q['id']);
        // Sem login, o valor nem chega à página
        if (!$pronto) foreach ($itens as &$i) { $i = array_intersect_key($i, array_flip(['id', 'descricao', 'quantidade'])) + ['preco' => null, 'preco_cheio' => null, 'clinica' => null]; }
        unset($i);
        view('public/proposal', ['q' => $q, 'u' => $u, 'itens' => $itens, 'pronto' => $pronto, 'arquivos' => $u ? Central::arquivos((int)$q['id']) : [], 'pedidos' => $u ? Central::pedidos((int)$q['id']) : [], 'title' => 'Seu orçamento']);
    }

    public function approve(string $token): void
    {
        [$q, $u] = $this->meu($token, true);
        Security::throttle('proposta-aprovar', 15, 3600, 900);
        try {
            if (input('acao') === 'recusar') {
                if (!in_array($q['status'], ['enviado', 'aguardando_resposta'], true)) throw new RuntimeException('Este orçamento não pode mais ser recusado.');
                Central::mudar($q, 'cancelado', 'Cliente não quis: ' . mb_substr(trim((string)input('motivo')), 0, 150));
                if ($q['atendente_id']) notify((int)$q['atendente_id'], null, 'Orçamento ' . $q['codigo'] . ' recusado pelo cliente.', 'admin/orcamentos/' . $q['id'], 'orcamento');
                flash('ok', 'Tudo bem. Se mudar de ideia, fale com a gente.');
                redirect('proposta/' . $token);
            }
            if (input('total_visto') !== null && abs((float)input('total_visto') - Central::total(Central::itens((int)$q['id']))) > 0.004) throw new RuntimeException('O orçamento mudou enquanto você lia. Confira de novo.');
            if (!valid_cpf((string)$u['cpf'])) $u = AuthController::gravarCpf($u, (string)input('cpf'));
            foreach (Central::itens((int)$q['id']) as $i) if ($i['aviso'] && !input('ciente')) throw new RuntimeException('Confirme que leu os avisos dos procedimentos.');
            $compra = Central::aprovar($q, $u);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
            redirect('proposta/' . $token);
        }
        redirect('compra/' . $compra);
    }

    public function clientUpload(string $token): void
    {
        [$q] = $this->meu($token, true);
        Security::throttle('proposta-arquivo', 20, 3600, 900);
        try {
            if (!in_array($q['status'], Central::EDITAVEIS, true)) throw new RuntimeException('Este orçamento não recebe mais arquivos.');
            if (!input('aceite_docs')) throw new RuntimeException('Autorize o uso do documento para fazermos o orçamento.');
            $n = Documentos::receber((int)$q['id'], 'arquivos');
            if (!$n) throw new RuntimeException('Escolha o arquivo.');
            Central::historico((int)$q['id'], "Cliente enviou $n arquivo(s)");
            $q['atendente_id'] ? notify((int)$q['atendente_id'], null, 'Arquivo novo no orçamento ' . $q['codigo'], 'admin/orcamentos/' . $q['id'], 'orcamento') : null;
            flash('ok', 'Recebido com segurança. Só a nossa equipe de atendimento abre.');
        } catch (RuntimeException $e) { flash('erro', $e->getMessage()); }
        redirect('proposta/' . $token);
    }

    public function clientFile(string $token, string $fid): void
    {
        [$q] = $this->meu($token, true);
        $f = DB::one('SELECT * FROM quote_files WHERE id = ? AND quote_id = ?', [(int)$fid, $q['id']]) ?? abort(404);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { Documentos::apagar($f); Central::historico((int)$q['id'], 'Cliente apagou um arquivo'); flash('ok', 'Arquivo apagado.'); redirect('proposta/' . $token); }
        Documentos::entregar($f);
    }

    public function mine(): void
    {
        $u = Auth::requireRole('cliente');
        view('customer/quotes', ['list' => DB::all(Central::SELECT . ' WHERE q.user_id = ? ORDER BY q.id DESC', [$u['id']]), 'ref' => DB::all('SELECT r.grupo, r.servico, MIN(r.created_at) AS created_at, COUNT(r.valor) AS respostas FROM referrals r JOIN contacts c ON c.id = r.contact_id WHERE c.user_id = ? AND r.quote_id IS NULL GROUP BY r.grupo, r.servico ORDER BY created_at DESC LIMIT 50', [$u['id']]), 'title' => 'Meus orçamentos']);
    }
}
