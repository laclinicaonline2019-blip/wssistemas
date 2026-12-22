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
    /** % de comissão aplicável: clínica (negociada) > categoria > padrão da plataforma. */
    public static function commissionPct(array $clinic, ?float $categoryPct): float
    {
        if ($clinic['commission_pct'] !== null && $clinic['commission_pct'] !== '') return (float)$clinic['commission_pct'];
        if ($categoryPct !== null) return $categoryPct;
        return (float)setting('comissao_padrao', 12);
    }

    /**
     * Calcula valores do pedido e o split.
     * @param array $lines  linhas do carrinho já carregadas do banco (offer + quantidade)
     * @return array{subtotal:float,desconto:float,total:float,commission_value:float,clinic_value:float,commission_pct:float,coupon:?array,coupon_error:?string}
     */
    public static function quote(array $clinic, array $lines, ?string $couponCode, int $userId): array
    {
        $subtotal = 0.0;
        $commission = 0.0;
        foreach ($lines as $l) {
            $lineTotal = round((float)$l['preco'] * (int)$l['quantidade'], 2);
            $subtotal += $lineTotal;
            $catPct = $l['cat_commission'] !== null ? (float)$l['cat_commission'] : null;
            $commission += $lineTotal * self::commissionPct($clinic, $catPct) / 100;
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

        return [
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
    public static function loadLines(array $cartItems): array
    {
        if (!$cartItems) return [];
        $ids = array_map('intval', array_keys($cartItems));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::all("SELECT o.*, c.nome AS categoria, c.commission_pct AS cat_commission
                         FROM offers o JOIN categories c ON c.id = o.category_id
                         WHERE o.id IN ($in) AND o.ativo = 1", $ids);
        foreach ($rows as &$r) $r['quantidade'] = max(1, (int)$cartItems[$r['id']]);
        return $rows;
    }

    /** Cria o pedido reservando as vagas. Lança exceção em caso de falta de vagas. */
    public static function create(array $user, array $clinic, array $lines, array $q, string $gateway, ?string $obs): array
    {
        return DB::tx(function () use ($user, $clinic, $lines, $q, $gateway, $obs) {
            foreach ($lines as $l) {
                if ($l['estoque'] !== null) {
                    $ok = DB::run('UPDATE offers SET estoque = estoque - ? WHERE id = ? AND estoque >= ?',
                        [$l['quantidade'], $l['id'], $l['quantidade']])->rowCount();
                    if (!$ok) throw new RuntimeException('Não há mais vagas suficientes para "' . $l['titulo'] . '".');
                }
            }
            do { $codigo = 'FS' . date('ymd') . random_code(5, '0123456789'); }
            while (DB::value('SELECT COUNT(*) FROM orders WHERE codigo = ?', [$codigo]));

            $validade = max(array_map(fn($l) => (int)$l['validade_dias'], $lines)) ?: 60;
            $id = DB::insert('orders', [
                'codigo' => $codigo, 'user_id' => $user['id'], 'clinic_id' => $clinic['id'], 'status' => 'aguardando_pagamento',
                'subtotal' => $q['subtotal'], 'desconto' => $q['desconto'], 'total' => $q['total'],
                'coupon_id' => $q['coupon']['id'] ?? null, 'cupom_custeado_por' => $q['coupon']['custeado_por'] ?? null,
                'commission_pct' => $q['commission_pct'], 'commission_value' => $q['commission_value'], 'clinic_value' => $q['clinic_value'],
                'gateway' => $gateway, 'voucher' => random_code(6), 'observacao' => $obs ? mb_substr($obs, 0, 1000) : null,
                'valido_ate' => date('Y-m-d H:i:s', strtotime("+$validade days")), 'created_at' => now(),
            ]);
            foreach ($lines as $l) {
                DB::insert('order_items', [
                    'order_id' => $id, 'offer_id' => $l['id'], 'titulo' => $l['titulo'], 'categoria' => $l['categoria'],
                    'quantidade' => $l['quantidade'], 'preco_unit' => $l['preco'], 'preco_cheio' => $l['preco_cheio'],
                    'total' => round((float)$l['preco'] * $l['quantidade'], 2),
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

    /** Pagamento confirmado pelo gateway (idempotente). */
    public static function markPaid(int $orderId, ?string $metodo = null, ?string $gwStatus = null): string
    {
        return DB::tx(function () use ($orderId, $metodo, $gwStatus) {
            $o = self::find($orderId);
            if (!$o) return 'Pedido inexistente';
            if (!in_array($o['status'], ['aguardando_pagamento', 'expirado'], true)) return 'Já processado (' . $o['status'] . ')';
            if ($o['status'] === 'expirado') self::reserveAgain($orderId); // pagou depois de expirar: tenta reservar de novo
            DB::update('orders', [
                'status' => 'pago', 'paid_at' => now(), 'updated_at' => now(),
                'forma_pagamento' => $metodo ? strtolower($metodo) : $o['forma_pagamento'], 'gateway_status' => $gwStatus,
            ], 'id = :id', ['id' => $orderId]);
            foreach (self::items($orderId) as $it) {
                DB::run('UPDATE offers SET vendidos = vendidos + ? WHERE id = ?', [$it['quantidade'], $it['offer_id']]);
            }
            if ($o['coupon_id']) DB::run('UPDATE coupons SET usos = usos + 1 WHERE id = ?', [$o['coupon_id']]);
            notify(null, (int)$o['clinic_id'], 'Novo pedido pago ' . $o['codigo'] . ' — ' . money($o['total']), 'painel/pedido/' . $o['id'], 'pedido');
            $cl = DB::one('SELECT c.email, u.email AS gestor FROM clinics c JOIN users u ON u.id = c.user_id WHERE c.id = ?', [$o['clinic_id']]);
            Mailer::send($cl['email'] ?: $cl['gestor'], 'Novo pedido pago ' . $o['codigo'] . ' — Facilit Saúde',
                "Você recebeu um novo pedido pago de " . money($o['total']) . ".\n\nAceite e combine o horário com o paciente pelo painel:\n" . url('painel/pedido/' . $o['id']));
            notify((int)$o['user_id'], null, 'Pagamento aprovado! A clínica vai confirmar seu atendimento.', 'pedido/' . $o['codigo'], 'pagamento');
            return 'Pago';
        });
    }

    public static function markRefunded(int $orderId, string $why = ''): string
    {
        $o = self::find($orderId);
        if (!$o || $o['status'] === 'estornado') return 'Ignorado';
        DB::update('orders', ['status' => 'estornado', 'canceled_at' => now(), 'updated_at' => now(),
            'motivo_cancelamento' => $o['motivo_cancelamento'] ?: ('Estorno: ' . $why)], 'id = :id', ['id' => $orderId]);
        self::releaseStock($orderId);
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
        return 'Expirado';
    }

    /** Expira pedidos sem pagamento após o prazo configurado (executado de forma preguiçosa). */
    public static function expireStale(): void
    {
        $h = max(1, (int)setting('pedido_expira_horas', 48));
        $limite = date('Y-m-d H:i:s', strtotime("-$h hours"));
        foreach (DB::all("SELECT id FROM orders WHERE status = 'aguardando_pagamento' AND created_at < ?", [$limite]) as $r) {
            self::expire((int)$r['id']);
        }
    }

    private static function releaseStock(int $orderId): void
    {
        foreach (self::items($orderId) as $it) {
            DB::run('UPDATE offers SET estoque = estoque + ? WHERE id = ? AND estoque IS NOT NULL', [$it['quantidade'], $it['offer_id']]);
        }
    }

    private static function reserveAgain(int $orderId): void
    {
        foreach (self::items($orderId) as $it) {
            DB::run('UPDATE offers SET estoque = CASE WHEN estoque >= ? THEN estoque - ? ELSE 0 END WHERE id = ? AND estoque IS NOT NULL',
                [$it['quantidade'], $it['quantidade'], $it['offer_id']]);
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
        if (!$t) throw new RuntimeException('Data/hora inválida.');
        DB::update('orders', ['status' => 'agendado', 'agendado_para' => date('Y-m-d H:i:s', $t),
            'confirmed_at' => $o['confirmed_at'] ?: now(), 'updated_at' => now()], 'id = :id', ['id' => $o['id']]);
        notify((int)$o['user_id'], null, 'Atendimento agendado para ' . date('d/m/Y \à\s H:i', $t) . ' (' . $o['codigo'] . ').', 'pedido/' . $o['codigo'], 'agenda');
        $pac = DB::one('SELECT email, nome FROM users WHERE id = ?', [$o['user_id']]);
        Mailer::send($pac['email'], 'Seu atendimento foi agendado — Facilit Saúde',
            'Olá, ' . explode(' ', $pac['nome'])[0] . "!\n\nSeu atendimento do pedido " . $o['codigo'] . ' foi agendado para ' . date('d/m/Y \à\s H:i', $t)
            . ".\nApresente o voucher " . $o['voucher'] . " na recepção.\n\nDetalhes: " . url('pedido/' . $o['codigo']));
    }

    public static function complete(array $o, string $voucher): void
    {
        if (!in_array($o['status'], ['pago', 'confirmado', 'agendado'], true)) throw new RuntimeException('Este pedido não pode ser finalizado.');
        if (!hash_equals(strtoupper($o['voucher']), strtoupper(trim($voucher)))) throw new RuntimeException('Código do voucher não confere.');
        DB::update('orders', ['status' => 'realizado', 'done_at' => now(), 'updated_at' => now()], 'id = :id', ['id' => $o['id']]);
        notify((int)$o['user_id'], null, 'Atendimento realizado! Conte como foi e avalie a clínica.', 'pedido/' . $o['codigo'], 'avaliacao');
    }

    /** Cancelamento (pela clínica, pelo paciente ou pelo admin). Estorna se já estava pago. */
    public static function cancel(array $o, string $motivo, string $por): string
    {
        if (in_array($o['status'], ['realizado', 'cancelado', 'estornado', 'expirado'], true)) {
            throw new RuntimeException('Este pedido não pode mais ser cancelado.');
        }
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
        DB::update('orders', ['status' => $novo, 'canceled_at' => now(), 'updated_at' => now(),
            'motivo_cancelamento' => "[$por] " . mb_substr($motivo, 0, 200)], 'id = :id', ['id' => $o['id']]);
        self::releaseStock((int)$o['id']);
        notify((int)$o['user_id'], null, 'Pedido ' . $o['codigo'] . ' cancelado' . ($estornado ? ' e estornado' : '') . '.', 'pedido/' . $o['codigo'], 'pedido');
        notify(null, (int)$o['clinic_id'], 'Pedido ' . $o['codigo'] . ' cancelado (' . $por . ').', 'painel/pedido/' . $o['id'], 'pedido');
        if ($o['status'] !== 'aguardando_pagamento' && !$estornado) {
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
