<?php
declare(strict_types=1);

/**
 * Asaas — split por walletId.
 * A cobrança é criada na conta da plataforma (chave de API da Facilit Saúde) e o
 * split envia a parte da clínica para a carteira (walletId) dela no momento em que
 * o pagamento é recebido. O que não é distribuído (a comissão) fica na conta da plataforma.
 * Docs: https://docs.asaas.com/docs/split-de-pagamento
 */
final class AsaasGateway extends PaymentGateway
{
    public function code(): string { return 'asaas'; }

    private function base(): string
    {
        return self::sandbox() ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3';
    }

    private function call(string $method, string $path, $body = null): array
    {
        $key = decrypt_secret(setting('asaas_api_key'));
        if (!$key) throw new RuntimeException('Chave de API do Asaas não configurada pelo administrador.');
        $r = Http::request($method, $this->base() . $path, ['access_token' => $key], $body);
        if ($r['status'] >= 400) {
            $msg = $r['body']['errors'][0]['description'] ?? ('erro HTTP ' . $r['status']);
            throw new RuntimeException('Asaas: ' . $msg);
        }
        return is_array($r['body']) ? $r['body'] : [];
    }

    public function clinicReady(array $clinic): bool
    {
        return !empty($clinic['asaas_wallet_id']) && setting('asaas_api_key');
    }

    private function customerId(array $customer): string
    {
        $cpf = only_digits($customer['cpf'] ?? '');
        if ($cpf) {
            $found = $this->call('GET', '/customers?cpfCnpj=' . $cpf);
            if (!empty($found['data'][0]['id'])) return $found['data'][0]['id'];
        }
        $c = $this->call('POST', '/customers', [
            'name' => $customer['nome'], 'cpfCnpj' => $cpf, 'email' => $customer['email'],
            'mobilePhone' => only_digits($customer['telefone'] ?? ''), 'externalReference' => 'user-' . $customer['id'],
            'notificationDisabled' => true,
        ]);
        return $c['id'];
    }

    public function createCharge(array $order, array $clinic, array $customer, array $items, array $extra = []): array
    {
        $desc = 'Facilit Saúde ' . $order['codigo'] . ' — ' . implode(', ', array_column($items, 'titulo'));
        $p = $this->call('POST', '/payments', [
            'customer'          => $this->customerId($customer),
            'billingType'       => ($order['formas'] ?? '') === 'PIX' ? 'PIX' : 'UNDEFINED', // paciente escolhe Pix, cartão ou boleto na fatura
            'value'             => (float)$order['total'],
            'dueDate'           => date('Y-m-d', strtotime('+1 day')),
            'description'       => mb_substr($desc, 0, 500),
            'externalReference' => $order['codigo'],
            'split'             => [[
                'walletId'   => $clinic['asaas_wallet_id'],
                'fixedValue' => (float)$order['clinic_value'],
            ]],
        ]);
        $pix = [];
        try {
            $q = $this->call('GET', '/payments/' . $p['id'] . '/pixQrCode');
            $pix = ['pix_qrcode' => $q['encodedImage'] ?? null, 'pix_copia_cola' => $q['payload'] ?? null];
        } catch (Throwable) {}
        return array_merge([
            'payment_id' => $p['id'], 'status' => 'pending', 'redirect' => $p['invoiceUrl'] ?? null,
        ], $pix);
    }

    public function refund(array $order, array $clinic): bool
    {
        if (empty($order['gateway_payment_id'])) return false;
        $path = '/payments/' . $order['gateway_payment_id'];
        try {
            $p = $this->call('POST', $path . '/refund', new stdClass());
        } catch (RuntimeException $e) {
            // Oscilação do Asaas: confere se o estorno entrou antes de pedir de novo
            $p = $this->call('GET', $path);
            if (empty($p['refunds']) && ($p['status'] ?? '') !== 'REFUNDED') $p = $this->call('POST', $path . '/refund', new stdClass());
        }
        // Pela documentação, só está devolvido quando o estorno fica DONE. No Pix, o Asaas pode esperar o dono da
        // conta autorizar por SMS ou Token App. Nesses casos o webhook PAYMENT_REFUNDED fecha o pedido depois.
        $r = $p['refunds'] ?? [];
        $st = $r ? (string)(end($r)['status'] ?? '') : (($p['status'] ?? '') === 'REFUNDED' ? 'DONE' : '');
        if ($st === 'DONE') return true;
        DB::update('orders', ['gateway_status' => str_starts_with($st, 'AWAITING') ? 'estorno_autorizar' : 'estorno_andamento'], 'id = :id', ['id' => $order['id']]);
        return false;
    }

    /** Consulta com uma nova tentativa quando o Asaas oscila. */
    private function get(string $path): array
    {
        try {
            return $this->call('GET', $path);
        } catch (RuntimeException $e) {
            if (preg_match('/HTTP 40[134]/', $e->getMessage())) throw $e;
            usleep(700000);
            return $this->call('GET', $path);
        }
    }

    /** Uma cobrança, ou null se ela não existe. */
    public function payment(string $id): ?array
    {
        try {
            return $this->get('/payments/' . rawurlencode($id));
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), 'HTTP 404')) return null;
            throw $e;
        }
    }

    /** Todas as cobranças de um pedido (uma nova tentativa pode ter criado outra). */
    public function paymentsOf(string $codigo): array
    {
        return $this->get('/payments?' . http_build_query(['externalReference' => $codigo, 'limit' => 20]))['data'] ?? [];
    }

    /** Cobranças criadas no período. @return array{0:array,1:bool} lista e se ela está completa */
    public function listPayments(string $de, string $ate): array
    {
        $path = fn(int $off) => '/payments?' . http_build_query(['limit' => 100, 'offset' => $off, 'dateCreated[ge]' => $de, 'dateCreated[le]' => $ate]);
        $r = $this->get($path(0));
        $l = $r['data'] ?? [];
        $total = (int)($r['totalCount'] ?? count($l));
        $resto = $total > 100 ? range(100, min($total, 10000) - 1, 100) : [];
        // O Asaas demora alguns segundos por página: busca de 5 em 5
        foreach (array_chunk($resto, 5) as $lote) {
            $urls = [];
            foreach ($lote as $off) $urls[$off] = $this->base() . $path($off);
            foreach (Http::getMany($urls, ['access_token' => (string)decrypt_secret(setting('asaas_api_key'))]) as $off => $d) {
                $d ??= $this->get($path($off)); // falhou: repete sozinha, e o erro aparece se continuar
                array_push($l, ...($d['data'] ?? []));
            }
        }
        return [$l, $total <= 10000];
    }

    /** Carteiras da própria plataforma: o Asaas não aceita split para elas. */
    public function ownWallets(): array
    {
        return array_column($this->call('GET', '/wallets')['data'] ?? [], 'id');
    }


    public function void(array $order): void
    {
        if (!empty($order['gateway_payment_id'])) $this->call('DELETE', '/payments/' . $order['gateway_payment_id']);
    }

    /** Cria uma subconta Asaas para a clínica e devolve [walletId, accountId]. */
    public function createSubaccount(array $clinic, array $owner, float $faturamento): array
    {
        $a = $this->call('POST', '/accounts', [
            'name' => $clinic['razao_social'] ?: $clinic['nome'], 'email' => $clinic['email'] ?: $owner['email'],
            'cpfCnpj' => only_digits($clinic['cnpj']), 'companyType' => 'LIMITED',
            'mobilePhone' => only_digits($clinic['whatsapp'] ?: $clinic['telefone']), 'incomeValue' => $faturamento,
            'address' => $clinic['endereco'], 'addressNumber' => $clinic['numero'] ?: 'S/N',
            'province' => $clinic['bairro'], 'postalCode' => only_digits($clinic['cep']),
        ]);
        return [$a['walletId'] ?? null, $a['id'] ?? null];
    }

    /** Webhook: https://SEU-SITE/webhook/asaas  (configure o token em Admin → Pagamentos) */
    public static function handleWebhook(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $token = $_SERVER['HTTP_ASAAS_ACCESS_TOKEN'] ?? '';
        $expected = (string)setting('asaas_webhook_token', '');
        if ($expected === '' || !hash_equals($expected, $token)) {
            self::logEvent('asaas', 'token_invalido', null, null, $raw, 'Token do webhook inválido');
            json_out(['ok' => false], 401);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) { self::logEvent('asaas', 'invalido', null, null, '', 'Conteúdo inválido'); json_out(['ok' => false], 400); }
        $eid = is_string($data['id'] ?? null) && $data['id'] !== '' ? mb_substr($data['id'], 0, 80) : null;
        $ev = null;
        if ($eid) {
            // Cada aviso do Asaas tem um número. O mesmo número só é tratado uma vez, mesmo que chegue repetido ao mesmo tempo
            $ev = DB::one("SELECT * FROM payment_events WHERE gateway = 'asaas' AND evento_id = ?", [$eid]);
            if ($ev && (int)$ev['processado']) json_out(['ok' => true, 'repetido' => true]);
            if (!$ev) {
                try {
                    $ev = ['id' => self::logEvent('asaas', (string)($data['event'] ?? ''), $data['payment']['id'] ?? null, null, $raw, 'Recebido', $eid, 0)];
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') json_out(['ok' => true, 'repetido' => true]);
                    throw $e;
                }
            }
        }
        [$res, $orderId] = self::processar($data);
        if ($ev) DB::update('payment_events', ['resultado' => mb_substr($res, 0, 255), 'order_id' => $orderId, 'processado' => 1], 'id = :id', ['id' => $ev['id']]);
        else self::logEvent('asaas', (string)($data['event'] ?? ''), $data['payment']['id'] ?? null, $orderId, $raw, $res);
        json_out(['ok' => true]);
    }

    /**
     * Aplica um aviso. Pode rodar de novo sem efeito dobrado: cada mudança do pedido confere a situação atual,
     * então avisos repetidos, atrasados ou fora de ordem não desfazem o que já aconteceu.
     * @return array{0:string,1:?int}
     */
    public static function processar(array $data): array
    {
        $event = (string)($data['event'] ?? '');
        $pay = is_array($data['payment'] ?? null) ? $data['payment'] : [];
        $id = (string)($pay['id'] ?? ''); $ref = (string)($pay['externalReference'] ?? '');
        $o = $id !== '' ? DB::one("SELECT * FROM orders WHERE gateway = 'asaas' AND gateway_payment_id = ?", [$id]) : null;
        $o ??= $ref !== '' ? DB::one("SELECT * FROM orders WHERE gateway = 'asaas' AND codigo = ?", [$ref]) : null;
        if (!$o) return ['Pedido não encontrado', null];
        $oid = (int)$o['id'];
        $outra = $o['gateway_payment_id'] && $id !== '' && $o['gateway_payment_id'] !== $id;
        if (in_array($event, ['PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED'], true)) {
            if (isset($pay['value']) && abs((float)$pay['value'] - (float)$o['total']) >= 0.005) return ['Valor diferente do pedido (' . money($pay['value']) . '): confira na conciliação', $oid];
            if ($outra && $o['paid_at']) {
                Auth::avisarAdmins('Pagamento em dobro no pedido ' . $o['codigo'] . '. Confira na conciliação e devolva o repetido.', 'admin/conciliacao', 'pagamento');
                return ['Pagamento repetido em outra cobrança: devolver', $oid];
            }
            $r = Orders::markPaid($oid, $pay['billingType'] ?? null, $event);
            if ($outra && $r === 'Pago') DB::update('orders', ['gateway_payment_id' => $id], 'id = :id', ['id' => $oid]);
            return [$r, $oid];
        }
        // Estorno, vencimento ou exclusão de outra cobrança do mesmo pedido não mexem na que está valendo
        if ($outra && in_array($event, ['PAYMENT_REFUNDED', 'PAYMENT_OVERDUE', 'PAYMENT_DELETED', 'PAYMENT_CHARGEBACK_REQUESTED'], true)) return ['Aviso de outra cobrança deste pedido: ignorado', $oid];
        return [match ($event) {
            'PAYMENT_REFUNDED', 'PAYMENT_CHARGEBACK_REQUESTED' => Orders::markRefunded($oid, $event),
            'PAYMENT_OVERDUE', 'PAYMENT_DELETED' => Orders::expire($oid, $event),
            default => 'Evento ignorado',
        }, $oid];
    }
}
