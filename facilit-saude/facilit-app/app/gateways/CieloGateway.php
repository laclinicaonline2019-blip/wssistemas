<?php
declare(strict_types=1);

/**
 * Cielo — Split de Pagamentos (Braspag).
 * A plataforma é o "Master" e cada clínica é uma "Subordinada" (SubordinateMerchantId),
 * cadastrada no onboarding de sellers da Cielo. Na venda informamos a parte da clínica e a
 * taxa (Fares.Mdr) que fica com a plataforma. A Cielo liquida cada parte na conta de cada um.
 * Requer contrato de Split com a Cielo. Docs: https://docs.cielo.com.br/split
 *
 * Atenção: aqui o cartão é digitado no site da Facilit Saúde e enviado direto à Cielo
 * (nunca é gravado). Use HTTPS obrigatoriamente.
 */
final class CieloGateway extends PaymentGateway
{
    public function code(): string { return 'cielo'; }

    private function authUrl(): string
    {
        return self::sandbox() ? 'https://authsandbox.braspag.com.br/oauth2/token' : 'https://auth.braspag.com.br/oauth2/token';
    }

    private function apiUrl(): string
    {
        return self::sandbox() ? 'https://apisandbox.cieloecommerce.cielo.com.br' : 'https://api.cieloecommerce.cielo.com.br';
    }

    private function queryUrl(): string
    {
        return self::sandbox() ? 'https://apiquerysandbox.cieloecommerce.cielo.com.br' : 'https://apiquery.cieloecommerce.cielo.com.br';
    }

    public function clinicReady(array $clinic): bool
    {
        return !empty($clinic['cielo_subordinate_id']) && setting('cielo_merchant_id') && setting('cielo_client_secret');
    }

    private function token(): string
    {
        $cacheKey = 'cielo_token_cache';
        $cached = json_decode((string)setting($cacheKey, ''), true);
        if ($cached && ($cached['exp'] ?? 0) > time() + 60) return decrypt_secret($cached['t']);
        $basic = base64_encode(setting('cielo_merchant_id') . ':' . decrypt_secret(setting('cielo_client_secret')));
        $r = Http::request('POST', $this->authUrl(), ['Authorization' => 'Basic ' . $basic], ['grant_type' => 'client_credentials'], true);
        if ($r['status'] >= 400 || empty($r['body']['access_token'])) throw new RuntimeException('Cielo: falha na autenticação.');
        set_setting($cacheKey, json_encode(['t' => encrypt_secret($r['body']['access_token']), 'exp' => time() + (int)($r['body']['expires_in'] ?? 1200)]));
        return $r['body']['access_token'];
    }

    private static function brand(string $num): string
    {
        return match (true) {
            (bool)preg_match('/^4/', $num) => 'Visa',
            (bool)preg_match('/^(5[1-5]|2[2-7])/', $num) => 'Master',
            (bool)preg_match('/^3[47]/', $num) => 'Amex',
            (bool)preg_match('/^(4011|4312|4389|4514|4576|5041|5066|5067|509|6277|6362|6363|650|6516|6550)/', $num) => 'Elo',
            (bool)preg_match('/^(606282|3841)/', $num) => 'Hipercard',
            default => 'Visa',
        };
    }

    /** $extra precisa conter: card_number, card_holder, card_exp (MM/AAAA), card_cvv, installments */
    public function createCharge(array $order, array $clinic, array $customer, array $items, array $extra = []): array
    {
        $num = only_digits($extra['card_number'] ?? '');
        if (strlen($num) < 13) return ['payment_id' => null, 'status' => 'failed', 'redirect' => null, 'message' => 'Número do cartão inválido.'];
        $total = (int)round((float)$order['total'] * 100);
        $mdr = $order['total'] > 0 ? round((float)$order['commission_value'] / (float)$order['total'] * 100, 2) : 0;

        $body = [
            'MerchantOrderId' => preg_replace('/[^A-Za-z0-9]/', '', $order['codigo']),
            'Customer' => ['Name' => $customer['nome'], 'Identity' => only_digits($customer['cpf'] ?? ''), 'IdentityType' => 'CPF', 'Email' => $customer['email']],
            'Payment' => [
                'Type' => 'SplittedCreditCard',
                'Amount' => $total,
                'Installments' => max(1, min(12, (int)($extra['installments'] ?? 1))),
                'Capture' => true,
                'SoftDescriptor' => 'FACILITSAUDE',
                'CreditCard' => [
                    'CardNumber' => $num,
                    'Holder' => mb_substr(trim((string)($extra['card_holder'] ?? '')), 0, 25),
                    'ExpirationDate' => (string)($extra['card_exp'] ?? ''),
                    'SecurityCode' => only_digits($extra['card_cvv'] ?? ''),
                    'Brand' => self::brand($num),
                ],
                'SplitPayments' => [[
                    'SubordinateMerchantId' => $clinic['cielo_subordinate_id'],
                    'Amount' => $total,
                    'Fares' => ['Mdr' => $mdr, 'Fee' => 0],
                ]],
            ],
        ];
        $r = Http::request('POST', $this->apiUrl() . '/1/sales/', ['Authorization' => 'Bearer ' . $this->token(), 'RequestId' => $order['codigo']], $body);
        $p = $r['body']['Payment'] ?? null;
        if ($r['status'] >= 400 || !$p) {
            $msg = $r['body'][0]['Message'] ?? 'Não foi possível processar o cartão.';
            return ['payment_id' => null, 'status' => 'failed', 'redirect' => null, 'message' => 'Cielo: ' . $msg];
        }
        $status = (int)($p['Status'] ?? 0); // 2 = PaymentConfirmed
        return [
            'payment_id' => $p['PaymentId'] ?? null,
            'status' => $status === 2 ? 'paid' : ($status === 3 || $status === 13 ? 'failed' : 'pending'),
            'redirect' => null,
            'message' => $status === 2 ? 'Pagamento aprovado.' : ('Cartão não aprovado: ' . ($p['ReturnMessage'] ?? 'tente outro cartão.')),
        ];
    }

    public function refund(array $order, array $clinic): bool
    {
        if (empty($order['gateway_payment_id'])) return false;
        $cents = (int)round((float)$order['total'] * 100);
        $r = Http::request('PUT', $this->apiUrl() . '/1/sales/' . $order['gateway_payment_id'] . '/void?amount=' . $cents,
            ['Authorization' => 'Bearer ' . $this->token()], new stdClass());
        return $r['status'] < 400;
    }

    /** Post de notificação: https://SEU-SITE/webhook/cielo */
    public static function handleWebhook(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true) ?: $_POST;
        $pid = (string)($data['PaymentId'] ?? '');
        $order = $pid ? DB::one('SELECT * FROM orders WHERE gateway = ? AND gateway_payment_id = ?', ['cielo', $pid]) : null;
        if (!$order) {
            self::logEvent('cielo', 'notificacao', $pid, null, $raw, 'Pedido não encontrado');
            json_out(['ok' => true]);
        }
        $gw = new self();
        $r = Http::request('GET', $gw->queryUrl() . '/1/sales/' . rawurlencode($pid), ['Authorization' => 'Bearer ' . $gw->token()]);
        $st = (int)($r['body']['Payment']['Status'] ?? 0);
        $res = match ($st) {
            2 => Orders::markPaid((int)$order['id'], 'cartao', 'PaymentConfirmed'),
            10, 11 => Orders::markRefunded((int)$order['id'], 'Voided/Refunded'),
            default => 'Status ' . $st,
        };
        self::logEvent('cielo', 'ChangeType ' . ($data['ChangeType'] ?? '?'), $pid, (int)$order['id'], $raw, $res);
        json_out(['ok' => true]);
    }
}
