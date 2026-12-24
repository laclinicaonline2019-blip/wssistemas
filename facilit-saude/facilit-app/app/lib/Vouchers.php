<?php
declare(strict_types=1);

/**
 * Voucher digital: um por procedimento ou pacote comprado, emitido só depois do pagamento confirmado.
 * O QR Code leva um endereço com o código e um selo (HMAC); nele não há nome, CPF nem procedimento.
 * Pacotes com várias sessões têm cada uso registrado separadamente.
 */
final class Vouchers
{
    public const SITUACOES = ['ativo' => ['Disponível', 'ok'], 'em_uso' => ['Em uso', 'info'], 'utilizado' => ['Utilizado', 'done'], 'vencido' => ['Vencido', 'bad'],
        'cancelado' => ['Cancelado', 'bad'], 'estornado' => ['Estornado', 'bad']];

    /* ---------- Emissão ---------- */

    private static function chave(string $dados): string
    {
        return hash_hmac('sha256', 'voucher|' . $dados, (string)config('app_key'));
    }

    /** Assinatura dos dados do voucher: trocar o procedimento, as sessões ou a clínica no banco invalida o voucher. */
    private static function assinar(array $v): string
    {
        return self::chave(implode('|', [$v['codigo'], (int)$v['order_id'], (int)$v['order_item_id'], (int)$v['unidade'], (int)$v['user_id'], (int)$v['clinic_id'],
            $v['titulo'], (int)$v['sessoes'], number_format((float)$v['valor'], 2, '.', ''), date('Y-m-d H:i:s', strtotime($v['valido_ate']))]));
    }

    public static function integro(array $v): bool
    {
        return hash_equals($v['assinatura'], self::assinar($v));
    }

    /** Emite os vouchers do pedido pago. Pode ser chamado de novo sem duplicar. */
    public static function issue(int $orderId): int
    {
        return DB::tx(function () use ($orderId) {
            $o = Orders::find($orderId);
            if (!$o || !$o['paid_at'] || !in_array($o['status'], ['pago', 'confirmado', 'agendado'], true)) return 0;
            if (DB::value('SELECT COUNT(*) FROM vouchers WHERE order_id = ?', [$orderId])) return 0;
            $itens = Orders::items($orderId);
            $n = array_sum(array_column($itens, 'quantidade'));
            $resta = (float)$o['total'];
            $k = 0;
            $primeiro = null;
            foreach ($itens as $it) {
                $valor = (float)$o['subtotal'] > 0 ? round((float)$it['preco_unit'] * (float)$o['total'] / (float)$o['subtotal'], 2) : 0.0;
                for ($u = 1; $u <= (int)$it['quantidade']; $u++) {
                    $k++;
                    if ($k === $n) $valor = round($resta, 2); // o último fecha a conta dos centavos
                    $resta -= $valor;
                    // Código já entregue ao cliente antes da atualização continua valendo
                    $codigo = $k === 1 && $o['voucher'] !== '' ? $o['voucher'] : '';
                    while ($codigo === '' || DB::value('SELECT COUNT(*) FROM vouchers WHERE codigo = ?', [$codigo])) $codigo = random_code(8);
                    $v = ['codigo' => $codigo, 'order_id' => $orderId, 'order_item_id' => $it['id'], 'unidade' => $u, 'user_id' => $o['user_id'], 'clinic_id' => $o['clinic_id'],
                        'titulo' => $it['titulo'], 'sessoes' => max(1, (int)$it['sessoes']), 'valor' => $valor,
                        'valido_ate' => $it['validade_dias'] ? date('Y-m-d 23:59:59', strtotime('+' . (int)$it['validade_dias'] . ' days', strtotime($o['paid_at']))) : ($o['valido_ate'] ?: date('Y-m-d 23:59:59', strtotime('+60 days'))),
                    ];
                    DB::insert('vouchers', $v + ['assinatura' => self::assinar($v), 'created_at' => now()]);
                    $primeiro ??= $codigo;
                }
            }
            DB::update('orders', ['voucher' => $primeiro], 'id = :id', ['id' => $orderId]);
            return $n;
        });
    }

    /** Avisa o cliente (e-mail com PDF e, se ele autorizou, WhatsApp). Falha de envio não atrapalha a compra. */
    public static function deliver(int $orderId): void
    {
        try {
            $o = Orders::find($orderId);
            $l = self::doPedido($orderId);
            if (!$l) return;
            $u = DB::one('SELECT * FROM users WHERE id = ?', [$o['user_id']]);
            $c = Contatos::doPedido($o);
            $lista = implode("\n", array_map(fn($v) => '- ' . $v['titulo'] . ': ' . self::formatar($v['codigo']) . ', vale até ' . date_br($v['valido_ate'], false), $l));
            Mailer::send($u['email'], 'Seu voucher — Facilit Saúde (' . $o['codigo'] . ')',
                'Olá, ' . explode(' ', $u['nome'])[0] . "!\n\nSeu pagamento foi confirmado. Apresente o voucher na clínica:\n\n" . $lista
                . "\n\n" . $c['nome'] . "\n" . self::endereco($c) . "\nTelefone: " . ($c['telefone'] ?: '-') . "\nWhatsApp: " . ($c['whatsapp'] ?: '-') . ($c['horario'] ? "\nHorário: " . str_replace("\n", '; ', $c['horario']) : '')
                . "\n\nVeja, imprima ou baixe em PDF: " . url('pedido/' . $o['codigo']), ['voucher-' . $o['codigo'] . '.pdf' => self::pdf($o, $l)]);
            WhatsApp::paraCliente($u, 'Pagamento confirmado! Seu voucher da Facilit Saúde para ' . $c['nome'] . ":\n" . $lista . "\n\nAbra com sua conta: " . url('pedido/' . $o['codigo']),
                'wa_modelo_voucher', [explode(' ', $u['nome'])[0], $c['nome'], self::formatar($l[0]['codigo']), url('pedido/' . $o['codigo'])]);
        } catch (Throwable $e) {
            log_app('Voucher não enviado', ['pedido' => $orderId, 'erro' => $e->getMessage()]);
        }
    }

    /* ---------- Consulta ---------- */

    public const SELECT = 'SELECT v.*, o.codigo AS pedido, o.status AS pedido_status, o.paid_at, o.agendado_para, o.contato_liberado_em, u.nome AS cliente, c.nome AS clinica, c.slug AS clinica_slug,
            i.preparo, i.condicoes, i.campaign_id FROM vouchers v JOIN orders o ON o.id = v.order_id JOIN users u ON u.id = v.user_id JOIN clinics c ON c.id = v.clinic_id JOIN order_items i ON i.id = v.order_item_id';

    public static function doPedido(int $orderId): array
    {
        return DB::all(self::SELECT . ' WHERE v.order_id = ? ORDER BY v.id', [$orderId]);
    }

    public static function limpo(string $codigo): string
    {
        return substr((string)preg_replace('/[^A-Z0-9]/', '', strtoupper($codigo)), 0, 10);
    }

    public static function porCodigo(string $codigo): ?array
    {
        $codigo = self::limpo($codigo);
        return $codigo === '' ? null : DB::one(self::SELECT . ' WHERE v.codigo = ?', [$codigo]);
    }

    public static function formatar(string $codigo): string
    {
        return strlen($codigo) === 8 ? substr($codigo, 0, 4) . '-' . substr($codigo, 4) : $codigo;
    }

    public static function situacao(array $v): string
    {
        if ($v['status'] !== 'ativo') return $v['status'];
        if (strtotime($v['valido_ate']) < time()) return 'vencido';
        return (int)$v['usadas'] > 0 ? 'em_uso' : 'ativo';
    }

    public static function usos(int $id): array
    {
        return DB::all('SELECT * FROM voucher_uses WHERE voucher_id = ? ORDER BY sessao', [$id]);
    }

    public static function endereco(array $c): string
    {
        return $c['endereco'] . ', ' . $c['numero'] . (!empty($c['complemento']) ? ' - ' . $c['complemento'] : '') . ' - ' . $c['bairro'] . ', ' . $c['cidade'] . '/' . $c['uf'];
    }

    /* ---------- QR Code ---------- */

    public static function selo(string $codigo): string
    {
        return substr(self::chave('qr|' . $codigo), 0, 20);
    }

    public static function link(array $v): string
    {
        return url('v/' . $v['codigo'] . '-' . self::selo($v['codigo']));
    }

    /** Voucher do endereço lido no QR. Selo errado = QR falso. */
    public static function porQr(string $t): ?array
    {
        [$codigo, $selo] = explode('-', $t, 2) + [1 => ''];
        if (!hash_equals(self::selo(self::limpo($codigo)), $selo)) return null;
        return self::porCodigo($codigo);
    }

    /* ---------- Utilização ---------- */

    /** Por que este voucher não pode ser usado por esta clínica (null = pode). */
    public static function bloqueio(array $v, int $clinicId): ?string
    {
        if ((int)$v['clinic_id'] !== $clinicId) return 'Este voucher não é da sua clínica.';
        if (!self::integro($v)) return 'Os dados deste voucher foram alterados e ele não vale. Fale com a Facilit Saúde.';
        if ($v['status'] === 'cancelado') return 'Voucher cancelado.';
        if ($v['status'] === 'estornado') return 'Voucher estornado: o valor voltou para o cliente.';
        if ($v['status'] === 'utilizado') return 'Voucher já utilizado em ' . date_br($v['usado_em']) . '.';
        if (!$v['paid_at'] || !in_array($v['pedido_status'], ['pago', 'confirmado', 'agendado'], true)) return 'O pagamento deste pedido não está confirmado.';
        if (strtotime($v['valido_ate']) < time()) return 'Voucher vencido em ' . date_br($v['valido_ate'], false) . '. A Facilit Saúde pode prorrogar.';
        return null;
    }

    /** Registra a sessão $sessao (1, 2, 3...). O número evita que dois cliques gastem duas sessões. */
    public static function usar(array $v, int $clinicId, int $sessao, string $via): string
    {
        if ($m = self::bloqueio($v, $clinicId)) {
            Security::audit('voucher.recusado', 'voucher', (int)$v['id'], ['motivo' => $m, 'clinica' => $clinicId]);
            throw new RuntimeException($m);
        }
        $fim = DB::tx(function () use ($v, $clinicId, $sessao, $via) {
            $trava = DB::driver() === 'sqlite' ? '' : ' FOR UPDATE';
            $o = DB::one('SELECT * FROM orders WHERE id = ?' . $trava, [$v['order_id']]); // cancelamento e uso não acontecem ao mesmo tempo
            $ok = in_array($o['status'], ['pago', 'confirmado', 'agendado'], true) ? DB::run("UPDATE vouchers SET status = CASE WHEN usadas + 1 >= sessoes THEN 'utilizado' ELSE status END, usadas = usadas + 1, usado_em = ?
                WHERE id = ? AND clinic_id = ? AND status = 'ativo' AND usadas = ? AND usadas < sessoes AND valido_ate >= ?", [now(), $v['id'], $clinicId, $sessao - 1, now()])->rowCount() : 0;
            if (!$ok) throw new RuntimeException('Esta utilização já foi registrada ou o voucher mudou. Confira a situação antes de continuar.');
            DB::insert('voucher_uses', ['voucher_id' => $v['id'], 'sessao' => $sessao, 'clinic_id' => $clinicId, 'user_id' => Auth::id(), 'via' => $via, 'created_at' => now()]);
            if (DB::value("SELECT COUNT(*) FROM vouchers WHERE order_id = ? AND status = 'ativo'", [$o['id']])) return false;
            DB::update('orders', ['status' => 'realizado', 'done_at' => now(), 'updated_at' => now()], 'id = :id', ['id' => $o['id']]);
            Referrals::onOrderDone((int)$o['id']);
            return true;
        });
        Security::audit('voucher.usado', 'voucher', (int)$v['id'], ['sessao' => $sessao, 'via' => $via]);
        Reviews::pedir((int)$v['order_id']);
        return 'Atendimento registrado como realizado' . ((int)$v['sessoes'] > 1 ? ': sessão ' . $sessao . ' de ' . (int)$v['sessoes'] : '') . '.' . ($fim ? '' : ' Ainda há utilizações disponíveis neste pedido.');
    }

    public static function usou(int $orderId): bool
    {
        return (bool)DB::value('SELECT COUNT(*) FROM voucher_uses x JOIN vouchers v ON v.id = x.voucher_id WHERE v.order_id = ?', [$orderId]);
    }

    /** Pedido cancelado ou estornado: os vouchers param de valer na hora. O histórico de uso continua guardado. */
    public static function invalidar(int $orderId, string $status): void
    {
        DB::run('UPDATE vouchers SET status = ?, cancelado_em = COALESCE(cancelado_em, ?) WHERE order_id = ? AND ' . ($status === 'estornado' ? "status <> 'estornado'" : "status = 'ativo'"),
            [$status, now(), $orderId]);
    }

    public static function prorrogar(array $v, string $ate): void
    {
        $t = strtotime($ate . ' 23:59:59');
        if ($v['status'] !== 'ativo') throw new RuntimeException('Só dá para prorrogar um voucher ainda não utilizado e não cancelado.');
        if (!self::integro($v)) throw new RuntimeException('Os dados deste voucher foram alterados. Ele não pode ser prorrogado.');
        if (!$t || $t < time() || $t > strtotime('+2 years')) throw new RuntimeException('Escolha uma data de hoje em diante, até 2 anos.');
        $v['valido_ate'] = date('Y-m-d H:i:s', $t);
        DB::update('vouchers', ['valido_ate' => $v['valido_ate'], 'assinatura' => self::assinar($v)], "id = :id AND status = 'ativo'", ['id' => $v['id']]);
        notify((int)$v['user_id'], null, 'Seu voucher de ' . mb_substr($v['titulo'], 0, 120) . ' agora vale até ' . date('d/m/Y', $t) . '.', 'pedido/' . $v['pedido'], 'pedido');
    }

    /* ---------- PDF ---------- */

    /** @param array $vouchers linhas de doPedido() */
    public static function pdf(array $o, array $vouchers): string
    {
        $c = Contatos::doPedido($o);
        $pdf = new Pdf();
        foreach ($vouchers as $v) {
            $pdf->page();
            $pdf->rect(0, 0, 595, 96, '073F7A');
            $pdf->rect(38, 26, 56, 41, 'FFFFFF');
            $pdf->image(PUBLIC_DIR . '/assets/img/symbol.png', 41, 29, 50);
            $pdf->text(106, 45, 'Facilit Saúde', 20, true, 'FFFFFF');
            $pdf->text(106, 64, 'Voucher de atendimento', 11, false, 'D9E8F8');
            $pdf->text(400, 45, self::SITUACOES[self::situacao($v)][0], 13, true, 'FFFFFF');
            $pdf->text(400, 62, order_status_pagamento($o), 9, false, 'D9E8F8');
            $pdf->qr(385, 116, 170, self::link($v));
            $pdf->text(40, 134, 'Número do voucher', 9, false, '6B7F96');
            $pdf->text(40, 162, self::formatar($v['codigo']), 26, true);
            $y = $pdf->block(40, 190, 330, $v['titulo'], 14, true, '0E2A47', 3) + 4;
            $linha = function (string $r, ?string $t, int $max = 6) use ($pdf, &$y) {
                if (trim((string)$t) === '') return;
                $larg = $y < 300 ? 330 : 515;
                $pdf->text(40, $y, $r, 8.5, false, '6B7F96');
                $y = $pdf->block(40, $y + 13, $larg, (string)$t, 10.5, false, '0E2A47', $max) + 5;
            };
            $linha('Cliente', $v['cliente']);
            $linha('Quantidade de sessões', (int)$v['sessoes'] . ' (' . (int)$v['usadas'] . ' utilizada' . ((int)$v['usadas'] === 1 ? '' : 's') . ')');
            $linha('Valor pago', money($v['valor']) . ', em ' . date_br($o['paid_at']) . ' (pedido ' . $o['codigo'] . ')');
            $linha('Válido até', date_br($v['valido_ate'], false));
            $y = max($y, 306);
            $pdf->line(40, $y, 555, $y, 'B7C6D8', true);
            $y += 22;
            $linha('Clínica responsável pelo atendimento', $c['nome']);
            $linha('Unidade', self::endereco($c));
            $linha('Telefone e WhatsApp', implode('  |  ', array_unique(array_filter([$c['telefone'], $c['whatsapp']]))));
            $linha('Horário de atendimento', $c['horario']);
            $linha('Agendamento', $o['agendado_para'] ? 'Marcado para ' . date_br($o['agendado_para']) . '.' : 'Combine o dia e o horário com a clínica pelo chat do pedido, telefone ou WhatsApp.');
            $linha('Preparo', $v['preparo'] ?: 'Sem preparo informado. Confirme com a clínica.', 8);
            $linha('Condições da campanha', $v['condicoes'], 6);
            $pdf->line(40, 780, 555, 780);
            $pdf->block(40, 794, 515, 'Apresente este voucher e um documento com foto. A clínica confere o código ou o QR Code no sistema antes do atendimento; cópias não valem depois do uso, cancelamento ou estorno. O atendimento é de responsabilidade da clínica.', 8, false, '6B7F96');
        }
        return $pdf->render('Voucher ' . $o['codigo']);
    }
}
