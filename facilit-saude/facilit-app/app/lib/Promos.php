<?php
declare(strict_types=1);

/**
 * Promoção simples de uma oferta: preço menor, com início e fim de verdade. Não usa o limite diário de campanhas.
 * Enquanto está no ar, "preco" guarda o valor promocional e "preco_normal", o de sempre. Terminou o prazo, o preço normal volta sozinho.
 */
final class Promos
{
    public static function aplicar(): void
    {
        $a = now();
        foreach (DB::all('SELECT id FROM offers WHERE promo_fim IS NOT NULL AND (promo_fim < ? OR (promo_inicio <= ? AND preco_normal IS NULL)) LIMIT 200', [$a, $a]) as $r) {
            DB::tx(function () use ($r, $a) {
                $o = DB::one('SELECT * FROM offers WHERE id = ?' . (DB::driver() === 'sqlite' ? '' : ' FOR UPDATE'), [$r['id']]);
                if ($o['promo_fim'] === null) return;
                if ($o['promo_fim'] < $a) DB::update('offers', ['preco' => $o['preco_normal'] ?? $o['preco'], 'preco_normal' => null, 'promo_preco' => null, 'promo_inicio' => null, 'promo_fim' => null], 'id = :id', ['id' => $o['id']]);
                elseif ($o['preco_normal'] === null) DB::update('offers', ['preco_normal' => $o['preco'], 'preco' => $o['promo_preco']], 'id = :id', ['id' => $o['id']]);
            });
        }
    }

    /** Menor preço normal praticado nos últimos 30 dias: subir o preço para depois "dar desconto" não funciona. */
    public static function referencia(int $offerId, float $atual): float
    {
        $desde = date('Y-m-d H:i:s', strtotime('-30 days'));
        $antes = DB::value('SELECT preco FROM price_history WHERE offer_id = ? AND created_at <= ? ORDER BY id DESC LIMIT 1', [$offerId, $desde]);
        $min = DB::value('SELECT MIN(preco) FROM price_history WHERE offer_id = ? AND created_at > ?', [$offerId, $desde]);
        return min(array_map('floatval', array_filter([$atual, $antes, $min], fn($x) => $x !== null)));
    }

    /** @return array campos da promoção prontos para gravar (vazios = sem promoção) */
    public static function ler(?int $offerId, float $normal, $preco, $inicio, $fim): array
    {
        $nada = ['promo_preco' => null, 'promo_inicio' => null, 'promo_fim' => null];
        $p = parse_money($preco);
        if ($p <= 0) return $nada;
        $i = strtotime((string)$inicio ?: 'today'); $f = strtotime(trim((string)$fim) === '' ? 'x' : substr((string)$fim, 0, 10) . ' 23:59:59');
        if (!$i || !$f) throw new RuntimeException('Promoção: informe até que dia ela vale.');
        if ($f < time() || $f < $i) throw new RuntimeException('Promoção: o fim precisa ser de hoje em diante e depois do início.');
        if ($f - $i > 92 * 86400) throw new RuntimeException('Promoção: o prazo máximo é de 3 meses.');
        $ref = $offerId ? self::referencia($offerId, $normal) : $normal;
        if ($p < 1 || $p >= $ref) throw new RuntimeException('Promoção: o preço promocional precisa ser menor que ' . money($ref) . ($ref < $normal ? ', o menor preço dos últimos 30 dias.' : ', o preço normal.'));
        return ['promo_preco' => $p, 'promo_inicio' => date('Y-m-d H:i:s', $i), 'promo_fim' => date('Y-m-d H:i:s', $f)];
    }

    public static function registrar(int $offerId, float $preco, float $cheio, ?float $promo): void
    {
        $u = DB::one('SELECT * FROM price_history WHERE offer_id = ? ORDER BY id DESC LIMIT 1', [$offerId]);
        if ($u && (float)$u['preco'] === $preco && (float)$u['preco_cheio'] === $cheio && (float)$u['promo_preco'] === (float)$promo) return;
        DB::insert('price_history', ['offer_id' => $offerId, 'preco' => $preco, 'preco_cheio' => $cheio, 'promo_preco' => $promo, 'user_id' => Auth::id(), 'created_at' => now()]);
    }
}
