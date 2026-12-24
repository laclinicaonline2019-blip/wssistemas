<?php
declare(strict_types=1);

/** Banners rotativos e a chamada de orçamento pelo WhatsApp. Tudo editável em Administração → Página inicial. */
final class Banners
{
    /** Banners ligados, dentro do período e, quando têm região, só para quem está nela. */
    public static function noAr(array $local): array
    {
        $r = DB::all("SELECT * FROM banners WHERE tipo = 'banner' AND ativo = 1 AND (inicio IS NULL OR inicio <= ?) AND (fim IS NULL OR fim >= ?) ORDER BY ordem, id LIMIT 20", [now(), now()]);
        $ig = fn($a, $b) => $a === null || $a === '' || slugify((string)$a) === slugify((string)$b);
        return array_values(array_filter($r, fn($b) => $ig($b['cidade'], $local['cidade'] ?? '') && $ig($b['bairro'], $local['bairro'] ?? '')));
    }

    /** Sem número cadastrado a chamada não aparece. */
    public static function whatsapp(): ?array
    {
        static $b = false;
        if ($b !== false) return $b;
        $b = DB::one("SELECT * FROM banners WHERE tipo = 'whatsapp' AND ativo = 1 AND (inicio IS NULL OR inicio <= ?) AND (fim IS NULL OR fim >= ?) ORDER BY ordem, id LIMIT 1", [now(), now()]);
        return $b = $b && strlen(only_digits((string)($b['telefone'] ?: setting('contato_whatsapp')))) >= 10 ? $b : null;
    }
}
