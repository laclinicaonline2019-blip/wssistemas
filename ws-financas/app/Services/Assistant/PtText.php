<?php

namespace App\Services\Assistant;

use Illuminate\Support\Str;

/**
 * Pré-processamento de mensagens em português (sem IA, sem custo):
 *  - valores por extenso → algarismos ("cento e vinte reais" → "120 reais"; "dois mil e quinhentos" → "2500";
 *    "vinte e cinco reais e cinquenta centavos" → "25,50 reais");
 *  - erros de digitação e abreviações comuns (pguei, gastey, resebi, hj, 120 conto, 50 pila…);
 *  - forma de pagamento (Pix, cartão de crédito/débito, dinheiro, boleto, transferência) — reconhecida e retirada da descrição.
 */
final class PtText
{
    private const UNITS = ['zero' => 0, 'um' => 1, 'uma' => 1, 'dois' => 2, 'duas' => 2, 'tres' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7, 'oito' => 8, 'nove' => 9,
        'dez' => 10, 'onze' => 11, 'doze' => 12, 'treze' => 13, 'quatorze' => 14, 'catorze' => 14, 'quinze' => 15, 'dezesseis' => 16, 'dezasseis' => 16, 'dezessete' => 17,
        'dezoito' => 18, 'dezenove' => 19, 'vinte' => 20, 'trinta' => 30, 'quarenta' => 40, 'cinquenta' => 50, 'sessenta' => 60, 'setenta' => 70, 'oitenta' => 80, 'noventa' => 90,
        'cem' => 100, 'cento' => 100, 'duzentos' => 200, 'duzentas' => 200, 'trezentos' => 300, 'trezentas' => 300, 'quatrocentos' => 400, 'quinhentos' => 500, 'seiscentos' => 600,
        'setecentos' => 700, 'oitocentos' => 800, 'novecentos' => 900];

    private const TYPOS = [
        'paguey' => 'paguei', 'pagei' => 'paguei', 'pguei' => 'paguei', 'paquei' => 'paguei', 'pagey' => 'paguei', 'pagui' => 'paguei',
        'gastey' => 'gastei', 'gatei' => 'gastei', 'gasstei' => 'gastei', 'gstei' => 'gastei', 'gatsei' => 'gastei',
        'resebi' => 'recebi', 'recibi' => 'recebi', 'recebii' => 'recebi', 'rcebi' => 'recebi', 'recei' => 'recebi',
        'comprey' => 'comprei', 'conprei' => 'comprei', 'abasteçi' => 'abasteci', 'abastesi' => 'abasteci',
        'hj' => 'hoje', 'hje' => 'hoje', 'onti' => 'ontem', 'ontei' => 'ontem', 'amanh' => 'amanhã', 'dps' => 'depois', 'qnto' => 'quanto', 'qto' => 'quanto', 'qnt' => 'quanto',
        'vc' => 'você', 'tb' => 'também', 'tbm' => 'também', 'pq' => 'porque', 'mto' => 'muito', 'q' => 'que', 'td' => 'tudo', 'cel' => 'celular',
        'sald' => 'saldo', 'desepesa' => 'despesa', 'despeza' => 'despesa', 'despesas' => 'despesas', 'conbustivel' => 'combustível', 'combustivel' => 'combustível', 'gasosa' => 'gasolina',
    ];

    public const METHODS = ['pix' => 'Pix', 'debito' => 'Cartão de débito', 'credito' => 'Cartão de crédito', 'cartao' => 'Cartão', 'dinheiro' => 'Dinheiro', 'especie' => 'Dinheiro',
        'boleto' => 'Boleto', 'transferencia' => 'Transferência', 'ted' => 'Transferência', 'doc' => 'Transferência'];

    /** @return array{text:string, words_amount:bool, method:?string} */
    public static function prepare(string $raw): array
    {
        $text = self::typos($raw);
        [$text, $method] = self::method($text);
        [$text, $words] = self::numbers($text);

        return ['text' => trim(preg_replace('/\s+/u', ' ', $text) ?? $text), 'words_amount' => $words, 'method' => $method];
    }

    public static function typos(string $s): string
    {
        $s = preg_replace_callback('/(?<![\p{L}\p{N}])([\p{L}]+)(?![\p{L}\p{N}])/u', function ($m) {
            $k = Str::lower($m[1]);

            return self::TYPOS[$k] ?? $m[1];
        }, $s) ?? $s;
        // "120 conto", "50 pila", "30 rs", "R$120" → reais
        $s = preg_replace('/(\d)\s*(?:contos?|pilas?|rs|reau|reias)\b/iu', '$1 reais', $s) ?? $s;

        return $s;
    }

    /** @return array{0:string, 1:?string} texto sem a forma de pagamento e a forma reconhecida */
    public static function method(string $s): array
    {
        $method = null;
        $re = '/\b(?:no|na|pelo|pela|via|com|em|de|por)?\s*(?:cart[aã]o\s+(?:de\s+)?(cr[eé]dito|d[eé]bito)|(cr[eé]dito|d[eé]bito)|(pix)|(dinheiro|esp[eé]cie)|(transfer[eê]ncia|ted|doc)|(cart[aã]o))\b|\b(?:no|pelo|via|com|por)\s+(boleto)\b/iu';
        $s = preg_replace_callback($re, function ($m) use (&$method) {
            $word = Str::lower(Str::ascii(collect(array_slice($m, 1))->first(fn ($v) => $v !== '' && $v !== null) ?? ''));
            $method ??= self::METHODS[$word] ?? null;

            return ' ';
        }, $s) ?? $s;

        return [$s, $method];
    }

    /**
     * Valores por extenso → algarismos. Só converte quando parece valor: seguido de reais/real/mil, ou ≥ 10 sem outro
     * número na mensagem (assim "um cliente" e "dois cafés" não viram valor).
     *
     * @return array{0:string, 1:bool}
     */
    public static function numbers(string $s): array
    {
        $word = '(?:'.implode('|', array_map(fn ($w) => self::accentRe($w), array_keys(self::UNITS))).'|mil|milh[aã]o|milh[oõ]es)';
        // "(?<!\d\s)": em "5 mil" o "mil" é do número em algarismos (lido depois pelo leitor de valores)
        $re = '/(?<![\p{L}\p{N}])(?<!\d\s)('.$word.'(?:\s+(?:e\s+)?'.$word.')*)(?![\p{L}\p{N}])(\s*(?:reais|real|de reais))?/iu';
        $hasDigits = (bool) preg_match('/\d/', $s);
        $converted = false;
        $s = preg_replace_callback($re, function ($m) use ($hasDigits, &$converted) {
            $parsed = self::parse($m[1]);
            $currency = ! empty($m[2]);
            if ($parsed === null || (! $currency && ($parsed[0] < 10 || $hasDigits) && $parsed[1] === null && ! preg_match('/\bmil\b/iu', $m[1]))) {
                return $m[0];
            }
            $converted = true;

            return $parsed[0].($parsed[1] !== null ? ','.str_pad((string) $parsed[1], 2, '0', STR_PAD_LEFT) : '').($currency ? ' reais' : '');
        }, $s) ?? $s;
        // "120 reais e 50 centavos" / "25 e 50 centavos" → "120,50 reais"
        $s = preg_replace_callback('/(\d+)\s*(?:reais|real)?\s*e\s*(\d{1,2})\s*centavos/iu', fn ($m) => $m[1].','.str_pad($m[2], 2, '0', STR_PAD_LEFT).' reais', $s) ?? $s;
        $s = preg_replace_callback('/(?<![\d,.])(\d{1,2})\s*centavos/iu', fn ($m) => '0,'.str_pad($m[1], 2, '0', STR_PAD_LEFT).' reais', $s) ?? $s;
        // "1,5 mil" / "2 mil" já são tratados pelo leitor de valores

        return [$s, $converted];
    }

    /** "cento e vinte" → 120; "dois mil e quinhentos" → 2500; "um milhão" → 1000000. */
    public static function value(string $words): ?int
    {
        $r = self::parse($words);

        return $r ? $r[0] : null;
    }

    /**
     * Valor e centavos: "trinta e nove e noventa" → [39, 90] (dezena depois de unidade não compõe o mesmo número:
     * o que vem depois do "e" são os centavos).
     *
     * @return array{0:int, 1:?int}|null
     */
    public static function parse(string $words): ?array
    {
        $tokens = array_values(array_filter(preg_split('/\s+/u', Str::lower(Str::ascii(trim($words)))) ?: [], fn ($t) => $t !== ''));
        $total = 0;
        $group = 0;
        $last = null;   // classe do último número do grupo: 1 = unidade/10-19, 10 = dezena, 100 = centena
        $any = false;
        foreach ($tokens as $i => $t) {
            if ($t === 'e') {
                continue;
            }
            if ($t === 'mil' || in_array($t, ['milhao', 'milhoes'], true)) {
                $total += max(1, $group) * ($t === 'mil' ? 1000 : 1_000_000);
                $group = 0;
                $last = null;
                $any = true;

                continue;
            }
            if (! array_key_exists($t, self::UNITS)) {
                return null;
            }
            $v = self::UNITS[$t];
            $class = $v >= 100 ? 100 : ($v >= 20 ? 10 : 1);
            if ($last !== null && $class >= $last) {
                // composição quebrada: o resto são os centavos ("trinta e nove e noventa")
                $rest = self::parse(implode(' ', array_slice($tokens, $i)));
                if ($rest && $rest[0] < 100 && $rest[1] === null) {
                    return [$total + $group, $rest[0]];
                }

                return null;
            }
            $group += $v;
            $last = $class;
            $any = true;
        }

        return $any ? [$total + $group, null] : null;
    }

    private static function accentRe(string $w): string
    {
        return strtr($w, ['tres' => 'tr[eê]s', 'cinquenta' => 'cinq[uü]enta']);
    }
}
