<?php
declare(strict_types=1);

/** Clube de Benefícios, atendimento ao cliente, moderação de conteúdo e indicadores. */
final class ClubController
{
    /* ---------- Clube: público ---------- */

    public function index(): void
    {
        view('public/club', ['list' => Clube::publicadas(), 'title' => 'Clube de Benefícios e Premiações']);
    }

    private function publicada(string $id): array
    {
        $k = Clube::find((int)$id);
        if (!$k || $k['status'] === 'rascunho' || Clube::pendencias($k)) abort(404, 'Campanha não encontrada.');
        return $k;
    }

    public function show(string $id): void
    {
        $k = $this->publicada($id);
        $u = Auth::role() === 'cliente' ? Auth::user() : null;
        view('public/club_show', ['k' => $k, 'clinica' => $k['clinic_id'] ? DB::value('SELECT nome FROM clinics WHERE id = ?', [$k['clinic_id']]) : null, 'contemplados' => Clube::contemplados($k),
            'part' => $u ? DB::one('SELECT * FROM club_participants WHERE club_id = ? AND user_id = ?', [$k['id'], $u['id']]) : null, 'elegivel' => $u && Clube::elegivel($k, (int)$u['id']), 'title' => $k['nome']]);
    }

    public function join(string $id): void
    {
        $k = $this->publicada($id);
        $u = Auth::requireRole('cliente');
        try {
            if (!input('aceite')) throw new RuntimeException('Leia e aceite o regulamento para participar.');
            Clube::participar($k, (int)$u['id'], (bool)input('divulga_nome'));
            flash('ok', 'Participação registrada.');
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('clube/' . $k['id']);
    }

    /* ---------- Clube: administrador ---------- */

    public function admin(): void
    {
        Auth::requireRole('admin');
        view('admin/club', ['list' => DB::all('SELECT k.*, (SELECT COUNT(*) FROM club_participants p WHERE p.club_id = k.id) AS participantes, (SELECT COUNT(*) FROM club_awards a WHERE a.club_id = k.id) AS premiados FROM club_campaigns k ORDER BY k.id DESC'),
            'premios' => DB::all('SELECT a.*, u.nome, k.nome AS campanha FROM club_awards a JOIN users u ON u.id = a.user_id JOIN club_campaigns k ON k.id = a.club_id ORDER BY a.id DESC LIMIT 100'), 'title' => 'Clube de Benefícios'], 'panel');
    }

    public function adminShow(string $id): void
    {
        Auth::requireRole('admin');
        $k = $id === 'nova' ? null : Clube::find((int)$id);
        if ($id !== 'nova' && !$k) abort(404);
        view('admin/club_edit', ['k' => $k, 'pend' => $k ? Clube::pendencias($k) : [], 'part' => $k ? Clube::participantes($k) : [], 'clinicas' => DB::all("SELECT id, nome FROM clinics WHERE status = 'ativa' ORDER BY nome"), 'title' => $k['nome'] ?? 'Nova campanha do clube'], 'panel');
    }

    public function adminSave(): void
    {
        Auth::requireRole('admin');
        $k = input('id') ? Clube::find((int)input('id')) : null;
        if (input('id') && !$k) abort(404);
        $volta = 'admin/clube/' . ($k['id'] ?? 'nova');
        $t = fn($c, $n) => mb_substr(trim((string)input($c)), 0, $n);
        $data = fn($c) => ($x = strtotime((string)input($c))) ? date('Y-m-d', $x) : '';
        $d = ['nome' => $t('nome', 120), 'descricao' => $t('descricao', 3000) ?: null, 'brindes' => $t('brindes', 2000), 'quantidade' => max(1, (int)input('quantidade')), 'inicio' => $data('inicio'), 'fim' => $data('fim'), 'apuracao' => $data('apuracao'),
            'regulamento' => $t('regulamento', 20000), 'modalidade' => input('modalidade') === 'promocional' ? 'promocional' : 'beneficio', 'min_atendimentos' => max(1, (int)input('min_atendimentos', 1)), 'min_valor' => max(0, parse_money(input('min_valor'))),
            'clinic_id' => (int)input('clinic_id') ?: null, 'autorizacao' => $t('autorizacao', 120) ?: null, 'divulgar' => input('divulgar') ? 1 : 0];
        try {
            if (mb_strlen($d['nome']) < 5 || $d['brindes'] === '') throw new RuntimeException('Informe o nome e os brindes.');
            if (!$d['inicio'] || !$d['fim'] || $d['fim'] < $d['inicio']) throw new RuntimeException('Confira o período.');
            if (!$d['apuracao'] || $d['apuracao'] < $d['fim'] && $d['modalidade'] === 'promocional') throw new RuntimeException('A data da apuração precisa ser igual ou depois do fim do período.');
            // Benefício "para quem cumpre a regra" não pode esconder um sorteio
            if ($d['modalidade'] === 'beneficio' && preg_match('/\b(sorte(io|ios|ar|ado|ados|ada)|concurso|rifa|vale.brinde)\b/iu', $d['nome'] . ' ' . $d['descricao'] . ' ' . $d['brindes'])) {
                throw new RuntimeException('O texto fala em sorteio, concurso, rifa ou vale-brinde. Escolha essa modalidade: ela fica bloqueada até haver autorização e validação jurídica.');
            }
            if ($k && $k['status'] !== 'rascunho' && Clube::participantes($k)) {
                foreach (['modalidade', 'min_atendimentos', 'min_valor', 'clinic_id', 'inicio'] as $c) if ((string)$d[$c] !== (string)$k[$c] && (float)$d[$c] !== (float)$k[$c]) throw new RuntimeException('Já há participantes: a regra e o início não podem mudar. Encerre e crie outra campanha.');
            }
            if ($img = save_image_upload('imagem', 'clube', 1200)) $d['imagem'] = $img;
        } catch (RuntimeException $e) {
            keep_old();
            flash('erro', $e->getMessage());
            redirect($volta);
        }
        $d['validacao_juridica_em'] = $d['modalidade'] === 'promocional' && input('validacao_juridica') ? ($k['validacao_juridica_em'] ?? null) ?: now() : null;
        if ($k) DB::update('club_campaigns', $d, 'id = :id', ['id' => $k['id']]);
        $id = $k['id'] ?? DB::insert('club_campaigns', $d + ['created_at' => now()]);
        $novo = Clube::find((int)$id);
        if ($novo['status'] === 'publicada' && Clube::pendencias($novo)) DB::update('club_campaigns', ['status' => 'rascunho'], 'id = :id', ['id' => $id]);
        Security::audit('clube.salvar', 'club', (int)$id, ['modalidade' => $d['modalidade'], 'autorizacao' => $d['autorizacao'], 'validacao_juridica' => (bool)$d['validacao_juridica_em']]);
        flash('ok', 'Campanha do clube salva.');
        redirect('admin/clube/' . $id);
    }

    public function adminAction(string $id): void
    {
        Auth::requireRole('admin');
        $k = Clube::find((int)$id);
        if (!$k) abort(404);
        try {
            switch ((string)input('acao')) {
                case 'publicar':
                    if ($p = Clube::pendencias($k)) throw new RuntimeException('Publicação bloqueada: falta ' . implode(' e ', $p) . '.');
                    DB::update('club_campaigns', ['status' => 'publicada'], 'id = :id', ['id' => $k['id']]);
                    flash('ok', 'Campanha publicada.');
                    break;
                case 'encerrar':
                    DB::update('club_campaigns', ['status' => 'encerrada'], 'id = :id', ['id' => $k['id']]);
                    flash('ok', 'Campanha encerrada.');
                    break;
                case 'premiar':
                    Clube::premiar($k, (int)input('user_id'), trim((string)input('brinde')));
                    flash('ok', 'Brinde registrado e cliente avisado.');
                    break;
                case 'entregue':
                    DB::run('UPDATE club_awards SET entregue_em = ? WHERE id = ? AND club_id = ? AND entregue_em IS NULL', [now(), (int)input('award_id'), $k['id']]);
                    flash('ok', 'Entrega registrada.');
            }
            Security::audit('clube.' . preg_replace('/\W/', '', (string)input('acao')), 'club', (int)$k['id'], ['user_id' => input('user_id')]);
        } catch (RuntimeException $e) {
            Security::audit('clube.bloqueado', 'club', (int)$k['id'], ['motivo' => $e->getMessage()]);
            flash('erro', $e->getMessage());
        }
        redirect('admin/clube/' . $k['id']);
    }

    /* ---------- Atendimento Facilit ---------- */

    public const ASSUNTOS = ['duvida' => 'Dúvida ou negociação', 'reclamacao' => 'Reclamação', 'seguranca' => 'Segurança do paciente (urgente)'];

    public function help(): void
    {
        view('public/help', ['u' => Auth::user(), 'title' => 'Fale com o Facilit Saúde']);
    }

    public function helpSend(): void
    {
        Security::throttle('ajuda', 6, 3600, 3600);
        keep_old();
        $u = Auth::user();
        $nome = mb_substr(trim((string)input('nome')), 0, 150);
        $contato = mb_substr(trim((string)input('contato')), 0, 190);
        $texto = mb_substr(trim((string)input('texto')), 0, 3000);
        $tipo = isset(self::ASSUNTOS[input('tipo')]) ? (string)input('tipo') : 'duvida';
        if (Security::isBot() || mb_strlen($nome) < 3 || mb_strlen($texto) < 5 || (!filter_var($contato, FILTER_VALIDATE_EMAIL) && strlen(only_digits($contato)) < 10)) {
            flash('erro', 'Informe seu nome, um telefone com DDD ou e-mail e a mensagem.');
            redirect('ajuda');
        }
        $cid = (int)DB::value('SELECT id FROM clinics WHERE slug = ?', [(string)input('clinica')]) ?: null;
        $id = DB::insert('support_requests', ['user_id' => $u['id'] ?? null, 'clinic_id' => $cid, 'pedido' => mb_substr(trim((string)input('pedido')), 0, 20) ?: null, 'tipo' => $tipo, 'nome' => $nome, 'contato' => $contato, 'texto' => $texto, 'created_at' => now()]);
        foreach (DB::all("SELECT id FROM users WHERE role = 'admin' AND ativo = 1") as $a) notify((int)$a['id'], null, self::ASSUNTOS[$tipo] . ' de ' . mb_substr($nome, 0, 80), 'admin/atendimento', 'atendimento');
        if (setting('contato_email')) Mailer::send((string)setting('contato_email'), self::ASSUNTOS[$tipo] . ' — atendimento nº ' . $id, "Abra no painel: " . url('admin/atendimento'));
        unset($_SESSION['_old']);
        flash('ok', 'Mensagem enviada (atendimento nº ' . $id . '). A equipe Facilit Saúde vai responder pelo contato informado.');
        redirect('ajuda');
    }

    public function support(): void
    {
        Auth::requireRole('admin');
        view('admin/support', ['list' => DB::all("SELECT s.*, c.nome AS clinica, c.telefone AS clinica_tel FROM support_requests s LEFT JOIN clinics c ON c.id = s.clinic_id ORDER BY s.status = 'aberto' DESC, s.tipo = 'seguranca' DESC, s.id DESC LIMIT 200"), 'title' => 'Atendimento'], 'panel');
    }

    public function supportSave(string $id): void
    {
        Auth::requireRole('admin');
        $s = DB::one('SELECT * FROM support_requests WHERE id = ?', [(int)$id]);
        if (!$s) abort(404);
        $r = mb_substr(trim((string)input('resposta')), 0, 3000);
        if ($r === '') { flash('erro', 'Escreva a resposta ou o que foi resolvido.'); redirect('admin/atendimento'); }
        DB::update('support_requests', ['resposta' => $r, 'status' => 'resolvido', 'resolvido_em' => now()], 'id = :id', ['id' => $s['id']]);
        $email = filter_var($s['contato'], FILTER_VALIDATE_EMAIL) ? $s['contato'] : ($s['user_id'] ? (string)DB::value('SELECT email FROM users WHERE id = ?', [$s['user_id']]) : '');
        if ($email) Mailer::send($email, 'Resposta do atendimento nº ' . $s['id'] . ' — Facilit Saúde', "Olá, " . explode(' ', $s['nome'])[0] . "!\n\n" . $r . "\n\nEquipe Facilit Saúde");
        flash('ok', $email ? 'Resposta enviada por e-mail e registrada.' : 'Resposta registrada. Envie também pelo telefone informado.');
        redirect('admin/atendimento');
    }

    /* ---------- Moderação ---------- */

    public function moderation(): void
    {
        Auth::requireRole('admin');
        view('admin/moderation', ['list' => DB::all("SELECT m.*, c.nome AS clinica, f.legenda FROM moderation m JOIN clinics c ON c.id = m.clinic_id LEFT JOIN clinic_photos f ON m.tipo = 'foto' AND f.id = m.alvo_id WHERE m.status IN ('pendente','livre') AND (m.tipo <> 'foto' OR f.id IS NOT NULL) ORDER BY m.status = 'pendente' DESC, m.id LIMIT 100"),
            'textos' => Moderacao::varredura(), 'title' => 'Moderação'], 'panel');
    }

    public function moderationSave(): void
    {
        Auth::requireRole('admin');
        try {
            if (input('acao') === 'regra') {
                set_setting('moderar_imagens', input('moderar_imagens') ? '1' : '0');
                flash('ok', 'Regra salva.');
            } elseif (input('acao') === 'pausar') {
                $o = DB::one('SELECT id, clinic_id, titulo FROM offers WHERE id = ?', [(int)input('offer_id')]);
                if (!$o) abort(404);
                DB::update('offers', ['ativo' => 0], 'id = :id', ['id' => $o['id']]);
                notify(null, (int)$o['clinic_id'], mb_substr('Procedimento "' . $o['titulo'] . '" pausado: retire telefone, links ou redes sociais do texto e publique de novo.', 0, 250), 'painel/ofertas/' . $o['id'] . '/editar', 'conta');
                flash('ok', 'Procedimento pausado e clínica avisada.');
            } else {
                $m = DB::one('SELECT * FROM moderation WHERE id = ?', [(int)input('id')]);
                if (!$m) abort(404);
                Moderacao::decidir($m, input('acao') === 'aprovar', trim((string)input('motivo')));
                flash('ok', input('acao') === 'aprovar' ? 'Imagem publicada.' : 'Imagem recusada e clínica avisada.');
            }
            Security::audit('moderacao.' . preg_replace('/\W/', '', (string)input('acao')), 'moderation', (int)input('id') ?: null, ['motivo' => input('motivo'), 'offer_id' => input('offer_id')]);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('admin/moderacao');
    }

    /* ---------- Indicadores ---------- */

    public function indicators(): void
    {
        Auth::requireRole('admin');
        $d = fn($k, $p) => is_string($_GET[$k] ?? null) && ($t = strtotime($_GET[$k])) ? date('Y-m-d', $t) : $p;
        $de = $d('de', date('Y-m-01'));
        $ate = max($de, $d('ate', date('Y-m-d')));
        $p = [$de . ' 00:00:00', $ate . ' 23:59:59'];
        $camp = Campanhas::numeros($de, $ate);
        if (($_GET['exportar'] ?? '') === 'csv') {
            csv_out('campanhas-' . $de . '-a-' . $ate, ['Clínica', 'Campanha', 'Situação', 'Início', 'Fim', 'Visualizações', 'Cliques', 'Vendas', 'Conversão %', 'Valor vendido'],
                array_map(fn($k) => [$k['clinica'], $k['titulo'], Campanhas::STATUS[Campanhas::situacao($k)][0], date_br($k['inicio'], false), date_br($k['fim'], false), (int)$k['views'], (int)$k['cliques'], (int)$k['vendas'], round($k['conversao'], 2), (float)$k['valor']], $camp));
        }
        $agora = now();
        $v = DB::one("SELECT COUNT(*) AS emitidos, SUM(CASE WHEN status = 'utilizado' THEN 1 ELSE 0 END) AS utilizados, SUM(CASE WHEN status = 'ativo' AND valido_ate >= ? THEN 1 ELSE 0 END) AS pendentes,
            SUM(CASE WHEN status = 'ativo' AND valido_ate < ? THEN 1 ELSE 0 END) AS vencidos, SUM(CASE WHEN status IN ('cancelado','estornado') THEN 1 ELSE 0 END) AS cancelados FROM vouchers WHERE created_at BETWEEN ? AND ?", [$agora, $agora, ...$p]);
        view('admin/indicators', ['procura' => Indicadores::procura($de, $ate), 'porCidade' => Indicadores::clientesPorCidade($de, $ate), 'atend' => Indicadores::atendentes($de, $ate), 'quadro' => Indicadores::visaoGeral($de, $ate), 'de' => $de, 'ate' => $ate, 'camp' => $camp, 'v' => $v,
            'noAr' => count(array_filter(DB::all("SELECT status, inicio, fim FROM campaigns WHERE status = 'aprovada'"), fn($k) => Campanhas::situacao($k) === 'no_ar')),
            'porClinica' => DB::all('SELECT c.nome, COUNT(k.id) AS n FROM campaigns k JOIN clinics c ON c.id = k.clinic_id WHERE k.dia BETWEEN ? AND ? GROUP BY c.id, c.nome ORDER BY n DESC', [$de, $ate]),
            'aval' => DB::one('SELECT COUNT(*) AS n, AVG(nota) AS nota, AVG(nota_facilit) AS facilit FROM reviews WHERE created_at BETWEEN ? AND ?', $p),
            'satisf' => DB::all('SELECT c.nome, COUNT(r.id) AS n, AVG(r.nota) AS nota, AVG(r.recomenda) AS rec FROM reviews r JOIN clinics c ON c.id = r.clinic_id WHERE r.created_at BETWEEN ? AND ? GROUP BY c.id, c.nome ORDER BY nota DESC', $p),
            'recorrentes' => DB::all("SELECT u.nome, COUNT(*) AS n, SUM(o.total) AS valor FROM orders o JOIN users u ON u.id = o.user_id WHERE o.paid_at IS NOT NULL AND o.paid_at <= ? AND o.status NOT IN ('cancelado','estornado') GROUP BY u.id, u.nome HAVING COUNT(*) >= 2 AND MAX(o.paid_at) >= ? ORDER BY n DESC, valor DESC", [$p[1], $p[0]]),
            'clientes' => (int)DB::value("SELECT COUNT(DISTINCT user_id) FROM orders WHERE paid_at BETWEEN ? AND ? AND status NOT IN ('cancelado','estornado')", $p),
            'clube' => (int)DB::value('SELECT COUNT(DISTINCT user_id) FROM club_participants WHERE created_at BETWEEN ? AND ?', $p),
            'premios' => DB::all('SELECT a.*, u.nome, k.nome AS campanha FROM club_awards a JOIN users u ON u.id = a.user_id JOIN club_campaigns k ON k.id = a.club_id WHERE a.created_at BETWEEN ? AND ? ORDER BY a.id DESC', $p),
            'title' => 'Indicadores'], 'panel');
    }
}
