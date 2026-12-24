<?php
declare(strict_types=1);

final class AdminController
{
    public function __construct()
    {
        Auth::requireRole('admin');
        Conciliacao::auto();
    }

    public function dashboard(): void
    {
        $mes = date('Y-m-01 00:00:00');
        $k = DB::one("SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS gmv, COALESCE(SUM(commission_value),0) AS receita
                      FROM orders WHERE paid_at >= ? AND status NOT IN ('cancelado','estornado')", [$mes]);
        $pend = DB::all("SELECT * FROM clinics WHERE status = 'pendente' ORDER BY id");
        $ultimos = DB::all('SELECT o.*, c.nome AS clinica, u.nome AS paciente FROM orders o JOIN clinics c ON c.id = o.clinic_id JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 10');
        $totais = [
            'clinicas' => (int)DB::value("SELECT COUNT(*) FROM clinics WHERE status = 'ativa'"),
            'pacientes' => (int)DB::value("SELECT COUNT(*) FROM users WHERE role = 'cliente'"),
            'ofertas' => (int)DB::value('SELECT COUNT(*) FROM offers WHERE ativo = 1'),
            'parados' => (int)DB::value("SELECT COUNT(*) FROM orders WHERE status = 'pago' AND paid_at < ?", [date('Y-m-d H:i:s', strtotime('-24 hours'))]),
        ];
        $porDia = DB::all('SELECT ' . DB::dateOf('paid_at') . " AS dia, SUM(total) AS gmv, SUM(commission_value) AS receita FROM orders
                          WHERE paid_at >= ? AND status NOT IN ('cancelado','estornado') GROUP BY dia ORDER BY dia", [date('Y-m-d', strtotime('-29 days'))]);
        $novosServicos = DB::all('SELECT ca.*, cl.nome AS clinica FROM categories ca LEFT JOIN clinics cl ON cl.id = ca.criada_por_clinic_id
                                  WHERE ca.criada_por_clinic_id IS NOT NULL AND ca.created_at > ? ORDER BY ca.id DESC', [date('Y-m-d H:i:s', strtotime('-14 days'))]);
        view('admin/dashboard', compact('k', 'pend', 'ultimos', 'totais', 'porDia', 'novosServicos') + ['title' => 'Visão geral'], 'panel');
    }

    /* ---------------- Clínicas ---------------- */

    public function clinics(): void
    {
        $st = $_GET['status'] ?? '';
        $q = trim((string)($_GET['q'] ?? ''));
        $where = '1=1'; $p = [];
        if ($st) { $where .= ' AND c.status = ?'; $p[] = $st; }
        if ($q) { $where .= ' AND (c.nome LIKE ? OR c.cnpj LIKE ? OR c.bairro LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
        $list = DB::all("SELECT c.*, (SELECT COUNT(*) FROM offers o WHERE o.clinic_id = c.id AND o.ativo = 1) AS ofertas,
                                (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.clinic_id = c.id AND o.paid_at IS NOT NULL AND o.status NOT IN ('cancelado','estornado')) AS vendido
                         FROM clinics c WHERE $where ORDER BY c.status = 'pendente' DESC, c.nome", $p);
        view('admin/clinics', ['list' => $list, 'st' => $st, 'q' => $q, 'title' => 'Clínicas'], 'panel');
    }

    public function clinic(string $id): void
    {
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$id]);
        if (!$c) abort(404);
        $owner = DB::one('SELECT * FROM users WHERE id = ?', [$c['user_id']]);
        $ofertas = DB::all('SELECT o.*, ca.nome AS categoria FROM offers o JOIN categories ca ON ca.id = o.category_id WHERE o.clinic_id = ? ORDER BY o.titulo', [$c['id']]);
        view('admin/clinic', ['c' => $c, 'owner' => $owner, 'ofertas' => $ofertas, 'servicos' => Catalog::clinicServices((int)$c['id']),
            'fotos' => Catalog::photos((int)$c['id'], true), 'title' => $c['nome']], 'panel');
    }

    public function clinicSave(string $id): void
    {
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$id]);
        if (!$c) abort(404);
        $acao = (string)input('acao');
        if ($acao === 'aprovar') {
            DB::update('clinics', ['status' => 'ativa', 'aprovada_em' => $c['aprovada_em'] ?: now(), 'motivo_status' => null, 'suspensa_por_debito' => 0], 'id = :id', ['id' => $c['id']]);
            notify(null, (int)$c['id'], 'Sua clínica foi aprovada! Os procedimentos já podem aparecer na vitrine.', 'painel', 'conta');
            Security::audit('clinica.aprovar', 'clinic', (int)$c['id']);
            flash('ok', 'Clínica aprovada.');
        } elseif ($acao === 'suspender') {
            DB::update('clinics', ['status' => 'suspensa', 'suspensa_por_debito' => 0, 'motivo_status' => mb_substr(trim((string)input('motivo')), 0, 250)], 'id = :id', ['id' => $c['id']]);
            notify(null, (int)$c['id'], 'Sua clínica foi suspensa. Motivo: ' . mb_substr(trim((string)input('motivo')), 0, 150), 'painel', 'conta');
            Security::audit('clinica.suspender', 'clinic', (int)$c['id'], ['motivo' => input('motivo')]);
            flash('ok', 'Clínica suspensa.');
        } elseif ($acao === 'comissao') {
            $v = trim((string)input('commission_pct'));
            $novo = $v === '' ? null : max(0, min(50, parse_money($v)));
            $msg = Commission::schedule('clinica', (int)$c['id'], $novo, (string)input('vigencia', date('Y-m-d')), trim((string)input('motivo')));
            Security::audit('comissao.clinica', 'clinic', (int)$c['id'], ['novo' => $novo]);
            flash('ok', $msg ? 'Comissão alterada e clínica avisada: ' . $msg : 'Nada mudou.');
        } elseif ($acao === 'recebimento') {
            DB::update('clinics', ['cielo_subordinate_id' => trim((string)input('cielo_subordinate_id')) ?: null,
                'asaas_wallet_id' => trim((string)input('asaas_wallet_id')) ?: null], 'id = :id', ['id' => $c['id']]);
            Security::audit('clinica.recebimento', 'clinic', (int)$c['id']);
            flash('ok', 'Dados de recebimento atualizados.');
        } elseif ($acao === 'ciclo') {
            $ciclo = Periodo::tipo((string)input('fechamento_ciclo'));
            DB::update('clinics', ['fechamento_ciclo' => $ciclo], 'id = :id', ['id' => $c['id']]);
            notify(null, (int)$c['id'], 'Sua comissão passa a ter fechamento ' . mb_strtolower(Periodo::TIPOS[$ciclo]) . '.', 'painel/fechamentos', 'cobranca');
            Security::audit('clinica.ciclo', 'clinic', (int)$c['id'], ['ciclo' => $ciclo]);
            flash('ok', 'Fechamento ' . mb_strtolower(Periodo::TIPOS[$ciclo]) . ' salvo.');
        } elseif ($acao === 'inadimplente') {
            Fechamento::markDebtor((int)$c['id']);
            Security::audit('clinica.inadimplente', 'clinic', (int)$c['id'], ['origem' => 'admin']);
            flash('ok', 'Clínica marcada como inadimplente. Ela não recebe novos clientes.');
        } elseif ($acao === 'em_dia') {
            if (DB::value("SELECT COUNT(*) FROM closings WHERE clinic_id = ? AND status <> 'pago' AND vencimento < ?", [$c['id'], date('Y-m-d')])) {
                flash('erro', 'Há comissão vencida. Dê a baixa ou mude o vencimento em Receber das clínicas.');
            } else {
                Fechamento::release((int)$c['id']);
                Security::audit('clinica.em_dia', 'clinic', (int)$c['id']);
                flash('ok', 'Clínica em dia de novo.');
            }
        } elseif ($acao === 'destaque') {
            $ofId = (int)input('offer_id');
            $dias = (int)input('dias');
            DB::update('offers', ['destaque_ate' => $dias > 0 ? date('Y-m-d H:i:s', strtotime("+$dias days")) : null], 'id = :id AND clinic_id = :c', ['id' => $ofId, 'c' => $c['id']]);
            flash('ok', $dias > 0 ? "Oferta em destaque por $dias dias." : 'Destaque removido.');
        }
        redirect('admin/clinicas/' . $c['id']);
    }

    /* ---------------- Pedidos ---------------- */

    public function orders(): void
    {
        $st = $_GET['status'] ?? '';
        $q = trim((string)($_GET['q'] ?? ''));
        $where = '1=1'; $p = [];
        if ($st) { $where .= ' AND o.status = ?'; $p[] = $st; }
        if ($q) { $where .= ' AND (o.codigo LIKE ? OR u.nome LIKE ? OR c.nome LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
        $list = DB::all("SELECT o.*, c.nome AS clinica, u.nome AS paciente FROM orders o JOIN clinics c ON c.id = o.clinic_id JOIN users u ON u.id = o.user_id
                         WHERE $where ORDER BY o.id DESC LIMIT 200", $p);
        view('admin/orders', ['list' => $list, 'st' => $st, 'q' => $q, 'title' => 'Pedidos'], 'panel');
    }

    public function order(string $id): void
    {
        $o = Orders::find((int)$id);
        if (!$o) abort(404);
        view('admin/order', ['o' => $o, 'vouchers' => Vouchers::doPedido((int)$o['id']), 'items' => Orders::items((int)$o['id']),
            'clinic' => DB::one('SELECT * FROM clinics WHERE id = ?', [$o['clinic_id']]),
            'pac' => DB::one('SELECT * FROM users WHERE id = ?', [$o['user_id']]),
            'msgs' => DB::all('SELECT * FROM messages WHERE order_id = ? ORDER BY id', [$o['id']]),
            'eventos' => DB::all('SELECT * FROM payment_events WHERE order_id = ? ORDER BY id DESC', [$o['id']]),
            'title' => 'Pedido ' . $o['codigo']], 'panel');
    }

    public function orderCancel(string $id): void
    {
        $o = Orders::find((int)$id);
        if (!$o) abort(404);
        try {
            $st = Orders::cancel($o, (string)input('motivo', 'Cancelado pela administração'), 'admin');
            Security::audit('pedido.cancelar', 'order', (int)$o['id'], ['resultado' => $st]);
            flash('ok', 'Pedido ' . ($st === 'estornado' ? 'cancelado e estornado.' : 'cancelado. Se havia pagamento, confira o estorno no painel do gateway.'));
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('admin/pedidos/' . $o['id']);
    }

    /** O dinheiro foi devolvido à mão no painel do gateway. */
    public function orderMarkRefunded(string $id): void
    {
        $o = Orders::find((int)$id);
        if (!$o || $o['status'] !== 'cancelado' || !$o['paid_at']) abort(404);
        Orders::markRefunded((int)$o['id'], 'devolvido manualmente');
        Security::audit('pedido.estorno_manual', 'order', (int)$o['id']);
        flash('ok', 'Devolução registrada.');
        redirect('admin/pedidos/' . $o['id']);
    }

    /** Para quando o webhook falhou e o pagamento foi conferido manualmente no gateway. */
    public function orderMarkPaid(string $id): void
    {
        $o = Orders::find((int)$id);
        if (!$o) abort(404);
        $r = Orders::markPaid((int)$o['id'], null, 'MANUAL_ADMIN');
        Security::audit('pedido.marcar_pago', 'order', (int)$o['id']);
        flash('ok', 'Resultado: ' . $r);
        redirect('admin/pedidos/' . $o['id']);
    }

    /* ---------------- Serviços (categorias) e especialidades ---------------- */

    public function categories(): void
    {
        $cats = DB::all('SELECT ca.*, cl.nome AS clinica_criadora, (SELECT COUNT(*) FROM offers o WHERE o.category_id = ca.id AND o.ativo = 1) AS ofertas
                         FROM categories ca LEFT JOIN clinics cl ON cl.id = ca.criada_por_clinic_id ORDER BY ca.ordem, ca.nome');
        $esps = DB::all('SELECT * FROM specialties ORDER BY nome');
        view('admin/categories', ['cats' => $cats, 'esps' => $esps, 'padrao' => (float)setting('comissao_padrao', 15), 'title' => 'Serviços'], 'panel');
    }

    public function categorySave(): void
    {
        $id = (int)input('id');
        $d = ['nome' => trim((string)input('nome')), 'icone' => preg_replace('/[^a-z]/', '', (string)input('icone')) ?: 'tag',
            'descricao' => trim((string)input('descricao')) ?: null, 'ordem' => (int)input('ordem'), 'ativo' => input('ativo') ? 1 : 0];
        if (mb_strlen($d['nome']) < 3) { flash('erro', 'Nome inválido.'); redirect('admin/categorias'); }
        $v = trim((string)input('commission_pct'));
        $novoPct = $v === '' ? null : max(0, min(50, parse_money($v)));
        if ($id) {
            $cat = DB::one('SELECT * FROM categories WHERE id = ?', [$id]);
            DB::update('categories', $d, 'id = :id', ['id' => $id]);
            $msg = Commission::schedule('categoria', $id, $novoPct, (string)input('vigencia', date('Y-m-d')), trim((string)input('motivo')));
            if ($msg) flash('ok', 'Clínicas avisadas: ' . $msg);
        } else {
            $d['slug'] = slugify($d['nome']);
            if (DB::value('SELECT COUNT(*) FROM categories WHERE slug = ?', [$d['slug']])) { flash('erro', 'Já existe um serviço com esse nome.'); redirect('admin/categorias'); }
            DB::insert('categories', $d + ['commission_pct' => $novoPct, 'created_at' => now()]);
        }
        Security::audit('categoria.salvar', 'category', $id ?: null, $d);
        flash('ok', 'Serviço salvo.');
        redirect('admin/categorias');
    }

    public function specialtySave(): void
    {
        $nome = trim((string)input('nome'));
        if ($id = (int)input('id')) {
            DB::update('specialties', ['ativo' => input('ativo') ? 1 : 0], 'id = :id', ['id' => $id]);
        } elseif (mb_strlen($nome) >= 3 && !DB::value('SELECT COUNT(*) FROM specialties WHERE slug = ?', [slugify($nome)])) {
            DB::insert('specialties', ['nome' => $nome, 'slug' => slugify($nome), 'ativo' => 1]);
        }
        flash('ok', 'Especialidades atualizadas.');
        redirect('admin/categorias#especialidades');
    }

    /* ---------------- Comissões ---------------- */

    public function commissions(): void
    {
        view('admin/commissions', [
            'padrao' => (float)setting('comissao_padrao', 15),
            'hist' => DB::all('SELECT ch.*, u.nome AS admin FROM commission_changes ch LEFT JOIN users u ON u.id = ch.admin_id ORDER BY ch.id DESC LIMIT 100'),
            'negociadas' => DB::all('SELECT id, nome, commission_pct FROM clinics WHERE commission_pct IS NOT NULL ORDER BY nome'),
            'title' => 'Comissões',
        ], 'panel');
    }

    public function commissionSave(): void
    {
        $novo = max(0, min(50, parse_money(input('comissao_padrao'))));
        $msg = Commission::schedule('padrao', null, $novo, (string)input('vigencia', date('Y-m-d')), trim((string)input('motivo')));
        Security::audit('comissao.padrao', 'setting', null, ['novo' => $novo, 'vigencia' => input('vigencia')]);
        flash('ok', $msg ? 'Mudança registrada e clínicas avisadas: ' . $msg : 'A comissão já é essa.');
        redirect('admin/comissoes');
    }

    /* ---------------- Avaliações (moderação) ---------------- */

    public function reviews(): void
    {
        $list = DB::all('SELECT r.*, u.nome, c.nome AS clinica, o.codigo FROM reviews r JOIN users u ON u.id = r.user_id
                         JOIN clinics c ON c.id = r.clinic_id JOIN orders o ON o.id = r.order_id ORDER BY r.id DESC LIMIT 200');
        view('admin/reviews', ['list' => $list, 'title' => 'Avaliações'], 'panel');
    }

    public function reviewModerate(string $id): void
    {
        $r = DB::one('SELECT * FROM reviews WHERE id = ?', [(int)$id]);
        if (!$r) abort(404);
        $m = Reviews::motivos()[(string)input('motivo')] ?? null;
        if (!$r['oculta'] && !$m) { flash('erro', 'Escolha o motivo. Crítica ou nota baixa não é motivo para esconder uma avaliação.'); redirect('admin/avaliacoes'); }
        DB::update('reviews', ['oculta' => $r['oculta'] ? 0 : 1, 'motivo_oculta' => $r['oculta'] ? null : $m], 'id = :id', ['id' => $r['id']]);
        Reviews::recalc((int)$r['clinic_id']);
        Security::audit($r['oculta'] ? 'avaliacao.mostrar' : 'avaliacao.ocultar', 'review', (int)$r['id'], ['motivo' => $m, 'nota' => $r['nota']]);
        flash('ok', $r['oculta'] ? 'Avaliação visível de novo.' : 'Avaliação ocultada. Motivo registrado: ' . $m . '.');
        redirect('admin/avaliacoes');
    }

    /* ---------------- Cupons ---------------- */

    public function coupons(): void
    {
        view('admin/coupons', ['list' => DB::all('SELECT cp.*, c.nome AS clinica FROM coupons cp LEFT JOIN clinics c ON c.id = cp.clinic_id ORDER BY cp.id DESC'),
            'clinicas' => DB::all("SELECT id, nome FROM clinics WHERE status = 'ativa' ORDER BY nome"), 'title' => 'Cupons'], 'panel');
    }

    public function couponSave(): void
    {
        if ($id = (int)input('toggle')) {
            DB::run('UPDATE coupons SET ativo = 1 - ativo WHERE id = ?', [$id]);
            redirect('admin/cupons');
        }
        $codigo = mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)input('codigo')));
        $valor = parse_money(input('valor'));
        $tipo = input('tipo') === 'valor' ? 'valor' : 'pct';
        if (strlen($codigo) < 4 || $valor <= 0 || ($tipo === 'pct' && $valor > 100)) { flash('erro', 'Confira o código (4+ letras) e o valor.'); redirect('admin/cupons'); }
        if (DB::value('SELECT COUNT(*) FROM coupons WHERE codigo = ?', [$codigo])) { flash('erro', 'Esse código já existe.'); redirect('admin/cupons'); }
        DB::insert('coupons', [
            'codigo' => $codigo, 'descricao' => trim((string)input('descricao')) ?: null, 'tipo' => $tipo, 'valor' => $valor,
            'minimo' => parse_money(input('minimo')), 'custeado_por' => input('custeado_por') === 'clinica' ? 'clinica' : 'plataforma',
            'clinic_id' => (int)input('clinic_id') ?: null, 'primeira_compra' => input('primeira_compra') ? 1 : 0,
            'valido_ate' => input('valido_ate') ? input('valido_ate') . ' 23:59:59' : null, 'usos_max' => (int)input('usos_max') ?: null,
            'ativo' => 1, 'created_at' => now(),
        ]);
        Security::audit('cupom.criar', 'coupon', null, ['codigo' => $codigo]);
        flash('ok', 'Cupom criado.');
        redirect('admin/cupons');
    }

    /* ---------------- Usuários ---------------- */

    public function users(): void
    {
        $q = trim((string)($_GET['q'] ?? ''));
        $role = $_GET['role'] ?? '';
        $where = '1=1'; $p = [];
        if ($q) { $where .= ' AND (nome LIKE ? OR email LIKE ? OR cpf LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
        if ($role) { $where .= ' AND role = ?'; $p[] = $role; }
        view('admin/users', ['list' => DB::all("SELECT * FROM users WHERE $where ORDER BY id DESC LIMIT 200", $p), 'q' => $q, 'role' => $role, 'title' => 'Usuários'], 'panel');
    }

    public function userSave(string $id): void
    {
        $u = DB::one('SELECT * FROM users WHERE id = ?', [(int)$id]);
        if (!$u || (int)$u['id'] === Auth::id()) { flash('erro', 'Ação não permitida.'); redirect('admin/usuarios'); }
        if (input('acao') === 'alternar') {
            DB::update('users', ['ativo' => $u['ativo'] ? 0 : 1], 'id = :id', ['id' => $u['id']]);
            Security::audit($u['ativo'] ? 'usuario.bloquear' : 'usuario.desbloquear', 'user', (int)$u['id']);
            flash('ok', $u['ativo'] ? 'Usuário bloqueado.' : 'Usuário liberado.');
        } elseif (input('acao') === '2fa') {
            DB::update('users', ['totp_secret' => null, 'totp_ativo' => 0], 'id = :id', ['id' => $u['id']]);
            Security::audit('usuario.2fa_reset', 'user', (int)$u['id']);
            flash('ok', 'Verificação em duas etapas de ' . $u['email'] . ' removida. Peça para ativar de novo.');
        } elseif (input('acao') === 'senha') {
            $nova = rtrim(strtr(base64_encode(random_bytes(9)), '+/', 'Kx'), '=');
            DB::update('users', ['password_hash' => password_hash($nova, PASSWORD_DEFAULT), 'falhas_login' => 0, 'bloqueado_ate' => null], 'id = :id', ['id' => $u['id']]);
            Security::audit('usuario.nova_senha', 'user', (int)$u['id']);
            flash('ok', 'Senha temporária de ' . $u['email'] . ': ' . $nova . ' — passe para a pessoa por um canal seguro e peça para trocar.');
        }
        redirect('admin/usuarios');
    }

    /* ---------------- Configurações ---------------- */

    public function settings(): void
    {
        view('admin/settings', ['title' => 'Pagamentos e ajustes', 'admin' => Auth::user()], 'panel');
    }

    public function settingsSave(): void
    {
        $texto = ['contato_whatsapp', 'contato_email', 'cidade_padrao', 'uf_padrao', 'mp_client_id', 'mp_public_key', 'cielo_merchant_id'];
        foreach ($texto as $k) set_setting($k, trim((string)input($k)));
        // Segredos: só sobrescreve se algo foi digitado; ficam criptografados no banco
        foreach (['asaas_api_key', 'mp_client_secret', 'mp_webhook_secret', 'cielo_client_secret'] as $k) {
            $v = trim((string)input($k));
            if ($v !== '') set_setting($k, encrypt_secret($v));
        }
        set_setting('modo_demo', input('modo_demo') ? '1' : '0');
        set_setting('ambiente_pagamento', input('ambiente_pagamento') === 'producao' ? 'producao' : 'sandbox');
        $g = array_intersect((array)($_POST['gateways'] ?? []), ['asaas', 'mercadopago', 'cielo']);
        set_setting('gateways_ativos', implode(',', $g));
        set_setting('pedido_expira_horas', (string)max(1, min(168, (int)input('pedido_expira_horas', 48))));
        set_setting('admin_2fa_obrigatorio', input('admin_2fa_obrigatorio') ? '1' : '0');
        if (input('novo_token_asaas')) set_setting('asaas_webhook_token', bin2hex(random_bytes(16)));
        Security::audit('config.salvar', 'setting');
        flash('ok', 'Configurações salvas.');
        redirect('admin/configuracoes');
    }

    public function events(): void
    {
        view('admin/events', ['list' => DB::all('SELECT * FROM payment_events ORDER BY id DESC LIMIT 200'),
            'audit' => DB::all('SELECT a.*, u.email FROM audit_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 200'),
            'title' => 'Avisos e auditoria'], 'panel');
    }
}
