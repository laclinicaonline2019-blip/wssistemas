<?php
declare(strict_types=1);

/** Sacola na sessão. Pode juntar clínicas diferentes: ao finalizar, cada clínica vira um pedido com cobrança, comissão e repasse próprios. */
final class Cart
{
    public static function get(): array
    {
        return $_SESSION['cart'] ?? ['items' => [], 'cupom' => null];
    }

    public static function count(): int
    {
        return array_sum(self::get()['items']);
    }

    public static function add(array $offer, int $qty = 1, ?int $campaignId = null): void
    {
        $c = self::get();
        $novo = min(10, ($c['items'][$offer['id']] ?? 0) + max(1, $qty));
        if ($offer['estoque'] !== null) $novo = min($novo, max(0, (int)$offer['estoque']));
        if ($novo > 0 && (isset($c['items'][$offer['id']]) || count($c['items']) < 20)) $c['items'][$offer['id']] = $novo;
        if ($novo > 0 && $campaignId) $c['camp'][$offer['id']] = $campaignId;
        unset($c['clinic_id']);
        $_SESSION['cart'] = $c;
    }

    public static function setQty(int $offerId, int $qty): void
    {
        $c = self::get();
        if ($qty <= 0) unset($c['items'][$offerId], $c['camp'][$offerId]);
        else $c['items'][$offerId] = min(10, $qty);
        if (!$c['items']) $c = ['items' => [], 'cupom' => null];
        $_SESSION['cart'] = $c;
    }

    /** Linhas da sacola com o preço que vale agora (da campanha, se ela ainda estiver no ar). */
    public static function lines(): array
    {
        $c = self::get();
        return Orders::loadLines($c['items'], $c['camp'] ?? []);
    }

    /** Um grupo por clínica, com o meio de cobrança e os valores. O cupom vale em um grupo só: o primeiro em que ele é aceito. */
    public static function grupos(int $userId): array
    {
        $g = [];
        foreach (self::lines() as $l) $g[(int)$l['clinic_id']][] = $l;
        $cupom = self::get()['cupom'] ?? null;
        $erro = null;
        foreach ($g as $cid => $lines) {
            $clinic = DB::one('SELECT * FROM clinics WHERE id = ?', [$cid]);
            $q = Orders::quote($clinic, $lines, $cupom, $userId);
            if ($q['coupon']) { $cupom = null; $erro = null; $usou = true; } elseif ($cupom) $erro = $q['coupon_error'];
            $g[$cid] = ['clinic' => $clinic, 'lines' => $lines, 'q' => $q, 'gateway' => $clinic['status'] === 'ativa' ? PaymentGateway::resolveForClinic($clinic) : null];
        }
        return ['grupos' => $g, 'total' => round(array_sum(array_map(fn($x) => $x['q']['total'], $g)), 2), 'desconto' => round(array_sum(array_map(fn($x) => $x['q']['desconto'], $g)), 2),
            'subtotal' => round(array_sum(array_map(fn($x) => $x['q']['subtotal'], $g)), 2), 'erro_cupom' => empty($usou) ? $erro : null];
    }

    public static function setCoupon(?string $code): void
    {
        $c = self::get();
        $c['cupom'] = $code ? mb_strtoupper(trim($code)) : null;
        $_SESSION['cart'] = $c;
    }

    public static function clear(): void
    {
        unset($_SESSION['cart']);
    }
}
