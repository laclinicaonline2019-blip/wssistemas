<?php
declare(strict_types=1);

/**
 * Regras de negócio dos pedidos: comissão, split, estoque (vagas), status e notificações.
 *
 * Ciclo de vida (inspirado no iFood):
 *   aguardando_pagamento → pago → confirmado → agendado → realizado
 *                       ↘ expirado            ↘ cancelado/estornado
 */
final class Orders
{
    /**
     * Calcula valores do pedido e o split.
     * @param array $lines  linhas do carrinho já carregadas do banco (offer + quantidade)
     * @return array{subtotal:float,desconto:float,total:float,commission_value:float,clinic_value:float,commission_pct:float,coupon:?array,coupon_error:?string}
     */
    public static function quote(array $clinic, array $lines, ?string $couponCode, int $userId): array
    {
        $subtotal = 0.0;
        $commission = 0.0;
        $linhas = [];
        foreach ($lines as $k => $l) {
            $lineTotal = round((float)$l['preco'] * (int)$l['quantidade'], 2);
            $subtotal += $lineTotal;
            $r = Commission::resolver($clinic, (int)($l['category_id'] ?? 0) ?: null, (int)($l['procedure_id'] ?? 0) ?: null, (int)($l['campaign_id'] ?? 0) ?: null);
            $linhas[$k] = ['pct' => $r['pct'], 'origem' => $r['origem'], 'valor' => round($lineTotal * $r['pct'] / 100, 2)];
            $commission += $linhas[$k]['valor'];
        }
        $subtotal = round($subtotal, 2);
        $commission = round($commission, 2);

        $desconto = 0.0;
        $coupon = null;
        $couponError = null;
        if ($couponCode) {
            [$coupon, $couponError] = self::validateCoupon($couponCode, (int)$clinic['id'], $subtotal, $userId);
            if ($coupon) {
                $desconto = $coupon['tipo'] === 'pct' ? round($subtotal * (float)$coupon['valor'] / 100, 2) : (float)$coupon['valor'];
                $desconto = min($desconto, $subtotal);
            }
        }

        if ($coupon && $coupon['custeado_por'] === 'plataforma') {
            // A plataforma banca o desconto com a própria comissão (não pode passar dela,
            // senão o split teria de repassar à clínica mais do que o paciente pagou).
            $desconto = min($desconto, $commission);
            $total = round($subtotal - $desconto, 2);
            $commissionValue = round($commission - $desconto, 2);
        } else {
            // Desconto bancado pela clínica: a comissão incide sobre o valor efetivamente pago.
            $total = round($subtotal - $desconto, 2);
            $commissionValue = $subtotal > 0 ? round($commission * $total / $subtotal, 2) : 0.0;
        }
        $clinicValue = round($total - $commissionValue, 2);
        // Comissão de cada item, já com o efeito do cupom; o arredondamento sobra no último
        $resta = $commissionValue;
        foreach ($linhas as $k => $l) {
            $linhas[$k]['valor'] = $k === array_key_last($linhas) ? round($resta, 2) : ($commission > 0 ? round($l['valor'] * $commissionValue / $commission, 2) : 0.0);
            $resta -= $linhas[$k]['valor'];
        }

        return [
            'linhas' => $linhas,
            'subtotal' => $subtotal, 'desconto' => $desconto, 'total' => $total,
            'commission_value' => $commissionValue, 'clinic_value' => $clinicValue,
            'commission_pct' => $total > 0 ? round($commissionValue / $total * 100, 2) : 0.0,
            'coupon' => $coupon, 'coupon_error' => $couponError,
        ];
    }

    public static function validateCoupon(string $code, int $clinicId, float $subtotal, int $userId): array
    {
        $c = DB::one('SELECT * FROM coupons WHERE codigo = ? AND ativo = 1', [mb_strtoupper(trim($code))]);
        if (!$c) return [null, 'Cupom não encontrado.'];
        if ($c['valido_ate'] && strtotime($c['valido_ate']) < time()) return [null, 'Este cupom expirou.'];
        if ($c['usos_max'] !== null && (int)$c['usos'] >= (int)$c['usos_max']) return [null, 'Este cupom esgotou.'];
        if ($c['clinic_id'] && (int)$c['clinic_id'] !== $clinicId) return [null, 'Este cupom não vale para esta clínica.'];
        if ($subtotal < (float)$c['minimo']) return [null, 'Pedido mínimo para este cupom: ' . money($c['minimo']) . '.'];
        if ($c['primeira_compra'] && DB::value("SELECT COUNT(*) FROM orders WHERE user_id = ? AND status NOT IN ('aguardando_pagamento','expirado','cancelado')", [$userId])) {
            return [null, 'Cupom válido apenas na primeira compra.'];
        }
        return [$c, null];
    }

    /** Carrega as linhas do carrinho com dados atuais do banco. */
    /** @param array $camps [offerId => campaignId] para itens adicionados a partir de uma campanha */
    public static function loadLines(array $cartItems, array $camps = []): array
    {
        if (!$cartItems) return [];
        $ids = array_map('intval', array_keys($cartItems));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::all("SELECT o.*, c.nome AS categoria, GREATEST(c.requer_avaliacao, COALESCE(p.requer_avaliacao, 0)) AS requer_avaliacao, p.aviso AS aviso
                         FROM offers o JOIN categories c ON c.id = o.category_id LEFT JOIN procedures p ON p.id = o.procedure_id
                         WHERE o.id IN ($in) AND " . Catalog::visivelSql() . " ORDER BY o.clinic_id, o.id", $ids);
        foreach ($rows as &$r) {
            $r['quantidade'] = max(1, (int)$cartItems[$r['id']]);
            $r['titulo'] = Contatos::limpar($r['titulo']);
            $r += ['campaign_id' => null, 'condicoes' => null, 'campanha' => null, 'campanha_fim' => false];
            if (empty($camps[$r['id']])) continue;
            // O preço da campanha vale só enquanto ela está no ar; depois volta o preço normal, com aviso na sacola
            $k = Campanhas::condicao((int)$camps[$r['id']], (int)$r['id']);
            if ($k && (float)$k['preco_promo'] > (float)$r['preco']) continue; // a promoção da oferta está melhor que a campanha
            if ($k) $r = ['preco' => $k['preco_promo'], 'preco_cheio' => $k['preco_regular'], 'campaign_id' => $k['campaign_id'], 'condicoes' => Contatos::limpar($k['condicoes']), 'campanha' => $k['campanha']] + $r;
            else $r['campanha_fim'] = true;
        }
        return $rows;
    }

    /** Cria o pedido reservando as vagas. Lança exceção em caso de falta de vagas. */
    public static function create(array $user, array $clinic, array $lines, array $q, string $gateway, ?string $obs, array $extra = []): array
    {
        $q = Tarifas::aplicar($q, $gateway);
        return DB::tx(function () use ($user, $clinic, $lines, $q, $gateway, $obs, $extra) {
            foreach ($lines as $l) {
                if ($l['estoque'] !== null) {
                    $ok = DB::run('UPDATE offers SET estoque = estoque - ? WHERE id = ? AND estoque >= ?',
                        [$l['quantidade'], $l['id'], $l['quantidade']])->rowCount();
                    if (!$ok) throw new RuntimeException('Não há mais vagas suficientes para "' . $l['titulo'] . '".');
                }
                if (!empty($l['campaign_id']) && !DB::run('UPDATE campaign_items SET reservados = reservados + ? WHERE campaign_id = ? AND offer_id = ? AND ativo = 1 AND preco_promo = ? AND (quantidade IS NULL OR reservados + ? <= quantidade)',
                    [$l['quantidade'], $l['campaign_id'], $l['id'], $l['preco'], $l['quantidade']])->rowCount()) {
                    throw new RuntimeException('A quantidade da campanha para "' . $l['titulo'] . '" acabou ou o preço mudou. Confira a sacola.');
                }
            }
            do { $codigo = 'FS' . date('ymd') . random_code(5, '0123456789'); }
            while (DB::value('SELECT COUNT(*) FROM orders WHERE codigo = ?', [$codigo]));

            $validade = max(array_map(fn($l) => (int)$l['validade_dias'], $lines)) ?: 60;
            $id = DB::insert('orders', $extra + ['tarifa_clinica' => $q['tarifa_clinica'], 'formas' => $q['formas'],
                'ambiente' => $gateway === 'demo' ? 'demo' : (PaymentGateway::sandbox() ? 'sandbox' : 'producao'),
                'codigo' => $codigo, 'user_id' => $user['id'], 'clinic_id' => $clinic['id'], 'status' => 'aguardando_pagamento',
                'subtotal' => $q['subtotal'], 'desconto' => $q['desconto'], 'total' => $q['total'],
                'coupon_id' => $q['coupon']['id'] ?? null, 'cupom_custeado_por' => $q['coupon']['custeado_por'] ?? null,
                'commission_pct' => $q['commission_pct'], 'commission_value' => $q['commission_value'], 'clinic_value' => $q['clinic_value'],
                'gateway' => $gateway, 'voucher' => '', 'observacao' => $obs ? mb_substr($obs, 0, 1000) : null,
                'valido_ate' => date('Y-m-d H:i:s', strtotime("+$validade days")), 'created_at' => now(),
            ]);
            foreach ($lines as $k => $l) {
                DB::insert('order_items', ['commission_pct' => $q['linhas'][$k]['pct'], 'commission_value' => $q['linhas'][$k]['valor'], 'comissao_origem' => mb_substr($q['linhas'][$k]['origem'], 0, 60),
                    'category_id' => (int)($l['category_id'] ?? 0) ?: null, 'procedure_id' => (int)($l['procedure_id'] ?? 0) ?: null,
                    'order_id' => $id, 'offer_id' => $l['id'], 'titulo' => $l['titulo'], 'categoria' => $l['categoria'],
                    'quantidade' => $l['quantidade'], 'preco_unit' => $l['preco'], 'preco_cheio' => $l['preco_cheio'],
                    'total' => round((float)$l['preco'] * $l['quantidade'], 2),
                    'sessoes' => max(1, (int)($l['sessoes'] ?? 1)), 'validade_dias' => (int)$l['validade_dias'] ?: null, 'preparo' => $l['preparo'] ?? null,
                    'campaign_id' => $l['campaign_id'] ?? null, 'condicoes' => $l['condicoes'] ?? null,
                ]);
            }
            return DB::one('SELECT * FROM orders WHERE id = ?', [$id]);
        });
    }

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM orders WHERE id = ?', [$id]);
    }

    public static function items(int $orderId): array
    {
        return DB::all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]);
    }

    /** Pagamento confirmado pelo gateway (idempotente). Só aqui os vouchers são emitidos. */
    public static function markPaid(int $orderId, ?string $metodo = null, ?string $gwStatus = null): string
    {
        $r = DB::tx(function () use ($orderId, $metodo, $gwStatus) {
            $o = self::find($orderId);
            if (!$o) return 'Pedido inexistente';
            if ($o['status'] === 'cancelado' && !$o['paid_at']) {
                // Pagou no mesmo instante em que cancelou: registra para o administrador devolver o dinheiro
                DB::update('orders', ['paid_at' => now(), 'updated_at' => now(), 'gateway_status' => $gwStatus], 'id = :id', ['id' => $orderId]);
                return 'Pago depois de cancelado: estornar';
            }
            if (!in_array($o['status'], ['aguardando_pagamento', 'expirado'], true)) return 'Já processado (' . $o['status'] . ')';
            // Dois avisos do gateway ao mesmo tempo: só um passa daqui
            if (!DB::run("UPDATE orders SET status = 'pago', paid_at = ?, updated_at = ?, forma_pagamento = ?, gateway_status = ? WHERE id = ? AND status = ?",
                [now(), now(), $metodo ? strtolower($metodo) : $o['forma_pagamento'], $gwStatus, $orderId, $o['status']])->rowCount()) return 'Já processado';
            if ($o['status'] === 'expirado') self::reserveAgain($orderId); // pagou depois de expirar: tenta reservar de novo
            Vouchers::issue($orderId);
            foreach (self::items($orderId) as $it) {
                DB::run('UPDATE offers SET vendidos = vendidos + ? WHERE id = ?', [$it['quantidade'], $it['offer_id']]);
            }
            Referrals::onOrderPaid($o);
            Central::pedidoPago($o);
            if ($o['coupon_id']) DB::run('UPDATE coupons SET usos = usos + 1 WHERE id = ?', [$o['coupon_id']]);
            notify(null, (int)$o['clinic_id'], 'Novo pedido pago ' . $o['codigo'] . ' — ' . money($o['total']), 'painel/pedido/' . $o['id'], 'pedido');
            $cl = DB::one('SELECT c.email, u.email AS gestor FROM clinics c JOIN users u ON u.id = c.user_id WHERE c.id = ?', [$o['clinic_id']]);
            Mailer::send($cl['email'] ?: $cl['gestor'], 'Novo pedido pago ' . $o['codigo'] . ' — Facilit Saúde',
                "Você recebeu um novo pedido pago de " . money($o['total']) . ".\n\nAceite e combine o horário com o paciente pelo painel:\n" . url('painel/pedido/' . $o['id']));
            notify((int)$o['user_id'], null, 'Pagamento aprovado! Seu voucher e os contatos da clínica já estão no pedido.', 'pedido/' . $o['codigo'], 'pagamento');
            return 'Pago';
        });
        if ($r === 'Pago') Vouchers::deliver($orderId);
        return $r;
    }

    public static function markRefunded(int $orderId, string $why = ''): string
    {
        $o = self::find($orderId);
        if (!$o || $o['status'] === 'estornado') return 'Ignorado';
        DB::update('orders', ['status' => 'estornado', 'canceled_at' => now(), 'updated_at' => now(),
            'motivo_cancelamento' => $o['motivo_cancelamento'] ?: ('Estorno: ' . $why)], 'id = :id', ['id' => $orderId]);
        Vouchers::invalidar($orderId, 'estornado');
        if (!in_array($o['status'], ['cancelado', 'expirado'], true)) { // nesses casos a vaga já tinha voltado
            self::releaseStock($orderId);
            Referrals::onOrderCanceled($orderId);
            Central::pedidoCancelado($o);
        }
        notify((int)$o['user_id'], null, 'O pedido ' . $o['codigo'] . ' foi estornado.', 'pedido/' . $o['codigo'], 'pedido');
        notify(null, (int)$o['clinic_id'], 'Pedido ' . $o['codigo'] . ' estornado.', 'painel/pedido/' . $o['id'], 'pedido');
        return 'Estornado';
    }

    public static function expire(int $orderId, string $why = ''): string
    {
        $o = self::find($orderId);
        if (!$o || $o['status'] !== 'aguardando_pagamento') return 'Ignorado';
        DB::update('orders', ['status' => 'expirado', 'updated_at' => now(), 'motivo_cancelamento' => 'Pagamento não realizado'],
            'id = :id', ['id' => $orderId]);
        self::releaseStock($orderId);
        Referrals::onOrderCanceled($orderId);
        Central::pedidoCancelado($o);
        self::voidCharge($o);
        return 'Expirado';
    }

    /** Expira pedidos sem pagamento após o prazo configurado (executado de forma preguiçosa). */
    public static function expireStale(): void
    {
        $h = max(1, (int)setting('pedido_expira_horas', 48));
        $limite = date('Y-m-d H:i:s', strtotime("-$h hours"));
        foreach (DB::all("SELECT id FROM orders WHERE status = 'aguardando_pagamento' AND created_at < ? ORDER BY id LIMIT 5", [$limite]) as $r) {
            self::expire((int)$r['id']);
        }
        // Cobranças que o gateway não deixou cancelar na hora: tenta de novo a cada 2 minutos, por alguns dias
        foreach (DB::all("SELECT * FROM orders WHERE status IN ('cancelado','expirado') AND gateway_status = 'cancelar' AND paid_at IS NULL AND updated_at < ? AND created_at > ? LIMIT 2",
            [date('Y-m-d H:i:s', time() - 120), date('Y-m-d H:i:s', time() - 5 * 86400)]) as $o) {
            if (DB::run('UPDATE orders SET updated_at = ? WHERE id = ? AND updated_at = ?', [now(), $o['id'], $o['updated_at']])->rowCount()) self::voidCharge($o);
        }
    }

    /** Sem isto o cliente ainda conseguiria pagar uma cobrança de pedido cancelado. */
    private static function voidCharge(array $o): void
    {
        try {
            PaymentGateway::for($o['gateway'])->void($o);
            DB::run("UPDATE orders SET gateway_status = 'cancelada' WHERE id = ? AND paid_at IS NULL", [$o['id']]);
        } catch (Throwable $e) {
            DB::run("UPDATE orders SET gateway_status = 'cancelar' WHERE id = ? AND paid_at IS NULL", [$o['id']]);
            log_app('Cobrança não cancelada no gateway', ['pedido' => $o['codigo'], 'erro' => $e->getMessage()]);
        }
    }

    /** Pedidos cancelados que foram pagos e ainda não tiveram o dinheiro devolvido. */
    public static function pendingRefunds(): array
    {
        return DB::all("SELECT o.id, o.codigo, o.total, o.gateway_status, u.nome AS paciente FROM orders o JOIN users u ON u.id = o.user_id WHERE o.status = 'cancelado' AND o.paid_at IS NOT NULL ORDER BY o.id");
    }

    /** Pedidos sem cobrança: o gateway recusou (carteira errada, split desligado, comissão menor que a tarifa). */
    public static function withoutCharge(): array
    {
        return DB::all("SELECT o.id, o.codigo, o.total, c.nome AS clinica FROM orders o JOIN clinics c ON c.id = o.clinic_id
            WHERE o.status = 'aguardando_pagamento' AND o.gateway IN ('asaas','mercadopago') AND o.gateway_payment_id IS NULL AND o.created_at < ? ORDER BY o.id DESC LIMIT 10", [date('Y-m-d H:i:s', time() - 60)]);
    }

    private static function releaseStock(int $orderId): void
    {
        foreach (self::items($orderId) as $it) {
            DB::run('UPDATE offers SET estoque = estoque + ? WHERE id = ? AND estoque IS NOT NULL', [$it['quantidade'], $it['offer_id']]);
            if ($it['campaign_id']) DB::run('UPDATE campaign_items SET reservados = CASE WHEN reservados >= ? THEN reservados - ? ELSE 0 END WHERE campaign_id = ? AND offer_id = ?',
                [$it['quantidade'], $it['quantidade'], $it['campaign_id'], $it['offer_id']]);
        }
    }

    private static function reserveAgain(int $orderId): void
    {
        foreach (self::items($orderId) as $it) {
            DB::run('UPDATE offers SET estoque = CASE WHEN estoque >= ? THEN estoque - ? ELSE 0 END WHERE id = ? AND estoque IS NOT NULL',
                [$it['quantidade'], $it['quantidade'], $it['offer_id']]);
            if ($it['campaign_id']) DB::run('UPDATE campaign_items SET reservados = reservados + ? WHERE campaign_id = ? AND offer_id = ?', [$it['quantidade'], $it['campaign_id'], $it['offer_id']]);
        }
    }

    /* ---------- Ações da clínica ---------- */

    public static function confirm(array $o): void
    {
        if ($o['status'] !== 'pago') throw new RuntimeException('Só é possível aceitar pedidos pagos.');
        DB::update('orders', ['status' => 'confirmado', 'confirmed_at' => now(), 'updated_at' => now()], 'id = :id', ['id' => $o['id']]);
        notify((int)$o['user_id'], null, 'A clínica aceitou seu pedido ' . $o['codigo'] . '. Combine o horário pelo chat.', 'pedido/' . $o['codigo'], 'pedido');
    }

    public static function schedule(array $o, string $quando): void
    {
        if (!in_array($o['status'], ['pago', 'confirmado', 'agendado'], true)) throw new RuntimeException('Este pedido não pode ser agendado.');
        $t = strtotime($quando);
        if ($t && $t < time()) throw new RuntimeException('Escolha uma data e um horário que ainda não passaram.');
        if (!$t) throw new RuntimeException('Data/hora inválida.');
        DB::update('orders', ['status' => 'agendado', 'agendado_para' => date('Y-m-d H:i:s', $t),
            'confirmed_at' => $o['confirmed_at'] ?: now(), 'updated_at' => now()], 'id = :id', ['id' => $o['id']]);
        notify((int)$o['user_id'], null, 'Atendimento agendado para ' . date('d/m/Y \à\s H:i', $t) . ' (' . $o['codigo'] . ').', 'pedido/' . $o['codigo'], 'agenda');
        $pac = DB::one('SELECT email, nome FROM users WHERE id = ?', [$o['user_id']]);
        Mailer::send($pac['email'], 'Seu atendimento foi agendado — Facilit Saúde',
            'Olá, ' . explode(' ', $pac['nome'])[0] . "!\n\nSeu atendimento do pedido " . $o['codigo'] . ' foi agendado para ' . date('d/m/Y \à\s H:i', $t)
            . ".\nApresente o voucher " . Vouchers::formatar($o['voucher']) . " na recepção.\n\nDetalhes: " . url('pedido/' . $o['codigo']));
    }

    /** Registra o uso de um voucher do pedido. O pedido vira "realizado" quando todos forem usados. */
    public static function complete(array $o, string $voucher, int $sessao = 0): string
    {
        if (!in_array($o['status'], ['pago', 'confirmado', 'agendado'], true)) throw new RuntimeException('Este pedido não pode ser finalizado.');
        $v = Vouchers::porCodigo($voucher);
        if (!$v || (int)$v['order_id'] !== (int)$o['id']) throw new RuntimeException('Código do voucher não confere.');
        return Vouchers::usar($v, (int)$o['clinic_id'], $sessao ?: (int)$v['usadas'] + 1, 'codigo');
    }

    /** Cancelamento (pela clínica, pelo paciente ou pelo admin). Estorna se já estava pago. */
    public static function cancel(array $o, string $motivo, string $por): string
    {
        if (in_array($o['status'], ['realizado', 'cancelado', 'estornado', 'expirado'], true)) {
            throw new RuntimeException('Este pedido não pode mais ser cancelado.');
        }
        // Reserva o cancelamento antes de falar com o gateway: dois cliques não estornam nem devolvem a vaga duas vezes
        $semUso = $por === 'admin' ? '' : ' AND NOT EXISTS (SELECT 1 FROM voucher_uses x JOIN vouchers v ON v.id = x.voucher_id WHERE v.order_id = orders.id)';
        if ($semUso && Vouchers::usou((int)$o['id'])) throw new RuntimeException('Já houve atendimento neste pedido. Para devolver a parte não usada, fale com a equipe Facilit Saúde.');
        if (!DB::run("UPDATE orders SET status = 'cancelado', canceled_at = ?, updated_at = ?, motivo_cancelamento = ? WHERE id = ? AND status = ?$semUso",
            [now(), now(), "[$por] " . mb_substr($motivo, 0, 200), $o['id'], $o['status']])->rowCount()) {
            throw new RuntimeException('Este pedido acabou de mudar de situação. Atualize a página.');
        }
        Vouchers::invalidar((int)$o['id'], 'cancelado');
        $estornado = false;
        if ($o['status'] !== 'aguardando_pagamento') {
            $clinic = DB::one('SELECT * FROM clinics WHERE id = ?', [$o['clinic_id']]);
            try {
                $estornado = PaymentGateway::for($o['gateway'])->refund($o, $clinic);
            } catch (Throwable $e) {
                log_app('Falha no estorno', ['pedido' => $o['codigo'], 'erro' => $e->getMessage()]);
            }
        }
        $novo = $estornado ? 'estornado' : 'cancelado';
        if ($estornado) {
            DB::update('orders', ['status' => 'estornado', 'updated_at' => now()], 'id = :id', ['id' => $o['id']]);
            Vouchers::invalidar((int)$o['id'], 'estornado');
        }
        self::releaseStock((int)$o['id']);
        Referrals::onOrderCanceled((int)$o['id']);
        Central::pedidoCancelado($o);
        if ($o['status'] === 'aguardando_pagamento') self::voidCharge($o);
        $pendente = $o['status'] !== 'aguardando_pagamento' && !$estornado;
        notify((int)$o['user_id'], null, 'Pedido ' . $o['codigo'] . ' cancelado' . ($estornado ? ' e estornado' : ($pendente ? '. A Facilit Saúde vai devolver o valor pago' : '')) . '.', 'pedido/' . $o['codigo'], 'pedido');
        notify(null, (int)$o['clinic_id'], 'Pedido ' . $o['codigo'] . ' cancelado (' . $por . ').', 'painel/pedido/' . $o['id'], 'pedido');
        if ($pendente) {
            if (setting('contato_email')) Mailer::send((string)setting('contato_email'), 'Estorno manual: pedido ' . $o['codigo'],
                'O pedido ' . $o['codigo'] . ' (' . money($o['total']) . ") foi cancelado, mas a devolução ainda não saiu.\nEntre no painel do gateway e autorize ou faça o estorno.\n\n" . url('admin/pedidos/' . $o['id']));
            log_app('Cancelamento pago sem estorno automático — estornar manualmente no gateway', ['pedido' => $o['codigo']]);
        }
        return $novo;
    }

    public static function addMessage(int $orderId, string $autor, ?int $userId, string $texto): void
    {
        $texto = trim($texto);
        if ($texto === '') return;
        DB::insert('messages', ['order_id' => $orderId, 'autor' => $autor, 'user_id' => $userId,
            'texto' => mb_substr($texto, 0, 2000), 'created_at' => now()]);
        $o = self::find($orderId);
        if ($autor === 'clinica') {
            notify((int)$o['user_id'], null, 'Nova mensagem da clínica sobre o pedido ' . $o['codigo'], 'pedido/' . $o['codigo'], 'mensagem');
        } else {
            notify(null, (int)$o['clinic_id'], 'Nova mensagem do paciente no pedido ' . $o['codigo'], 'painel/pedido/' . $o['id'], 'mensagem');
        }
    }

    public static function messages(int $orderId, string $leitor): array
    {
        DB::run('UPDATE messages SET lida_em = ? WHERE order_id = ? AND autor <> ? AND lida_em IS NULL', [now(), $orderId, $leitor]);
        return DB::all('SELECT * FROM messages WHERE order_id = ? ORDER BY id', [$orderId]);
    }
}
