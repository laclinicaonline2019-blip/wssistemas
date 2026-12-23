<?php
declare(strict_types=1);

/** Administração: comissões a receber das clínicas, relatórios por período e premiação mensal. */
final class BillingController
{
    public function __construct()
    {
        Auth::requireRole('admin');
    }

    public static function closingData(array $f): array
    {
        return ['f' => $f, 'itens' => DB::all(Referrals::SELECT . ' WHERE r.closing_id = ? ORDER BY r.done_at', [$f['id']]),
            'baixas' => DB::all('SELECT * FROM closing_payments WHERE closing_id = ? ORDER BY id', [$f['id']])];
    }

    public function index(): void
    {
        $st = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'pendentes';
        $cid = (int)($_GET['clinica'] ?? 0);
        $hoje = date('Y-m-d');
        $w = ['pendentes' => "f.status IN ('aberto','parcial')", 'vencidos' => "f.status IN ('aberto','parcial') AND f.vencimento < ?", 'pagos' => "f.status = 'pago'"][$st] ?? '1=1';
        $p = $st === 'vencidos' ? [$hoje] : [];
        if ($cid) { $w .= ' AND f.clinic_id = ?'; $p[] = $cid; }
        view('admin/billing', ['st' => $st, 'cid' => $cid,
            'list' => DB::all("SELECT f.*, c.nome AS clinica, c.inadimplente FROM closings f JOIN clinics c ON c.id = f.clinic_id WHERE $w ORDER BY f.status = 'pago', f.vencimento, f.id LIMIT 300", $p),
            'tot' => [
                'aberto' => (float)DB::value("SELECT COALESCE(SUM(total_comissao - recebido),0) FROM closings WHERE status IN ('aberto','parcial')"),
                'vencido' => (float)DB::value("SELECT COALESCE(SUM(total_comissao - recebido),0) FROM closings WHERE status IN ('aberto','parcial') AND vencimento < ?", [$hoje]),
                'mes' => (float)DB::value("SELECT COALESCE(SUM(valor),0) FROM closing_payments WHERE desfeita_em IS NULL AND forma <> 'desconto' AND pago_em >= ?", [date('Y-m-01')]),
                'inad' => (int)DB::value('SELECT COUNT(*) FROM clinics WHERE inadimplente > 0'),
            ],
            'aFechar' => DB::all("SELECT c.id, c.nome, c.fechamento_ciclo, COUNT(*) AS n, SUM(r.commission_value) AS v FROM referrals r JOIN clinics c ON c.id = r.clinic_id
                WHERE r.status = 'atendido' AND r.forma = 'clinica' AND r.closing_id IS NULL GROUP BY c.id, c.nome, c.fechamento_ciclo ORDER BY c.nome"),
            'clinicas' => DB::all('SELECT id, nome FROM clinics ORDER BY nome'), 'title' => 'Receber das clínicas'], 'panel');
    }

    public function closeNow(): void
    {
        $id = DB::value('SELECT id FROM clinics WHERE id = ?', [(int)input('clinica')]);
        if (!$id) abort(404);
        $f = Fechamento::close((int)$id, date('Y-m-d', strtotime('+1 day')));
        if (!$f) { flash('info', 'Não há comissão para fechar.'); redirect('admin/recebimentos'); }
        Security::audit('fechamento.manual', 'closing', $f);
        flash('ok', 'Fechamento criado e clínica avisada.');
        redirect('admin/recebimentos/' . $f);
    }

    public function rules(): void
    {
        set_setting('cobranca_prazo_dias', (string)max(0, min(60, (int)input('prazo'))));
        set_setting('cobranca_suspende_dias', (string)max(0, min(180, (int)input('suspende'))));
        set_setting('cobranca_instrucoes', mb_substr((string)input('instrucoes'), 0, 500));
        Security::audit('config.cobranca', 'setting');
        flash('ok', 'Regras de cobrança salvas.');
        redirect('admin/recebimentos');
    }

    private function get(string $id): array
    {
        $f = DB::one('SELECT f.*, c.nome AS clinica, c.cnpj, c.whatsapp, c.telefone FROM closings f JOIN clinics c ON c.id = f.clinic_id WHERE f.id = ?', [(int)$id]);
        if (!$f) abort(404);
        return $f;
    }

    public function show(string $id): void
    {
        $f = $this->get($id);
        view('partials/closing', self::closingData($f) + ['admin' => true, 'title' => 'Fechamento nº ' . $f['id']], 'panel');
    }

    public function save(string $id): void
    {
        $f = $this->get($id);
        $acao = (string)input('acao');
        try {
            if ($acao === 'baixa') {
                Fechamento::pay((int)$f['id'], parse_money(input('valor')), (string)input('forma'), (string)input('pago_em'), (string)input('observacao'), Auth::id());
                flash('ok', 'Baixa registrada.');
            } elseif ($acao === 'desfazer') {
                $b = DB::one('SELECT id FROM closing_payments WHERE id = ? AND closing_id = ?', [(int)input('baixa'), $f['id']]);
                if (!$b) abort(404);
                Fechamento::undo((int)$b['id']);
                flash('ok', 'Baixa desfeita.');
            } elseif ($acao === 'vencimento') {
                Fechamento::postpone((int)$f['id'], (string)input('vencimento'));
                flash('ok', 'Vencimento alterado e clínica avisada.');
            }
            Security::audit('fechamento.' . mb_substr($acao, 0, 20), 'closing', (int)$f['id'], ['valor' => input('valor')]);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('admin/recebimentos/' . $f['id']);
    }

    public function report(): void
    {
        $p = Periodo::daTela();
        $l = Fechamento::report($p['faixa']);
        if (($_GET['exportar'] ?? '') === 'csv') {
            csv_out('comissoes-' . $p['tipo'] . '-' . $p['de'] . '-a-' . $p['ate'], ['Clínica', 'Vendas no site', 'Valor site', 'Comissão retida (split)', 'Atend. pagos na clínica', 'Valor na clínica', 'Comissão a receber', 'Comissão total', 'Saldo devedor hoje', 'Situação'],
                array_map(fn($r) => [$r['nome'], $r['site_n'], $r['site_v'], $r['site_c'], $r['cli_n'], $r['cli_v'], $r['cli_c'], $r['site_c'] + $r['cli_c'], $r['saldo'], $r['inadimplente'] ? 'Inadimplente' : 'Em dia'], $l));
        }
        view('admin/billing_report', ['p' => $p, 'l' => $l, 'title' => 'Relatório de comissões'], 'panel');
    }

    /* ---------- Sorteio mensal ---------- */

    public function prizes(): void
    {
        $mes = Premiacao::mes(is_string($_GET['mes'] ?? null) ? $_GET['mes'] : null);
        if (($_GET['exportar'] ?? '') === 'csv') {
            Security::audit('sorteio.exportar', null, null, ['mes' => $mes]);
            csv_out('cupons-' . $mes, ['Cupom', 'Cliente', 'Telefone', 'Origem', 'Atendimento', 'Emitido em', 'Situação'], array_map(
                fn($c) => [Premiacao::num((int)$c['numero']), $c['nome'], $c['telefone'], $c['origem'] === 'indicacao' ? 'Indicação' : 'Pagamento', $c['codigo'], date_br($c['created_at']), $c['cancelado_em'] ? 'Cancelado' : 'Válido'],
                DB::all('SELECT rc.*, c.nome, c.telefone, r.codigo FROM raffle_coupons rc JOIN contacts c ON c.id = rc.contact_id JOIN referrals r ON r.id = rc.referral_id WHERE rc.mes = ? ORDER BY rc.numero', [$mes])));
        }
        $sel = 'SELECT p.*, c.nome, c.telefone FROM prizes p JOIN contacts c ON c.id = p.contact_id ';
        view('admin/prizes', ['mes' => $mes, 'part' => Premiacao::participantes($mes), 'regras' => Premiacao::regras(), 'ganhadores' => DB::all($sel . 'WHERE p.mes = ? ORDER BY p.posicao', [$mes]),
            'hist' => DB::all($sel . 'WHERE p.mes <> ? ORDER BY p.mes DESC, p.posicao LIMIT 60', [$mes]),
            'ativo' => Premiacao::ativo(), 'title' => 'Sorteio mensal'], 'panel');
    }

    public function prizesSave(): void
    {
        $mes = Premiacao::mes((string)input('mes'));
        $acao = (string)input('acao');
        try {
            if ($acao === 'regras') {
                set_setting('sorteio_valor_cupom', (string)max(1, min(10000, parse_money(input('valor')))));
                set_setting('sorteio_cupons_indicacao', (string)max(0, min(100, (int)input('indicacao'))));
                set_setting('sorteio_ganhadores', (string)max(1, min(10, (int)input('ganhadores'))));
                set_setting('sorteio_premio', mb_substr((string)input('premio'), 0, 190));
                set_setting('sorteio_autorizacao', mb_substr((string)input('autorizacao'), 0, 60));
                flash('ok', 'Regras salvas. Valem para os próximos cupons.');
            } elseif ($acao === 'ligar') {
                if (Premiacao::ativo()) throw new RuntimeException('O sorteio já está ligado.');
                if (Premiacao::regras()['premio'] === '') throw new RuntimeException('Preencha o prêmio do mês e salve as regras antes de ligar.');
                if (input('autorizado') !== '1') throw new RuntimeException('Confirme que a autorização do sorteio está resolvida.');
                set_setting('sorteio_ativado_em', now());
                set_setting('sorteio_ativo', '1');
                flash('ok', 'Sorteio ligado. Os atendimentos registrados a partir de agora geram cupons.');
            } elseif ($acao === 'desligar') {
                set_setting('sorteio_ativo', '0');
                flash('ok', 'Sorteio desligado. Os cupons que já saíram continuam valendo.');
            } elseif ($acao === 'sortear') {
                $n = Premiacao::draw($mes, (string)input('loteria'));
                flash('ok', $n === 1 ? 'Sorteio feito: 1 ganhador.' : "Sorteio feito: $n ganhadores.");
            } elseif ($acao === 'entregue') {
                DB::run('UPDATE prizes SET entregue_em = ? WHERE id = ? AND entregue_em IS NULL', [now(), (int)input('id')]);
                flash('ok', 'Entrega do prêmio registrada.');
            } elseif ($acao === 'conferir') {
                $c = DB::one('SELECT * FROM payment_claims WHERE id = ?', [(int)input('id')]);
                if (!$c) abort(404);
                if (input('usar') === 'clinica') {
                    // Vale o valor da clínica: ajusta o informado
                    $r = Referrals::find((int)$c['referral_id']);
                    if ($r['status'] !== 'atendido') throw new RuntimeException('A clínica ainda não registrou este atendimento.');
                    Premiacao::claim($r, (float)$r['valor_pago'], 'admin');
                } else {
                    // Vale o valor do cliente: registra ou corrige o atendimento (e a comissão)
                    $r = Referrals::find((int)$c['referral_id']);
                    if ($r['status'] === 'atendido') Referrals::fixValue($r, (float)$c['valor']);
                    else Referrals::attend($r, (float)$c['valor']);
                }
                flash('ok', 'Valor conferido.');
            }
            Security::audit('sorteio.' . mb_substr($acao, 0, 20), null, null, ['mes' => $mes, 'id' => input('id'), 'usar' => input('usar')]);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect($acao === 'conferir' ? 'admin/encaminhamentos' : 'admin/premiacao?mes=' . $mes);
    }
}
