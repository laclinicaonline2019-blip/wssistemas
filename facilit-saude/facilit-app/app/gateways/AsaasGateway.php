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
            'billingType'       => 'UNDEFINED', // paciente escolhe Pix, cartão ou boleto na fatura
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
        $data = json_decode($raw, true) ?: [];
        $event = $data['event'] ?? '';
        $pay = $data['payment'] ?? [];
        $order = $pay ? DB::one('SELECT * FROM orders WHERE gateway = ? AND (gateway_payment_id = ? OR codigo = ?)',
            ['asaas', $pay['id'] ?? '', $pay['externalReference'] ?? '']) : null;
        if (!$order) {
            self::logEvent('asaas', $event, $pay['id'] ?? null, null, $raw, 'Pedido não encontrado');
            json_out(['ok' => true]);
        }
        $res = match ($event) {
            'PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED' => Orders::markPaid((int)$order['id'], $pay['billingType'] ?? null, $event),
            'PAYMENT_REFUNDED', 'PAYMENT_CHARGEBACK_REQUESTED' => Orders::markRefunded((int)$order['id'], $event),
            'PAYMENT_OVERDUE', 'PAYMENT_DELETED' => Orders::expire((int)$order['id'], $event),
            default => 'Evento ignorado',
        };
        self::logEvent('asaas', $event, $pay['id'] ?? null, (int)$order['id'], $raw, $res);
        json_out(['ok' => true]);
    }
}
