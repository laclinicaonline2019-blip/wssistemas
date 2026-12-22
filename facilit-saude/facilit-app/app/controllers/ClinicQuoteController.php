<?php
declare(strict_types=1);

/** Painel da clínica: orçamentos recebidos e comissões a pagar. */
final class ClinicQuoteController
{
    private function own(string $id): array
    {
        $c = Auth::requireClinic();
        $r = DB::one(Referrals::SELECT . ' WHERE r.id = ? AND r.clinic_id = ?', [(int)$id, $c['id']]);
        if (!$r) abort(404, 'Orçamento não encontrado.');
        return $r;
    }

    public function index(): void
    {
        $c = Auth::requireClinic();
        $st = is_string($_GET['status'] ?? null) && $_GET['status'] !== 'novo' ? $_GET['status'] : '';
        $list = DB::all(Referrals::SELECT . ' WHERE r.clinic_id = ?' . ($st ? ' AND r.status = ?' : '') . " ORDER BY r.status = 'enviado' DESC, r.id DESC LIMIT 200", $st ? [$c['id'], $st] : [$c['id']]);
        $cont = array_column(DB::all('SELECT status, COUNT(*) AS n FROM referrals WHERE clinic_id = ? GROUP BY status', [$c['id']]), 'n', 'status');
        view('clinic/quotes', compact('c', 'list', 'st', 'cont') + ['title' => 'Orçamentos'], 'panel');
    }

    public function show(string $id): void
    {
        $r = $this->own($id);
        DB::run('UPDATE notifications SET lida_em = ? WHERE clinic_id = ? AND link = ? AND lida_em IS NULL', [now(), $r['clinic_id'], 'painel/orcamentos/' . $r['id']]);
        view('clinic/quote', ['r' => $r, 'title' => 'Orçamento ' . $r['codigo'],
            'pedido' => $r['order_id'] ? DB::one('SELECT id, codigo, status FROM orders WHERE id = ?', [$r['order_id']]) : null], 'panel');
    }

    public function save(string $id): void
    {
        $r = $this->own($id);
        try {
            switch ((string)input('acao')) {
                case 'responder':
                    Referrals::answer($r, parse_money(input('valor')), (string)input('resposta'), (string)input('valido_ate') ?: null, 'painel');
                    flash('ok', 'Orçamento enviado ao cliente.');
                    break;
                case 'recusar':
                    Referrals::refuse($r, (string)input('motivo'));
                    flash('ok', 'Registrado: a clínica não atende este pedido.');
                    break;
                case 'atendido':
                    Referrals::attend($r, parse_money(input('valor_pago')));
                    Security::audit('orcamento.atendido', 'referral', (int)$r['id'], ['valor' => input('valor_pago')]);
                    flash('ok', 'Atendimento registrado. A comissão entra no próximo fechamento.');
            }
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('painel/orcamentos/' . $r['id']);
    }

    public function closings(): void
    {
        $c = Auth::requireClinic();
        $p = Periodo::daTela($c['fechamento_ciclo']);
        $l = Fechamento::entries((int)$c['id'], $p['faixa']);
        if (($_GET['exportar'] ?? '') === 'csv') {
            csv_out('comissoes-' . $p['de'] . '-a-' . $p['ate'], ['Código', 'Data', 'Cliente', 'Pagamento', 'Valor', 'Comissão %', 'Comissão', 'Fechamento'],
                array_map(fn($x) => [$x['codigo'], date_br($x['data']), $x['cliente'], Referrals::formaLabel($x['forma']), (float)$x['valor'], (float)$x['pct'], (float)$x['comissao'], (string)$x['closing_id']], $l));
        }
        view('clinic/closings', ['c' => $c, 'p' => $p, 'l' => $l, 'fechamentos' => DB::all("SELECT * FROM closings WHERE clinic_id = ? ORDER BY status = 'pago', vencimento DESC LIMIT 60", [$c['id']]),
            'aFechar' => (float)DB::value("SELECT COALESCE(SUM(commission_value),0) FROM referrals WHERE clinic_id = ? AND status = 'atendido' AND forma = 'clinica' AND closing_id IS NULL", [$c['id']]),
            'title' => 'Comissões a pagar'], 'panel');
    }

    public function closing(string $id): void
    {
        $c = Auth::requireClinic();
        $f = DB::one('SELECT f.*, c.nome AS clinica, c.cnpj FROM closings f JOIN clinics c ON c.id = f.clinic_id WHERE f.id = ? AND f.clinic_id = ?', [(int)$id, $c['id']]);
        if (!$f) abort(404);
        view('partials/closing', BillingController::closingData($f) + ['admin' => false, 'title' => 'Fechamento nº ' . $f['id']], 'panel');
    }
}
