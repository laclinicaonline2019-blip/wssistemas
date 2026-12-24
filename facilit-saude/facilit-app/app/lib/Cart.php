<?php
declare(strict_types=1);

/** Sacola na sessão — uma clínica por vez, como no iFood. */
final class Cart
{
    public static function get(): array
    {
        return $_SESSION['cart'] ?? ['clinic_id' => null, 'items' => [], 'cupom' => null];
    }

    public static function count(): int
    {
        return array_sum(self::get()['items']);
    }

    public static function clinicId(): ?int
    {
        return self::get()['clinic_id'];
    }

    /** @return bool false se o item é de outra clínica e $replace não foi pedido */
    public static function add(array $offer, int $qty = 1, bool $replace = false, ?int $campaignId = null): bool
    {
        $c = self::get();
        if ($c['clinic_id'] && (int)$c['clinic_id'] !== (int)$offer['clinic_id'] && $c['items']) {
            if (!$replace) return false;
            $c = ['clinic_id' => null, 'items' => [], 'cupom' => null];
        }
        $c['clinic_id'] = (int)$offer['clinic_id'];
        $atual = $c['items'][$offer['id']] ?? 0;
        $novo = min(10, $atual + max(1, $qty));
        if ($offer['estoque'] !== null) $novo = min($novo, max(0, (int)$offer['estoque']));
        if ($novo > 0) $c['items'][$offer['id']] = $novo;
        if ($novo > 0 && $campaignId) $c['camp'][$offer['id']] = $campaignId;
        $_SESSION['cart'] = $c;
        return true;
    }

    public static function setQty(int $offerId, int $qty): void
    {
        $c = self::get();
        if ($qty <= 0) unset($c['items'][$offerId], $c['camp'][$offerId]);
        else $c['items'][$offerId] = min(10, $qty);
        if (!$c['items']) $c = ['clinic_id' => null, 'items' => [], 'cupom' => null];
        $_SESSION['cart'] = $c;
    }

    /** Linhas da sacola com o preço que vale agora (da campanha, se ela ainda estiver no ar). */
    public static function lines(): array
    {
        $c = self::get();
        return Orders::loadLines($c['items'], $c['camp'] ?? []);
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
