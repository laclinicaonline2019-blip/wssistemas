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
        $novosServicos = DB::all("SELECT p.nome, cl.nome AS clinica FROM procedures p LEFT JOIN clinics cl ON cl.id = p.sugerido_por_clinic_id WHERE p.status = 'pendente'
                                  UNION ALL SELECT ca.nome, cl.nome FROM categories ca LEFT JOIN clinics cl ON cl.id = ca.criada_por_clinic_id WHERE ca.situacao = 'pendente' LIMIT 12");
        $quadro = Indicadores::visaoGeral(date('Y-m-01'), date('Y-m-d'));
        view('admin/dashboard', compact('quadro', 'k', 'pend', 'ultimos', 'totais', 'porDia', 'novosServicos') + ['title' => 'Visão geral'], 'panel');
    }

    /* ---------------- Clínicas ---------------- */

    public function clinics(): void
    {
        $st = $_GET['status'] ?? '';
        $q = trim((string)($_GET['q'] ?? ''));
        $where = '1=1'; $p = [];
        if ($st) { $where .= ' AND c.status = ?'; $p[] = $st; }
        if ($q) { $where .= ' AND (c.nome LIKE ? OR c.cnpj LIKE ? OR c.bairro LIKE ? OR c.cidade LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%", "%$q%"); }
        $list = DB::all("SELECT c.*, m.nome AS matriz,
                                (SELECT COUNT(*) FROM offers o WHERE o.clinic_id = c.id AND o.ativo = 1 AND o.preco_normal IS NOT NULL) AS promocoes,
                                (SELECT COUNT(*) FROM offers o WHERE o.clinic_id = c.id AND o.ativo = 1 AND o.tipo <> 'procedimento') AS pacotes,
                                (SELECT COUNT(*) FROM campaigns k WHERE k.clinic_id = c.id AND k.status = 'aprovada' AND k.inicio <= NOW() AND k.fim >= NOW()) AS campanhas,
                                (SELECT COUNT(*) FROM orders o WHERE o.clinic_id = c.id AND o.paid_at IS NOT NULL AND o.status NOT IN ('cancelado','estornado')) AS vendas, (SELECT COUNT(*) FROM offers o WHERE o.clinic_id = c.id AND o.ativo = 1) AS ofertas,
                                (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.clinic_id = c.id AND o.paid_at IS NOT NULL AND o.status NOT IN ('cancelado','estornado')) AS vendido
                         FROM clinics c LEFT JOIN clinics m ON m.id = c.matriz_id WHERE $where ORDER BY c.status = 'pendente' DESC, COALESCE(m.nome, c.nome), c.matriz_id IS NOT NULL, c.nome", $p);
        view('admin/clinics', ['list' => $list, 'st' => $st, 'q' => $q, 'title' => 'Clínicas'], 'panel');
    }

    public function clinic(string $id): void
    {
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$id]);
        if (!$c) abort(404);
        $owner = DB::one('SELECT * FROM users WHERE id = ?', [$c['user_id']]);
        $ofertas = DB::all('SELECT o.*, ca.nome AS categoria FROM offers o JOIN categories ca ON ca.id = o.category_id WHERE o.clinic_id = ? ORDER BY o.titulo', [$c['id']]);
        $cat = is_numeric($_GET['sim_cat'] ?? null) ? (int)$_GET['sim_cat'] : null; $sim = null;
        if (isset($_GET['sim_preco']) && ($sp = parse_money($_GET['sim_preco'])) >= 1) {
            try { $sp = min($sp, 100000); $sim = Commission::simular($c, $cat, is_numeric($_GET['sim_proc'] ?? null) ? (int)$_GET['sim_proc'] : null, $sp, Commission::ler($_GET['sim_pct'] ?? '')); } catch (RuntimeException $e) { flash('erro', $e->getMessage()); }
        }
        view('admin/clinic', ['sim' => $sim, 'regras' => Commission::regrasDa((int)$c['id']), 'tabela' => Commission::tableForClinic($c), 'mudancas' => DB::all('SELECT ch.*, u.nome AS admin FROM commission_changes ch LEFT JOIN users u ON u.id = ch.admin_id WHERE ch.clinic_id = ? OR (ch.escopo = \'clinica\' AND ch.referencia_id = ?) ORDER BY ch.id DESC LIMIT 20', [$c['id'], $c['id']]),
            'cats' => Catalog::arvore(), 'procs' => DB::all('SELECT DISTINCT p.id, p.nome FROM offers o JOIN procedures p ON p.id = o.procedure_id WHERE o.clinic_id = ? ORDER BY p.nome', [$c['id']]), 'camps' => DB::all('SELECT id, titulo FROM campaigns WHERE clinic_id = ? AND fim >= NOW() ORDER BY id DESC', [$c['id']]),
            'equipe' => Clinicas::equipe((int)$c['id']), 'matriz' => $c['matriz_id'] ? DB::one('SELECT id, nome FROM clinics WHERE id = ?', [$c['matriz_id']]) : null, 'filiais' => DB::all('SELECT id, nome, cidade, bairro, status FROM clinics WHERE matriz_id = ? ORDER BY nome', [$c['id']]),
            'vendas' => DB::one("SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS total, COALESCE(SUM(clinic_value),0) AS clinica, COALESCE(SUM(commission_value),0) AS comissao FROM orders WHERE clinic_id = ? AND paid_at IS NOT NULL AND status NOT IN ('cancelado','estornado')", [$c['id']]),
            'c' => $c, 'owner' => $owner, 'ofertas' => $ofertas, 'servicos' => Catalog::clinicServices((int)$c['id']),
            'fotos' => Catalog::photos((int)$c['id'], true), 'title' => $c['nome']], 'panel');
    }

    public function clinicSave(string $id): void
    {
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$id]);
        if (!$c) abort(404);
        $acao = (string)input('acao');
        if ($acao === 'comissao' && !Auth::adminPode('comissoes')) abort(403, 'Só administradores com a área "Definir comissões" podem alterar.');
        if (in_array($acao, ['recebimento', 'ciclo', 'inadimplente', 'em_dia'], true) && !Auth::adminPode('financeiro')) abort(403, 'Só administradores com a área "Pedidos e financeiro" podem alterar.');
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
            try { $novo = Commission::ler(input('commission_pct')); } catch (RuntimeException $e) { flash('erro', $e->getMessage()); redirect('admin/clinicas/' . $c['id'] . '#comissoes'); }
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

    /* ---------------- Especialidades ---------------- */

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
        $f = is_numeric($_GET['clinica'] ?? null) ? (int)$_GET['clinica'] : 0;
        view('admin/commissions', [
            'padrao' => Commission::padrao(), 'fcli' => $f, 'cats' => Catalog::arvore(),
            'hist' => DB::all('SELECT ch.*, u.nome AS admin, c.nome AS clinica FROM commission_changes ch LEFT JOIN users u ON u.id = ch.admin_id LEFT JOIN clinics c ON c.id = COALESCE(ch.clinic_id, CASE WHEN ch.escopo = \'clinica\' THEN ch.referencia_id END)' . ($f ? ' WHERE c.id = ' . $f : '') . ' ORDER BY ch.aplicada = 0 DESC, ch.id DESC LIMIT 150'),
            'negociadas' => DB::all("SELECT c.id, c.nome, c.commission_pct, (SELECT COUNT(*) FROM commission_rules r WHERE r.clinic_id = c.id) AS regras FROM clinics c WHERE c.commission_pct IS NOT NULL OR EXISTS (SELECT 1 FROM commission_rules r WHERE r.clinic_id = c.id) ORDER BY c.nome"),
            'clinicas' => DB::all('SELECT id, nome FROM clinics ORDER BY nome'), 'title' => 'Comissões',
        ], 'panel');
    }

    public function commissionSave(): void
    {
        try {
            if (input('acao') === 'cancelar') {
                Commission::cancelar((int)input('id'));
                Security::audit('comissao.cancelar_agendada', 'commission', (int)input('id'));
                flash('ok', 'Mudança agendada cancelada.');
                redirect('admin/comissoes#historico');
            }
            if (input('acao') === 'tarifas') {
                foreach (['tarifa_pix', 'tarifa_boleto', 'tarifa_cartao_pct', 'tarifa_cartao_fixa'] as $k) {
                    if (!preg_match('/^\d{1,3}([.,]\d{1,2})?$/', trim((string)input($k)))) throw new RuntimeException('Confira as tarifas: use números como 1,99.');
                    set_setting($k, (string)parse_money(input($k)));
                }
                set_setting('tarifa_politica', input('tarifa_politica') === 'clinica' ? 'clinica' : 'impedir');
                Security::audit('comissao.tarifas', 'setting');
                flash('ok', 'Tarifas salvas. Valem para as próximas vendas.');
                redirect('admin/comissoes#tarifas');
            }
            $novo = Commission::ler(input('comissao_padrao'));
            if ($novo === null) throw new RuntimeException('Digite a comissão padrão. Use 0 para comissão zero.');
            $msg = Commission::schedule('padrao', null, $novo, (string)input('vigencia', date('Y-m-d')), trim((string)input('motivo')));
            Security::audit('comissao.padrao', 'setting', null, ['novo' => $novo, 'vigencia' => input('vigencia')]);
            flash('ok', $msg ? 'Mudança registrada e clínicas avisadas: ' . $msg : 'A comissão já é essa.');
        } catch (RuntimeException $e) { flash('erro', $e->getMessage()); }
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
        view('admin/users', ['link' => null, 'list' => DB::all("SELECT * FROM users WHERE $where ORDER BY id DESC LIMIT 200", $p), 'q' => $q, 'role' => $role, 'title' => 'Usuários'], 'panel');
    }

    public function userSave(string $id): void
    {
        $u = DB::one('SELECT * FROM users WHERE id = ?', [(int)$id]);
        if (!$u || (int)$u['id'] === Auth::id() || $u['anonimizado_em']) { flash('erro', 'Ação não permitida.'); redirect('admin/usuarios'); }
        if (input('acao') === 'areas' && $u['role'] === 'admin') {
            $a = array_intersect(array_keys(Auth::AREAS_ADMIN), (array)($_POST['areas'] ?? []));
            if (!input('total') && !$a) { flash('erro', 'Marque acesso total ou pelo menos uma área.'); redirect('admin/usuarios?role=admin'); }
            DB::update('users', ['admin_permissoes' => input('total') ? null : implode(',', $a)], 'id = :id', ['id' => $u['id']]);
            Security::audit('usuario.areas', 'user', (int)$u['id'], ['areas' => input('total') ? 'total' : $a]);
            flash('ok', 'Acesso de ' . $u['nome'] . ' atualizado.');
            redirect('admin/usuarios?role=admin');
        }
        if (input('acao') === 'alternar') {
            DB::update('users', ['ativo' => $u['ativo'] ? 0 : 1], 'id = :id', ['id' => $u['id']]);
            Security::audit($u['ativo'] ? 'usuario.bloquear' : 'usuario.desbloquear', 'user', (int)$u['id']);
            flash('ok', $u['ativo'] ? 'Usuário bloqueado.' : 'Usuário liberado.');
        } elseif (input('acao') === '2fa') {
            DB::update('users', ['totp_secret' => null, 'totp_ativo' => 0, 'totp_reserva' => null], 'id = :id', ['id' => $u['id']]);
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

    /** Novo administrador ou atendente: recebe um link e cria a própria senha. */
    public function userCreate(): void
    {
        $nome = trim((string)input('nome')); $email = mb_strtolower(trim((string)input('email')));
        $a = array_intersect(array_keys(Auth::AREAS_ADMIN), (array)($_POST['areas'] ?? []));
        $e = mb_strlen($nome) < 5 || !str_contains($nome, ' ') ? 'Informe nome e sobrenome.' : (!filter_var($email, FILTER_VALIDATE_EMAIL) ? 'E-mail inválido.' : (DB::value('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) ? 'Este e-mail já tem conta.' : (!input('total') && !$a ? 'Marque acesso total ou pelo menos uma área.' : null)));
        if ($e) { keep_old(); flash('erro', $e); redirect('admin/usuarios?role=admin#novo'); }
        $id = DB::insert('users', ['role' => 'admin', 'nome' => mb_substr($nome, 0, 150), 'email' => $email, 'password_hash' => password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT), 'admin_permissoes' => input('total') ? null : implode(',', $a), 'ativo' => 1, 'created_at' => now()]);
        Security::audit('usuario.criar_admin', 'user', $id, ['areas' => input('total') ? 'total' : $a]);
        flash('ok', 'Acesso criado. O convite foi para o e-mail. Link de primeiro acesso, para enviar só a essa pessoa (vale 7 dias): ' . Clinicas::convite($id));
        redirect('admin/usuarios?role=admin');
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
        set_setting('exigir_email_confirmado', input('exigir_email_confirmado') ? '1' : '0');
        set_setting('catalogo_aprovacao', input('catalogo_aprovacao') ? '1' : '0');
        set_setting('habilitacao_aprovacao', input('habilitacao_aprovacao') ? '1' : '0');
        set_setting('retencao_docs_dias', (string)max(7, min(1825, (int)input('retencao_docs_dias', 90))));
        if (input('novo_token_asaas')) set_setting('asaas_webhook_token', bin2hex(random_bytes(16)));
        Security::audit('config.salvar', 'setting');
        flash('ok', 'Configurações salvas.');
        redirect('admin/configuracoes');
    }

    public function events(): void
    {
        view('admin/events', ['atual' => PaymentGateway::sandbox() ? 'sandbox' : 'producao', 'list' => DB::all('SELECT * FROM payment_events ORDER BY id DESC LIMIT 200'),
            'audit' => DB::all('SELECT a.*, u.email FROM audit_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 200'),
            'title' => 'Avisos e auditoria'], 'panel');
    }

    /** Aplica de novo um aviso do Asaas que falhou. Seguro: um aviso repetido não muda nada. */
    public function eventReplay(string $id): void
    {
        $e = DB::one("SELECT * FROM payment_events WHERE id = ? AND gateway = 'asaas'", [(int)$id]);
        $d = $e ? json_decode((string)$e['payload'], true) : null;
        if (!is_array($d) || empty($d['event'])) { flash('erro', 'Este aviso não pode ser reprocessado.'); redirect('admin/eventos'); }
        // Nunca confia no aviso guardado: consulta a cobrança como ela está hoje no Asaas
        try {
            $p = (new AsaasGateway())->payment((string)($d['payment']['id'] ?? ''));
            if (!$p) throw new RuntimeException('A cobrança não foi encontrada no Asaas.');
            $ev = ['CONFIRMED' => 'PAYMENT_CONFIRMED', 'RECEIVED' => 'PAYMENT_RECEIVED', 'REFUNDED' => 'PAYMENT_REFUNDED', 'OVERDUE' => 'PAYMENT_OVERDUE'][$p['status']] ?? (!empty($p['deleted']) ? 'PAYMENT_DELETED' : 'PAYMENT_' . $p['status']);
            [$r, $oid] = AsaasGateway::processar(['event' => $ev, 'payment' => $p]);
            DB::update('payment_events', ['resultado' => mb_substr('Reprocessado: ' . $r, 0, 190), 'order_id' => $oid, 'processado' => 1], 'id = :id', ['id' => $e['id']]);
            Security::audit('webhook.reprocessar', 'payment_event', (int)$e['id'], ['resultado' => $r]);
            flash('ok', 'Resultado: ' . $r);
        } catch (Throwable $x) { flash('erro', $x instanceof RuntimeException ? $x->getMessage() : 'Não foi possível falar com o Asaas agora.'); if (!$x instanceof RuntimeException) log_app('Reprocessar falhou', ['erro' => $x->getMessage()]); }
        redirect('admin/eventos');
    }
}
