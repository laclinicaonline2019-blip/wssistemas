<?php
declare(strict_types=1);

/**
 * Mercado Pago — modelo Marketplace.
 * A clínica conecta a própria conta Mercado Pago por OAuth. A cobrança é criada com o
 * access_token da clínica e o campo marketplace_fee: o dinheiro cai direto na conta da
 * clínica e a comissão é transferida para a conta da plataforma no mesmo pagamento.
 * Docs: https://www.mercadopago.com.br/developers/pt/docs/split-payments/split-1-1/integration-configuration/integrate-marketplace
 */
final class MercadoPagoGateway extends PaymentGateway
{
    private const API = 'https://api.mercadopago.com';

    public function code(): string { return 'mercadopago'; }

    public function clinicReady(array $clinic): bool
    {
        return !empty($clinic['mp_access_token']);
    }

    public static function redirectUri(): string
    {
        return url('painel/recebimento/mercadopago/retorno');
    }

    public static function authorizeUrl(string $state): string
    {
        return 'https://auth.mercadopago.com.br/authorization?' . http_build_query([
            'client_id' => setting('mp_client_id'), 'response_type' => 'code', 'platform_id' => 'mp',
            'state' => $state, 'redirect_uri' => self::redirectUri(),
        ]);
    }

    /** Troca o code do OAuth pelos tokens da clínica. */
    public static function exchangeCode(string $code): array
    {
        $r = Http::request('POST', self::API . '/oauth/token', [], [
            'client_id' => setting('mp_client_id'), 'client_secret' => decrypt_secret(setting('mp_client_secret')),
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri(),
        ]);
        if ($r['status'] >= 400 || empty($r['body']['access_token'])) {
            throw new RuntimeException('Mercado Pago recusou a conexão: ' . ($r['body']['message'] ?? 'erro ' . $r['status']));
        }
        return $r['body'];
    }

    /** Access token da clínica, renovando com refresh_token quando estiver perto de expirar. */
    private function token(array $clinic): string
    {
        $tok = decrypt_secret($clinic['mp_access_token']);
        $exp = $clinic['mp_token_expires'] ? strtotime($clinic['mp_token_expires']) : PHP_INT_MAX;
        if ($exp - time() < 7 * 86400 && $clinic['mp_refresh_token']) {
            $r = Http::request('POST', self::API . '/oauth/token', [], [
                'client_id' => setting('mp_client_id'), 'client_secret' => decrypt_secret(setting('mp_client_secret')),
                'grant_type' => 'refresh_token', 'refresh_token' => decrypt_secret($clinic['mp_refresh_token']),
            ]);
            if ($r['status'] < 400 && !empty($r['body']['access_token'])) {
                $b = $r['body'];
                DB::update('clinics', [
                    'mp_access_token' => encrypt_secret($b['access_token']),
                    'mp_refresh_token' => encrypt_secret($b['refresh_token'] ?? decrypt_secret($clinic['mp_refresh_token'])),
                    'mp_token_expires' => date('Y-m-d H:i:s', time() + (int)($b['expires_in'] ?? 15552000)),
                ], 'id = :id', ['id' => $clinic['id']]);
                $tok = $b['access_token'];
            }
        }
        if (!$tok) throw new RuntimeException('A clínica não está conectada ao Mercado Pago.');
        return $tok;
    }

    public function createCharge(array $order, array $clinic, array $customer, array $items, array $extra = []): array
    {
        $titulo = 'Facilit Saúde ' . $order['codigo'];
        $body = [
            'items' => [[
                'id' => $order['codigo'], 'title' => $titulo,
                'description' => mb_substr(implode(', ', array_column($items, 'titulo')), 0, 250),
                'category_id' => 'services', 'quantity' => 1, 'currency_id' => 'BRL',
                'unit_price' => (float)$order['total'],
            ]],
            'payer' => ['name' => $customer['nome'], 'email' => $customer['email'],
                'identification' => ['type' => 'CPF', 'number' => only_digits($customer['cpf'] ?? '')]],
            'external_reference' => $order['codigo'],
            'marketplace_fee' => (float)$order['commission_value'],
            'notification_url' => url('webhook/mercadopago', ['clinic' => $clinic['id']]),
            'back_urls' => [
                'success' => url('pedido/' . $order['codigo']),
                'pending' => url('pedido/' . $order['codigo']),
                'failure' => url('pagamento/' . $order['codigo']),
            ],
            'auto_return' => 'approved',
            'statement_descriptor' => 'FACILITSAUDE',
            'expires' => true,
            'expiration_date_to' => date('c', strtotime('+' . (int)setting('pedido_expira_horas', 48) . ' hours')),
        ];
        $r = Http::request('POST', self::API . '/checkout/preferences', ['Authorization' => 'Bearer ' . $this->token($clinic)], $body);
        if ($r['status'] >= 400) throw new RuntimeException('Mercado Pago: ' . ($r['body']['message'] ?? 'erro ' . $r['status']));
        $p = $r['body'];
        return [
            'payment_id' => null, // o id do pagamento chega pelo webhook; guardamos a preferência abaixo
            'preference_id' => $p['id'] ?? null,
            'status' => 'pending',
            'redirect' => self::sandbox() ? ($p['sandbox_init_point'] ?? $p['init_point']) : $p['init_point'],
        ];
    }

    public function refund(array $order, array $clinic): bool
    {
        if (empty($order['gateway_payment_id']) || !ctype_digit((string)$order['gateway_payment_id'])) return false;
        $r = Http::request('POST', self::API . '/v1/payments/' . $order['gateway_payment_id'] . '/refunds',
            ['Authorization' => 'Bearer ' . $this->token($clinic), 'X-Idempotency-Key' => 'refund-' . $order['codigo']], new stdClass());
        return $r['status'] < 400;
    }

    /** Webhook: https://SEU-SITE/webhook/mercadopago?clinic=ID (enviado automaticamente na preferência) */
    public static function handleWebhook(): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true) ?: [];
        $type = $data['type'] ?? $_GET['type'] ?? $_GET['topic'] ?? '';
        $payId = (string)($data['data']['id'] ?? $_GET['data_id'] ?? $_GET['id'] ?? '');
        $clinic = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)($_GET['clinic'] ?? 0)]);

        // Validação opcional da assinatura (x-signature) quando o segredo estiver configurado
        $secret = decrypt_secret(setting('mp_webhook_secret'));
        if ($secret && !empty($_SERVER['HTTP_X_SIGNATURE'])) {
            parse_str(str_replace(',', '&', $_SERVER['HTTP_X_SIGNATURE']), $sig);
            $manifest = 'id:' . strtolower($payId) . ';request-id:' . ($_SERVER['HTTP_X_REQUEST_ID'] ?? '') . ';ts:' . ($sig['ts'] ?? '') . ';';
            if (!hash_equals(hash_hmac('sha256', $manifest, $secret), (string)($sig['v1'] ?? ''))) {
                self::logEvent('mercadopago', 'assinatura_invalida', $payId, null, $raw, 'Assinatura inválida');
                json_out(['ok' => false], 401);
            }
        }

        if ($type !== 'payment' || $payId === '' || !$clinic || empty($clinic['mp_access_token']) || !ctype_digit($payId)) {
            self::logEvent('mercadopago', $type ?: 'desconhecido', $payId, null, $raw ?: $_GET, 'Ignorado');
            json_out(['ok' => true]);
        }

        // Nunca confiamos no corpo do aviso: consultamos o pagamento na API com o token da clínica
        $gw = new self();
        $r = Http::request('GET', self::API . '/v1/payments/' . rawurlencode($payId), ['Authorization' => 'Bearer ' . $gw->token($clinic)]);
        $p = is_array($r['body']) ? $r['body'] : [];
        $order = DB::one('SELECT * FROM orders WHERE codigo = ? AND clinic_id = ?', [$p['external_reference'] ?? '', $clinic['id']]);
        if (!$order) {
            self::logEvent('mercadopago', 'payment', $payId, null, $p ?: $raw, 'Pedido não encontrado');
            json_out(['ok' => true]);
        }
        DB::update('orders', ['gateway_payment_id' => $payId, 'gateway_status' => $p['status'] ?? null, 'updated_at' => now()],
            'id = :id', ['id' => $order['id']]);
        $metodo = ($p['payment_type_id'] ?? '') === 'bank_transfer' ? 'pix' : ($p['payment_type_id'] ?? null);
        $res = match ($p['status'] ?? '') {
            'approved' => Orders::markPaid((int)$order['id'], $metodo, 'approved'),
            'refunded', 'charged_back' => Orders::markRefunded((int)$order['id'], $p['status']),
            'cancelled', 'rejected' => 'Pagamento ' . $p['status'],
            default => 'Status ' . ($p['status'] ?? '?'),
        };
        self::logEvent('mercadopago', 'payment.' . ($p['status'] ?? '?'), $payId, (int)$order['id'], $raw, $res);
        json_out(['ok' => true]);
    }
}
