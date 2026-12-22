<?php
declare(strict_types=1);

/** Gateway de demonstração: simula o pagamento e o split sem dinheiro real. */
final class DemoGateway extends PaymentGateway
{
    public function code(): string { return 'demo'; }

    public function clinicReady(array $clinic): bool
    {
        return setting('modo_demo', '0') === '1';
    }

    public function createCharge(array $order, array $clinic, array $customer, array $items, array $extra = []): array
    {
        return [
            'payment_id' => 'demo_' . $order['codigo'],
            'status'     => 'pending',
            'redirect'   => null,
            'pix_copia_cola' => '00020126580014BR.GOV.BCB.PIX0136DEMONSTRACAO-FACILIT-SAUDE5204000053039865406'
                . number_format((float)$order['total'], 2, '.', '') . '5802BR5913FACILIT SAUDE6009FORTALEZA62070503***6304DEMO',
            'message'    => 'Ambiente de demonstração: nenhum valor real será cobrado.',
        ];
    }

    public function refund(array $order, array $clinic): bool
    {
        return true;
    }
}
