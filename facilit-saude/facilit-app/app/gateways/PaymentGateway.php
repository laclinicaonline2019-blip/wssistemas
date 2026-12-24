<?php
declare(strict_types=1);

/**
 * Contrato comum dos gateways de split.
 *
 * createCharge() devolve um array com:
 *  - payment_id   (string|null) id da cobrança no gateway
 *  - status       (string) 'pending' | 'paid' | 'failed'
 *  - redirect     (string|null) URL de checkout hospedado (Asaas/Mercado Pago)
 *  - pix_qrcode / pix_copia_cola (opcionais)
 *  - message      (opcional) mensagem para o paciente
 */
abstract class PaymentGateway
{
    abstract public function code(): string;

    /** A clínica está pronta para receber por este gateway? */
    abstract public function clinicReady(array $clinic): bool;

    abstract public function createCharge(array $order, array $clinic, array $customer, array $items, array $extra = []): array;

    /** Tenta estornar. Retorna true se o gateway aceitou. */
    public function refund(array $order, array $clinic): bool
    {
        return false;
    }

    public static function sandbox(): bool
    {
        return setting('ambiente_pagamento', 'sandbox') !== 'producao';
    }

    public static function for(string $code): PaymentGateway
    {
        return match ($code) {
            'asaas'       => new AsaasGateway(),
            'mercadopago' => new MercadoPagoGateway(),
            'cielo'       => new CieloGateway(),
            'demo'        => new DemoGateway(),
            default       => throw new InvalidArgumentException("Gateway desconhecido: $code"),
        };
    }

    /** Gateway que será usado para cobrar pedidos de uma clínica (ou null se ela não pode vender). */
    /** Cancela no gateway a cobrança que ainda não foi paga. Quem não tem esse recurso não faz nada. */
    public function void(array $order): void
    {
    }

    public static function resolveForClinic(array $clinic): ?string
    {
        $g = $clinic['gateway'] ?? null;
        $ativos = explode(',', (string)setting('gateways_ativos', 'asaas,mercadopago,cielo'));
        if ($g && $g !== 'demo' && in_array($g, $ativos, true) && self::for($g)->clinicReady($clinic)) return $g;
        if (setting('modo_demo', '0') === '1') return 'demo';
        return null;
    }

    protected static function logEvent(string $gw, ?string $evento, ?string $ref, ?int $orderId, $payload, string $resultado, ?string $eventoId = null, int $processado = 1): int
    {
        return DB::insert('payment_events', ['evento_id' => $eventoId, 'processado' => $processado, 'ambiente' => self::sandbox() ? 'sandbox' : 'producao',
            'gateway' => $gw, 'evento' => $evento, 'referencia' => $ref, 'order_id' => $orderId,
            'payload' => is_string($payload) ? mb_substr($payload, 0, 60000) : json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resultado' => mb_substr($resultado, 0, 255), 'created_at' => now(),
        ]);
    }
}
