<?php
declare(strict_types=1);

/** PDF simples (A4, Helvetica) feito no próprio servidor: textos, linhas, retângulos e imagens. Medidas em pontos, origem no alto. */
final class Pdf
{
    private const LARG = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
    private array $paginas = [];
    private array $imagens = [];

    public function page(): void { $this->paginas[] = ''; }
    private function out(string $s): void { $this->paginas[count($this->paginas) - 1] .= $s . "\n"; }
    private static function cp(string $t): string { return (string)@iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $t); }

    private static function cor(string $hex): string
    {
        return implode(' ', array_map(fn($h) => round(hexdec($h) / 255, 3), str_split($hex, 2)));
    }

    public static function width(string $t, float $tam, bool $negrito = false): float
    {
        $w = 0;
        $a = (string)preg_replace('/[^\x20-\x7e]/', 'a', self::cp($t)); // letra acentuada: largura próxima à de "a"
        for ($i = 0; $i < strlen($a); $i++) $w += self::LARG[ord($a[$i]) - 32];
        return $w * $tam / 1000 * ($negrito ? 1.07 : 1);
    }

    public function text(float $x, float $y, string $t, float $tam = 10, bool $negrito = false, string $cor = '0E2A47'): void
    {
        $t = strtr(self::cp($t), ['\\' => '\\\\', '(' => '\(', ')' => '\)', "\r" => '', "\n" => ' ']);
        $this->out('BT /' . ($negrito ? 'F2' : 'F1') . " $tam Tf " . self::cor($cor) . ' rg ' . round($x, 2) . ' ' . round(842 - $y, 2) . " Td ($t) Tj ET");
    }

    /** Escreve com quebra de linha e devolve o próximo y. */
    public function block(float $x, float $y, float $larg, string $t, float $tam = 10, bool $negrito = false, string $cor = '0E2A47', int $max = 30): float
    {
        $linhas = [];
        foreach (preg_split('/\R/', trim($t)) as $p) {
            $l = '';
            foreach (explode(' ', trim($p)) as $w) {
                while (self::width($w, $tam, $negrito) > $larg) { // palavra maior que a linha
                    $k = max(1, (int)floor(mb_strlen($w) * $larg / self::width($w, $tam, $negrito)) - 1);
                    if ($l !== '') { $linhas[] = $l; $l = ''; }
                    $linhas[] = mb_substr($w, 0, $k);
                    $w = mb_substr($w, $k);
                }
                if ($l !== '' && self::width("$l $w", $tam, $negrito) > $larg) { $linhas[] = $l; $l = $w; } else $l = ltrim("$l $w");
            }
            $linhas[] = $l;
        }
        if (count($linhas) > $max) { $linhas = array_slice($linhas, 0, $max); $linhas[$max - 1] .= ' (...)'; }
        foreach ($linhas as $l) { $this->text($x, $y, $l, $tam, $negrito, $cor); $y += $tam * 1.4; }
        return $y;
    }

    public function rect(float $x, float $y, float $w, float $h, string $cor): void
    {
        $this->out(self::cor($cor) . ' rg ' . round($x, 2) . ' ' . round(842 - $y - $h, 2) . ' ' . round($w, 2) . ' ' . round($h, 2) . ' re f');
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $cor = 'DCE4EE', bool $tracejada = false): void
    {
        $this->out(($tracejada ? '[4 3] 0 d ' : '[] 0 d ') . self::cor($cor) . " RG 1 w $x1 " . (842 - $y1) . " m $x2 " . (842 - $y2) . ' l S');
    }

    public function qr(float $x, float $y, float $tam, string $texto): void
    {
        $m = Qr::matrix($texto);
        $u = $tam / (count($m) + 8);
        $this->rect($x, $y, $tam, $tam, 'FFFFFF');
        foreach ($m as $j => $l) foreach ($l as $i => $b) if ($b) $this->rect($x + ($i + 4) * $u, $y + ($j + 4) * $u, $u + .05, $u + .05, '000000');
    }

    public function image(string $arquivo, float $x, float $y, float $w): void
    {
        if (!isset($this->imagens[$arquivo])) {
            $src = @imagecreatefromstring((string)@file_get_contents($arquivo));
            if (!$src) return;
            $lw = imagesx($src); $lh = imagesy($src);
            $nw = min(400, $lw); $nh = (int)round($lh * $nw / $lw);
            $d = imagecreatetruecolor($nw, $nh);
            imagefill($d, 0, 0, imagecolorallocate($d, 255, 255, 255));
            imagecopyresampled($d, $src, 0, 0, 0, 0, $nw, $nh, $lw, $lh);
            ob_start(); imagejpeg($d, null, 90);
            $this->imagens[$arquivo] = [count($this->imagens) + 1, $nw, $nh, (string)ob_get_clean()];
        }
        [$n, $iw, $ih] = $this->imagens[$arquivo];
        $h = $w * $ih / $iw;
        $this->out("q $w 0 0 " . round($h, 2) . " $x " . round(842 - $y - $h, 2) . " cm /I$n Do Q");
    }

    public function render(string $titulo): string
    {
        $o = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            5 => '<< /Title (' . strtr(self::cp($titulo), ['\\' => '', '(' => '', ')' => '']) . ') >>'];
        $x = '';
        foreach ($this->imagens as [$n, $w, $h, $jpg]) {
            $o[] = "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpg) . " >>\nstream\n$jpg\nendstream";
            $x .= "/I$n " . array_key_last($o) . ' 0 R ';
        }
        $kids = [];
        foreach ($this->paginas as $p) {
            $z = (string)gzcompress($p);
            $o[] = '<< /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n$z\nendstream";
            $c = array_key_last($o);
            $o[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents $c 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> /XObject << $x>> >> >>";
            $kids[] = array_key_last($o) . ' 0 R';
        }
        $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $s = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $pos = [];
        foreach ($o as $i => $d) { $pos[$i] = strlen($s); $s .= "$i 0 obj\n$d\nendobj\n"; }
        $ini = strlen($s);
        $s .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n";
        foreach ($pos as $p) $s .= sprintf("%010d 00000 n \n", $p);
        return $s . 'trailer << /Size ' . (count($o) + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n$ini\n%%EOF";
    }
}
