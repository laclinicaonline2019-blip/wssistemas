<?php
declare(strict_types=1);

/**
 * Compara cada pedido com a cobrança real no Asaas: valor, repasse da clínica, pagamento e estorno.
 * Só lê o Asaas. Nada é alterado sozinho: a correção depende do botão do administrador.
 */
final class Conciliacao
{
    private const PAGO = ['CONFIRMED', 'RECEIVED'];
    private const DEVOLVIDO = ['REFUNDED', 'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE', 'AWAITING_CHARGEBACK_REVERSAL'];
    private const ATIVO = ['pago', 'confirmado', 'agendado', 'realizado'];
    private const MAX_AVULSAS = 25; // cobranças buscadas uma a uma por rodada

    public static function ready(): bool
    {
        return (bool)setting('asaas_api_key');
    }

    /** Confere os últimos 60 dias, no máximo uma vez a cada 12 horas. Roda depois que a página do administrador já foi entregue. */
    public static function auto(): void
    {
        if (!self::ready() || (string)setting('conciliacao_tentativa', '') > date('Y-m-d H:i:s', time() - 12 * 3600)) return;
        set_setting('conciliacao_tentativa', now());
        register_shutdown_function(function () {
            session_write_close();
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            else return; // sem isso o administrador ficaria esperando; use o botão ou o cron.php
            ignore_user_abort(true);
            try {
                self::run(date('Y-m-d', strtotime('-60 days')), date('Y-m-d'));
            } catch (Throwable $e) {
                log_app('Conciliação automática falhou', ['erro' => $e->getMessage()]);
            }
        });
    }

    /** A chave do Asaas em uso só enxerga um ambiente. Pedidos de teste e de produção nunca se misturam. */
    public static function ambiente(): string
    {
        return PaymentGateway::sandbox() ? 'sandbox' : 'producao';
    }

    /** @return array{pedidos:int, faltam:int} */
    public static function run(string $de, string $ate): array
    {
        $mysql = DB::driver() !== 'sqlite';
        if ($mysql && !DB::value("SELECT GET_LOCK(CONCAT('facilit_conciliacao_', MD5(DATABASE())), 0)")) throw new RuntimeException('Já existe uma conferência em andamento. Aguarde um minuto.');
        try {
            @set_time_limit(180);
            $gw = new AsaasGateway();
            $pedidos = DB::all("SELECT o.*, c.asaas_wallet_id FROM orders o JOIN clinics c ON c.id = o.clinic_id
                WHERE o.gateway = 'asaas' AND COALESCE(o.ambiente, ?) = ? AND o.created_at BETWEEN ? AND ? ORDER BY o.id", [self::ambiente(), self::ambiente(), "$de 00:00:00", "$ate 23:59:59"]);
            // A cobrança pode ter sido criada depois do pedido, numa nova tentativa
            [$lista, $completa] = $gw->listPayments($de, date('Y-m-d', strtotime($ate . ' +3 days')));
            $porId = $porRef = [];
            foreach ($lista as $p) {
                $porId[$p['id']] = $p;
                if (!empty($p['externalReference'])) $porRef[$p['externalReference']][] = $p;
            }
            $avulsas = $faltam = 0;
            foreach ($pedidos as $o) {
                $p = $porId[(string)$o['gateway_payment_id']] ?? ($porRef[$o['codigo']][0] ?? null);
                if (!$p && !$o['gateway_payment_id'] && !$o['paid_at']) continue; // nunca chegou a existir cobrança
                $encerrado = in_array($o['status'], ['cancelado', 'expirado'], true) && !$o['paid_at'];
                if (!$p && $o['gateway_payment_id'] && (!$encerrado || !$completa)) {
                    if ($avulsas++ >= self::MAX_AVULSAS) { $faltam++; continue; }
                    $p = $gw->payment($o['gateway_payment_id']);
                }
                self::save($o, $p, self::evaluate($o, $p, $porRef[$o['codigo']] ?? []));
            }
            // Dinheiro que entrou no Asaas com código da Facilit, mas sem pedido aqui
            foreach ($porRef as $ref => $ps) {
                if (!preg_match('/^FS\d{11}$/', (string)$ref) || DB::value('SELECT COUNT(*) FROM orders WHERE codigo = ?', [$ref])) continue;
                foreach ($ps as $p) {
                    if (!in_array($p['status'], self::PAGO, true)) continue;
                    self::save(null, $p, ['divergente', self::ambiente() === 'sandbox' ? 'Pagamento de teste no Asaas sem pedido aqui. Costuma ser de outra instalação que usou a mesma conta de testes.' : 'Pagamento no Asaas sem pedido no sistema.', null]);
                    break;
                }
            }
            set_setting('conciliacao_em', now());
            return ['pedidos' => count($pedidos) - $faltam, 'faltam' => $faltam];
        } finally {
            if ($mysql) DB::value("SELECT RELEASE_LOCK(CONCAT('facilit_conciliacao_', MD5(DATABASE())))");
        }
    }

    /**
     * @param array|null $p cobrança no Asaas
     * @param array $irmas cobranças com o mesmo código de pedido
     * @return array{0:string,1:string,2:?string} situação (ok, pendente, divergente), explicação e correção possível
     */
    public static function evaluate(array $o, ?array $p, array $irmas = []): array
    {
        $ativo = in_array($o['status'], self::ATIVO, true);
        if (!$p) {
            if (!$o['paid_at']) return $o['status'] === 'aguardando_pagamento' ? ['divergente', 'A cobrança não existe mais no Asaas.', null] : ['ok', 'Não foi pago e a cobrança foi cancelada.', null];
            return ['divergente', 'Consta como pago aqui, mas a cobrança não existe no Asaas.', null];
        }
        $st = (string)$p['status'];
        $pago = in_array($st, self::PAGO, true);
        $ref = self::refunds($p);
        $devolvido = in_array($st, self::DEVOLVIDO, true);

        if (count(array_filter($irmas, fn($x) => in_array($x['status'], self::PAGO, true))) > 1) return ['divergente', 'O cliente pagou mais de uma cobrança deste pedido. Devolva a repetida.', null];
        if (abs((float)$p['value'] - (float)$o['total']) >= 0.005) return ['divergente', 'Valor diferente: ' . money($o['total']) . ' aqui e ' . money($p['value']) . ' no Asaas.', null];

        if ($devolvido) {
            if ($st !== 'REFUNDED') return ['divergente', 'O cliente contestou a compra no cartão (chargeback). Responda no painel do Asaas.', $o['status'] === 'estornado' ? null : 'estornar'];
            if ($o['status'] !== 'estornado') return ['divergente', 'Devolvido no Asaas, mas aqui o pedido está como ' . order_status_label($o['status']) . '.', 'estornar'];
            foreach ($p['split'] ?? [] as $s) {
                if (!in_array($s['status'], ['REFUNDED', 'CANCELLED'], true)) return ['pendente', 'Cliente recebeu de volta. Falta voltar a parte da clínica.', null];
            }
            return ['ok', 'Devolvido ao cliente, e a parte da clínica voltou.', null];
        }
        if ($pago) {
            if ($o['status'] === 'cancelado' && $o['paid_at']) {
                return ['pendente', $ref['aguardando'] ? 'Autorize a devolução no Asaas com SMS ou Token.' : 'Cancelado: falta devolver o dinheiro ao cliente.', null];
            }
            if ($o['status'] === 'estornado') return ['divergente', 'Consta como devolvido aqui, mas o Asaas não registrou a devolução. Confirme se foi feita por fora.', null];
            if (!$ativo) return ['divergente', 'Pago no Asaas, mas aqui o pedido está como ' . order_status_label($o['status']) . '.', 'pagar'];
            if ($ref['feito'] > 0) return ['divergente', 'Devolução parcial de ' . money($ref['feito']) . ' feita no Asaas.', null];
            if ($ref['aguardando']) return ['divergente', 'Existe uma devolução em andamento no Asaas para um pedido ativo.', null];
            return self::evaluateSplit($o, $p);
        }
        if ($st === 'RECEIVED_IN_CASH') return ['divergente', 'Marcado no Asaas como recebido em dinheiro: não houve split.', null];
        if ($ativo || $o['paid_at']) return ['divergente', 'Consta como pago aqui, mas no Asaas ainda não foi pago.', null];
        if (!empty($p['deleted'])) return $o['status'] === 'aguardando_pagamento' ? ['divergente', 'A cobrança foi apagada no Asaas.', null] : ['ok', 'Não foi pago e a cobrança foi cancelada.', null];
        if ($o['status'] === 'aguardando_pagamento') return ['pendente', 'Aguardando o cliente pagar.', null];
        return ['divergente', 'Pedido encerrado, mas o cliente ainda consegue pagar a cobrança.', 'cancelar'];
    }

    private static function evaluateSplit(array $o, array $p): array
    {
        $s = $p['split'] ?? [];
        if (!$s) return ['divergente', 'A cobrança saiu sem split: a clínica não recebeu a parte dela.', null];
        if (abs(self::repasse($p) - (float)$o['clinic_value']) >= 0.005) return ['divergente', 'Repasse diferente: ' . money($o['clinic_value']) . ' aqui e ' . money(self::repasse($p)) . ' no Asaas.', null];
        foreach ($s as $x) {
            if (strcasecmp((string)$x['walletId'], (string)$o['asaas_wallet_id']) !== 0) return ['divergente', 'O repasse foi para uma carteira diferente da cadastrada hoje na clínica.', null];
            if ($x['status'] === 'DONE') continue;
            if (in_array($x['status'], ['PENDING', 'PROCESSING', 'AWAITING_CREDIT'], true)) {
                $dia = $p['estimatedCreditDate'] ?? null;
                return $p['status'] === 'CONFIRMED'
                    ? ['ok', 'Pago. A clínica recebe quando o cartão for creditado' . ($dia ? ', em ' . date_br($dia, false) : '') . '.', null]
                    : ['pendente', 'Pago. O repasse da clínica está sendo processado.', null];
            }
            return ['divergente', 'O repasse da clínica não saiu (situação ' . $x['status'] . ' no Asaas).', null];
        }
        return ['ok', 'Pago e repassado à clínica.', null];
    }

    private static function repasse(array $p): float
    {
        return round(array_sum(array_map(fn($s) => (float)($s['totalValue'] ?? 0), $p['split'] ?? [])), 2);
    }

    private static function refunds(array $p): array
    {
        $r = ['feito' => 0.0, 'aguardando' => false];
        foreach ($p['refunds'] ?? [] as $x) {
            if ($x['status'] === 'DONE') $r['feito'] += (float)$x['value'];
            elseif ($x['status'] !== 'CANCELLED') $r['aguardando'] = true;
        }
        return $r;
    }

    private static function save(?array $o, ?array $p, array $av): void
    {
        [$sit, $det, $acao] = $av;
        $pago = $p && in_array($p['status'], self::PAGO, true);
        $taxa = $p ? round((float)$p['value'] - (float)($p['netValue'] ?? $p['value']), 2) : 0.0;
        // No estorno de Pix o Asaas fica com a tarifa; no cartão ainda não creditado, não há cobrança
        $perdida = $p && $p['status'] === 'REFUNDED' && $p['billingType'] === 'PIX' ? $taxa : 0.0;
        $rep = $pago ? self::repasse($p) : 0.0;
        $codigo = mb_substr((string)($o['codigo'] ?? $p['externalReference']), 0, 100);
        $d = ['order_id' => $o['id'] ?? null, 'payment_id' => $p['id'] ?? ($o['gateway_payment_id'] ?? null), 'data' => substr((string)($o['created_at'] ?? $p['dateCreated']), 0, 10),
            'situacao' => $sit, 'detalhe' => mb_substr($det, 0, 255), 'acao' => $acao, 'status_asaas' => $p['status'] ?? null, 'forma' => $p['billingType'] ?? null,
            'valor' => $pago ? $p['value'] : 0, 'repasse' => $rep, 'tarifa' => $pago ? $taxa : $perdida,
            'liquido' => $pago ? round((float)$p['value'] - $taxa - $rep, 2) : -$perdida, 'conferido_em' => now(), 'ambiente' => $o['ambiente'] ?? self::ambiente()];
        $a = DB::one('SELECT id, detalhe, motivo_visto FROM reconciliations WHERE codigo = ?', [$codigo]);
        if (!$a) DB::insert('reconciliations', $d + ['codigo' => $codigo]);
        else DB::update('reconciliations', $d + ($a['detalhe'] !== $d['detalhe'] && $a['motivo_visto'] === null ? ['visto_em' => null] : []), 'id = :id', ['id' => $a['id']]);
    }

    /** Corrige um pedido, sempre depois de consultar o Asaas de novo. */
    public static function fix(int $id): string
    {
        $x = DB::one('SELECT * FROM reconciliations WHERE id = ?', [$id]);
        if (!$x || !$x['order_id'] || !$x['acao']) throw new RuntimeException('Este caso não tem correção automática.');
        $gw = new AsaasGateway();
        $o = self::order((int)$x['order_id']);
        $p = $gw->payment((string)$x['payment_id']);
        $av = self::evaluate($o, $p, $gw->paymentsOf($o['codigo']));
        if ($av[2] === 'pagar') Orders::markPaid((int)$o['id'], $p['billingType'] ?? null, 'conciliacao');
        elseif ($av[2] === 'estornar') Orders::markRefunded((int)$o['id'], 'conciliação com o Asaas');
        elseif ($av[2] === 'cancelar') $gw->void(['gateway_payment_id' => $x['payment_id']] + $o);
        self::recheck($id);
        return (string)DB::value('SELECT detalhe FROM reconciliations WHERE id = ?', [$id]);
    }

    public static function recheck(int $id): void
    {
        $x = DB::one('SELECT * FROM reconciliations WHERE id = ?', [$id]);
        if (!$x || !$x['order_id']) return;
        $o = self::order((int)$x['order_id']);
        $gw = new AsaasGateway();
        $p = $x['payment_id'] ? $gw->payment($x['payment_id']) : null;
        self::save($o, $p, self::evaluate($o, $p, $gw->paymentsOf($o['codigo'])));
    }

    private static function order(int $id): array
    {
        return DB::one('SELECT o.*, c.asaas_wallet_id FROM orders o JOIN clinics c ON c.id = o.clinic_id WHERE o.id = ?', [$id]);
    }

    public static function abertas(): int
    {
        return (int)DB::value("SELECT COUNT(*) FROM reconciliations WHERE situacao = 'divergente' AND visto_em IS NULL AND COALESCE(ambiente, ?) = ?", [self::ambiente(), self::ambiente()]);
    }

    /** Marca em lote os pagamentos sem pedido (ex.: testes de outra instalação). Nada é apagado: ficam na lista com o motivo. */
    public static function marcarSemPedido(string $mes, string $motivo): int
    {
        if (mb_strlen(trim($motivo)) < 5) throw new RuntimeException('Escreva o motivo. Ex.: testes feitos em outra instalação.');
        return DB::run("UPDATE reconciliations SET visto_em = ?, motivo_visto = ? WHERE order_id IS NULL AND visto_em IS NULL AND situacao = 'divergente' AND COALESCE(ambiente, ?) = ? AND data BETWEEN ? AND ?",
            [now(), mb_substr(trim($motivo), 0, 190), self::ambiente(), self::ambiente(), $mes . '-01', date('Y-m-t', strtotime($mes . '-01'))])->rowCount();
    }
}
