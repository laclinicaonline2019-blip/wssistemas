<?php
declare(strict_types=1);

/** Voucher digital: página aberta pelo QR Code, conferência na recepção, PDF e lista do cliente. */
final class VoucherController
{
    /** Endereço do QR Code. Não mostra nenhum dado de quem comprou nem do procedimento sem a conta certa. */
    public function qr(string $t): void
    {
        Security::throttle('voucher_qr', 40, 600, 900);
        $v = Vouchers::porQr($t);
        if (!$v) {
            Security::audit('voucher.qr_falso');
            abort(404, 'Este QR Code não é de um voucher válido da Facilit Saúde.');
        }
        $u = Auth::requireLogin();
        if ($u['role'] === 'clinica' && in_array((int)$v['clinic_id'], array_map('intval', array_column(Auth::unidades(), 'id')), true)) Auth::trocarUnidade((int)$v['clinic_id']);
        if ($u['role'] === 'clinica') redirect('painel/voucher/' . $v['codigo'] . '?via=qr');
        if ((int)$u['id'] === (int)$v['user_id']) redirect('pedido/' . $v['pedido']);
        if ($u['role'] === 'admin') redirect('admin/pedidos/' . $v['order_id']);
        abort(403, 'Este voucher só pode ser aberto pela clínica responsável ou por quem comprou.');
    }

    public function mine(): void
    {
        $u = Auth::requireRole('cliente');
        view('customer/vouchers', ['list' => DB::all(Vouchers::SELECT . ' WHERE v.user_id = ? ORDER BY v.id DESC', [$u['id']]), 'title' => 'Meus vouchers']);
    }

    public function pdf(string $codigo): void
    {
        $u = Auth::requireRole('cliente');
        $o = DB::one('SELECT * FROM orders WHERE codigo = ? AND user_id = ?', [$codigo, $u['id']]);
        $l = $o ? Vouchers::doPedido((int)$o['id']) : [];
        if (is_string($_GET['voucher'] ?? null)) $l = array_values(array_filter($l, fn($v) => $v['codigo'] === $_GET['voucher']));
        if (!$l) abort(404, 'O voucher aparece depois que o pagamento for confirmado.');
        $pdf = Vouchers::pdf($o, $l);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="voucher-' . $o['codigo'] . '.pdf"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    /* ---------- Clínica ---------- */

    /** Recepção: digita o código, ou lê o QR com leitor ligado ao computador (que digita o endereço). */
    public function lookup(): void
    {
        $c = Auth::requireClinic();
        Security::throttle('voucher', 40, 600, 900);
        $t = trim((string)input('voucher'));
        $qr = preg_match('~/v/([A-Z0-9]+-[a-f0-9]{20})~', $t, $m);
        $v = $qr ? Vouchers::porQr($m[1]) : Vouchers::porCodigo($t);
        if (!$v || (int)$v['clinic_id'] !== (int)$c['id']) {
            Security::audit('voucher.nao_encontrado', 'clinic', (int)$c['id']);
            flash('erro', 'Nenhum voucher desta clínica com o código informado.');
            redirect('painel/voucher');
        }
        redirect('painel/voucher/' . $v['codigo'] . ($qr ? '?via=qr' : ''));
    }

    public function page(): void
    {
        $c = Auth::requireClinic();
        view('clinic/voucher', ['v' => null, 'ultimos' => DB::all('SELECT x.*, v.codigo, v.titulo, v.sessoes, u.nome FROM voucher_uses x JOIN vouchers v ON v.id = x.voucher_id JOIN users u ON u.id = v.user_id WHERE x.clinic_id = ? ORDER BY x.id DESC LIMIT 20', [$c['id']]), 'title' => 'Validar voucher'], 'panel');
    }

    private function own(string $codigo): array
    {
        $c = Auth::requireClinic();
        Security::throttle('voucher_validar', 60, 600, 900);
        $v = Vouchers::porCodigo($codigo);
        if (!$v || (int)$v['clinic_id'] !== (int)$c['id']) {
            Security::audit('voucher.outra_clinica', 'clinic', (int)$c['id']);
            abort(404, 'Nenhum voucher desta clínica com o código informado.');
        }
        return $v;
    }

    public function show(string $codigo): void
    {
        $v = $this->own($codigo);
        view('clinic/voucher', ['v' => $v, 'usos' => Vouchers::usos((int)$v['id']), 'bloqueio' => Vouchers::bloqueio($v, (int)$v['clinic_id']), 'via' => ($_GET['via'] ?? '') === 'qr' ? 'qr' : 'codigo', 'title' => 'Voucher ' . Vouchers::formatar($v['codigo'])], 'panel');
    }

    public function use(string $codigo): void
    {
        $v = $this->own($codigo);
        try {
            flash('ok', Vouchers::usar($v, (int)$v['clinic_id'], (int)input('sessao'), input('via') === 'qr' ? 'qr' : 'codigo'));
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('painel/voucher/' . $v['codigo']);
    }

    /* ---------- Administrador ---------- */

    public function adminExtend(string $id): void
    {
        Auth::requireRole('admin');
        $v = DB::one(Vouchers::SELECT . ' WHERE v.id = ?', [(int)$id]);
        if (!$v) abort(404);
        try {
            Vouchers::prorrogar($v, (string)input('valido_ate'));
            Security::audit('voucher.prorrogar', 'voucher', (int)$v['id'], ['ate' => input('valido_ate')]);
            flash('ok', 'Validade alterada e cliente avisado.');
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('admin/pedidos/' . $v['order_id']);
    }

    /** Contato liberado fora do fluxo normal (reclamação, segurança do paciente). Fica registrado com motivo. */
    public function adminContact(string $id): void
    {
        Auth::requireRole('admin');
        $o = Orders::find((int)$id);
        $motivo = trim((string)input('motivo'));
        if (!$o) abort(404);
        if (mb_strlen($motivo) < 5) flash('erro', 'Informe o motivo da liberação.');
        else {
            DB::update('orders', ['contato_liberado_em' => now()], 'id = :id', ['id' => $o['id']]);
            Security::audit('contato.liberar', 'order', (int)$o['id'], ['motivo' => $motivo]);
            notify((int)$o['user_id'], null, 'Os contatos da clínica foram liberados no seu pedido ' . $o['codigo'] . '.', 'pedido/' . $o['codigo'], 'pedido');
            flash('ok', 'Contatos liberados para este cliente, só neste pedido.');
        }
        redirect('admin/pedidos/' . $o['id']);
    }
}
