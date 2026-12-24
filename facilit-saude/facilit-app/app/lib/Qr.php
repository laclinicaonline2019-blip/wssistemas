<?php
declare(strict_types=1);

/** QR Code gerado no próprio servidor (sem serviço externo): modo byte, correção M, versões 1 a 10. */
final class Qr
{
    /** [bytes de correção por bloco, blocos (tamanhos)] */
    private const V = [1 => [10, [16]], [16, [28]], [26, [44]], [18, [32, 32]], [24, [43, 43]], [16, [27, 27, 27, 27]], [18, [31, 31, 31, 31]],
        [22, [38, 38, 39, 39]], [22, [36, 36, 36, 37, 37]], [26, [43, 43, 43, 43, 44]]];
    private const ALINHA = [1 => [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];

    /** @return bool[][] matriz de módulos (true = preto) */
    public static function matrix(string $texto): array
    {
        $n = strlen($texto);
        for ($v = 1; $v <= 10; $v++) if (array_sum(self::V[$v][1]) >= $n + ($v < 10 ? 2 : 3)) break;
        if ($v > 10) throw new RuntimeException('Texto grande demais para o QR Code.');
        [$ecLen, $blocos] = self::V[$v];
        $total = array_sum($blocos);
        $bits = '0100' . str_pad(decbin($n), $v < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $n; $i++) $bits .= str_pad(decbin(ord($texto[$i])), 8, '0', STR_PAD_LEFT);
        $bits .= str_repeat('0', min(4, $total * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $dados = array_map('bindec', str_split($bits, 8));
        for ($i = 0; count($dados) < $total; $i++) $dados[] = $i % 2 ? 0x11 : 0xEC;

        [$exp, $log] = self::tables();
        $gen = [1];
        for ($i = 0; $i < $ecLen; $i++) {
            $novo = array_fill(0, count($gen) + 1, 0);
            foreach ($gen as $j => $g) {
                $novo[$j] ^= $g;
                if ($g) $novo[$j + 1] ^= $exp[($log[$g] + $i) % 255];
            }
            $gen = $novo;
        }
        $bd = []; $be = []; $pos = 0;
        foreach ($blocos as $tam) {
            $d = array_slice($dados, $pos, $tam); $pos += $tam;
            $r = array_merge($d, array_fill(0, $ecLen, 0));
            for ($i = 0; $i < $tam; $i++) {
                if (!($c = $r[$i])) continue;
                foreach ($gen as $j => $g) if ($g) $r[$i + $j] ^= $exp[($log[$g] + $log[$c]) % 255];
            }
            $bd[] = $d; $be[] = array_slice($r, $tam);
        }
        $seq = [];
        for ($i = 0; $i < max($blocos); $i++) foreach ($bd as $d) if (isset($d[$i])) $seq[] = $d[$i];
        for ($i = 0; $i < $ecLen; $i++) foreach ($be as $e) $seq[] = $e[$i];
        $fluxo = implode('', array_map(fn($b) => str_pad(decbin($b), 8, '0', STR_PAD_LEFT), $seq));

        $s = 17 + 4 * $v;
        $m = array_fill(0, $s, array_fill(0, $s, null)); // null = módulo livre
        foreach ([[0, 0], [0, $s - 7], [$s - 7, 0]] as [$ly, $lx]) {
            for ($y = -1; $y <= 7; $y++) for ($x = -1; $x <= 7; $x++) {
                if (!isset($m[$ly + $y]) || $lx + $x < 0 || $lx + $x >= $s) continue;
                $anel = max(abs($y - 3), abs($x - 3));
                $m[$ly + $y][$lx + $x] = $anel <= 1 || $anel === 3;
            }
        }
        for ($i = 8; $i < $s - 8; $i++) $m[6][$i] = $m[$i][6] = $i % 2 === 0;
        foreach (self::ALINHA[$v] as $cy) foreach (self::ALINHA[$v] as $cx) {
            if (($cy === 6 && ($cx === 6 || $cx === $s - 7)) || ($cx === 6 && $cy === $s - 7)) continue;
            for ($y = -2; $y <= 2; $y++) for ($x = -2; $x <= 2; $x++) $m[$cy + $y][$cx + $x] = max(abs($y), abs($x)) !== 1;
        }
        if ($v >= 7) {
            $r = $v;
            for ($i = 0; $i < 12; $i++) $r = ($r << 1) ^ (($r >> 11) * 0x1F25);
            $info = $v << 12 | $r;
            for ($i = 0; $i < 18; $i++) $m[intdiv($i, 3)][$s - 11 + $i % 3] = $m[$s - 11 + $i % 3][intdiv($i, 3)] = (bool)($info >> $i & 1);
        }
        self::formato($m, $s, 0); // reserva o espaço

        $livre = [];
        $i = 0;
        for ($col = $s - 1; $col > 0; $col -= 2) {
            if ($col === 6) $col--;
            $sobe = (($col + ($col < 6 ? 1 : 0)) & 2) === (($s - 1) & 2); // alterna subindo e descendo a cada par de colunas
            for ($k = 0; $k < $s; $k++) {
                $y = $sobe ? $s - 1 - $k : $k;
                foreach ([$col, $col - 1] as $x) if ($m[$y][$x] === null) $livre[] = [$y, $x, ($fluxo[$i++] ?? '0') === '1'];
            }
        }
        $melhor = null; $menor = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $t = $m;
            foreach ($livre as [$y, $x, $b]) $t[$y][$x] = $b !== self::mascara($mask, $y, $x);
            self::formato($t, $s, $mask);
            if (($p = self::penalidade($t, $s)) < $menor) { $menor = $p; $melhor = $t; }
        }
        return $melhor;
    }

    public static function svg(string $texto, int $px = 200): string
    {
        $m = self::matrix($texto);
        $s = count($m) + 8;
        $d = '';
        foreach ($m as $y => $l) foreach ($l as $x => $b) if ($b) $d .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $s . ' ' . $s . '" width="' . $px . '" height="' . $px . '" role="img" aria-label="QR Code do voucher" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h' . $s . 'v' . $s . 'H0z"/><path d="' . $d . '"/></svg>';
    }

    private static function tables(): array
    {
        $exp = $log = []; $x = 1;
        for ($i = 0; $i < 255; $i++) { $exp[$i] = $x; $log[$x] = $i; $x <<= 1; if ($x > 255) $x ^= 0x11D; }
        return [$exp, $log];
    }

    private static function mascara(int $k, int $y, int $x): bool
    {
        return match ($k) {
            0 => ($y + $x) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0, 3 => ($y + $x) % 3 === 0,
            4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0, 5 => $y * $x % 2 + $y * $x % 3 === 0,
            6 => ($y * $x % 2 + $y * $x % 3) % 2 === 0, default => (($y + $x) % 2 + $y * $x % 3) % 2 === 0,
        };
    }

    private static function formato(array &$m, int $s, int $mask): void
    {
        $d = $mask; // nível de correção M = 00
        $r = $d;
        for ($i = 0; $i < 10; $i++) $r = ($r << 1) ^ (($r >> 9) * 0x537);
        $f = ($d << 10 | $r) ^ 0x5412;
        $b = fn(int $i) => (bool)($f >> $i & 1);
        for ($i = 0; $i <= 5; $i++) $m[$i][8] = $b($i);
        $m[7][8] = $b(6); $m[8][8] = $b(7); $m[8][7] = $b(8);
        for ($i = 9; $i < 15; $i++) $m[8][14 - $i] = $b($i);
        for ($i = 0; $i < 8; $i++) $m[8][$s - 1 - $i] = $b($i);
        for ($i = 8; $i < 15; $i++) $m[$s - 15 + $i][8] = $b($i);
        $m[$s - 8][8] = true;
    }

    private static function penalidade(array $m, int $s): int
    {
        $p = 0; $pretos = 0; $linhas = [];
        for ($i = 0; $i < $s; $i++) {
            $h = $c = '';
            for ($j = 0; $j < $s; $j++) { $h .= $m[$i][$j] ? '1' : '0'; $c .= $m[$j][$i] ? '1' : '0'; }
            $linhas[] = $h;
            $pretos += substr_count($h, '1');
            foreach ([$h, $c] as $l) {
                preg_match_all('/0{5,}|1{5,}/', $l, $r);
                foreach ($r[0] as $x) $p += strlen($x) - 2;
                $p += 40 * (preg_match_all('/(?=10111010000)/', $l) + preg_match_all('/(?=00001011101)/', $l));
            }
        }
        for ($y = 0; $y < $s - 1; $y++) for ($x = 0; $x < $s - 1; $x++) {
            if ($linhas[$y][$x] === $linhas[$y][$x + 1] && $linhas[$y][$x] === $linhas[$y + 1][$x] && $linhas[$y][$x] === $linhas[$y + 1][$x + 1]) $p += 3;
        }
        return $p + 10 * (int)floor(abs($pretos * 100 / ($s * $s) - 50) / 5);
    }
}
