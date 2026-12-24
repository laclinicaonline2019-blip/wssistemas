<?php
declare(strict_types=1);

/** Lê e escreve Excel (.xlsx) e CSV sem biblioteca externa. Só valores: fórmulas, macros e links são ignorados. */
final class Planilha
{
    public const MAX_LINHAS = 2000;

    /** @return array<int,array<int,string>> linhas com as células em texto */
    public static function ler(string $arquivo, string $nome): array
    {
        if (filesize($arquivo) > 5 * 1024 * 1024) throw new RuntimeException('A planilha pode ter até 5 MB.');
        $ini = (string)file_get_contents($arquivo, false, null, 0, 8);
        if (str_starts_with($ini, "PK\x03\x04")) $l = self::xlsx($arquivo);
        elseif (str_starts_with($ini, "\xD0\xCF\x11\xE0")) throw new RuntimeException('Este é o formato antigo do Excel (.xls). Salve como .xlsx ou CSV e envie de novo.');
        elseif (preg_match('/\.(csv|txt)$/i', $nome)) $l = self::csv($arquivo);
        else throw new RuntimeException('Envie uma planilha .xlsx ou .csv.');
        $l = array_values(array_filter($l, fn($r) => trim(implode('', $r)) !== ''));
        if (count($l) < 2) throw new RuntimeException('A planilha está vazia. A primeira linha precisa ter os títulos das colunas.');
        if (count($l) > self::MAX_LINHAS + 1) throw new RuntimeException('Envie até ' . self::MAX_LINHAS . ' linhas por planilha.');
        return $l;
    }

    private static function csv(string $arquivo): array
    {
        $t = (string)file_get_contents($arquivo);
        if (str_contains(substr($t, 0, 2000), "\0")) throw new RuntimeException('O arquivo não é um CSV de texto.');
        $t = (string)preg_replace('/^\xEF\xBB\xBF/', '', $t);
        if (!mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252'); // CSV salvo pelo Excel no Windows
        $p = strtok($t, "\r\n") ?: '';
        $sep = substr_count($p, ';') >= substr_count($p, ',') ? ';' : ',';
        if (substr_count($p, "\t") > substr_count($p, $sep)) $sep = "\t";
        $h = fopen('php://temp', 'r+'); fwrite($h, $t); rewind($h);
        $r = [];
        while (($c = fgetcsv($h, 0, $sep, '"', '')) !== false) { $r[] = array_map(fn($x) => trim((string)$x), $c); if (count($r) > self::MAX_LINHAS + 50) break; }
        fclose($h);
        return $r;
    }

    private static function xml(ZipArchive $z, string $nome): ?SimpleXMLElement
    {
        $s = $z->statName($nome);
        if (!$s) return null;
        if ($s['size'] > 40 * 1024 * 1024) throw new RuntimeException('A planilha é grande demais por dentro. Copie só os dados para uma nova.');
        $x = (string)$z->getFromName($nome);
        if (stripos($x, '<!DOCTYPE') !== false || stripos($x, '<!ENTITY') !== false) throw new RuntimeException('Planilha inválida.');
        $antes = libxml_use_internal_errors(true);
        $r = simplexml_load_string($x, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors(); libxml_use_internal_errors($antes);
        if (!$r) throw new RuntimeException('Não foi possível ler a planilha. Salve de novo como .xlsx ou CSV.');
        return $r;
    }

    private static function xlsx(string $arquivo): array
    {
        if (!class_exists('ZipArchive')) throw new RuntimeException('Este servidor não lê .xlsx. Salve a planilha como CSV.');
        $z = new ZipArchive();
        if ($z->open($arquivo) !== true) throw new RuntimeException('Não foi possível abrir a planilha.');
        try {
            $texto = fn($e) => isset($e->r) ? implode('', array_map(fn($r) => (string)$r->t, iterator_to_array($e->r, false))) : (string)$e->t;
            $com = [];
            if ($s = self::xml($z, 'xl/sharedStrings.xml')) foreach ($s->si as $si) $com[] = $texto($si);
            // A primeira aba, na ordem em que aparece no Excel
            $folha = 'xl/worksheets/sheet1.xml';
            $wb = self::xml($z, 'xl/workbook.xml'); $rel = self::xml($z, 'xl/_rels/workbook.xml.rels');
            if ($wb && $rel && isset($wb->sheets->sheet[0])) {
                $rid = (string)$wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                foreach ($rel->Relationship as $x) if ((string)$x['Id'] === $rid) { $alvo = (string)$x['Target']; $folha = str_starts_with($alvo, '/') ? ltrim($alvo, '/') : 'xl/' . $alvo; }
            }
            $sh = self::xml($z, $folha);
            if (!$sh) throw new RuntimeException('A planilha não tem abas com dados.');
            $r = [];
            foreach ($sh->sheetData->row as $row) {
                $l = []; $seq = 0;
                foreach ($row->c as $c) {
                    $col = 0;
                    foreach (str_split(preg_replace('/\d/', '', (string)$c['r'])) as $ch) if ($ch !== '') $col = $col * 26 + ord($ch) - 64;
                    $i = $col ? $col - 1 : $seq; $seq = $i + 1;
                    if ($i > 60) continue;
                    $t = (string)$c['t'];
                    $l[$i] = trim($t === 's' ? ($com[(int)$c->v] ?? '') : ($t === 'inlineStr' ? $texto($c->is) : (string)$c->v));
                }
                if ($l) { $r[] = array_replace(array_fill(0, max(array_keys($l)) + 1, ''), $l); }
                if (count($r) > self::MAX_LINHAS + 50) break;
            }
            return $r;
        } finally {
            $z->close();
        }
    }

    /** Número da planilha: 1.234,56 (texto), 1234.56 (célula de número) ou R$ 90. */
    public static function numero(string $v): string
    {
        $v = trim(str_replace(['R$', ' ', "\u{A0}"], '', $v));
        if (preg_match('/^\d+(\.\d+)?(E-?\d+)?$/i', $v)) return number_format((float)$v, 2, ',', '');
        return $v;
    }

    /** Data: 31/12/2026, 2026-12-31 ou o número de dias do Excel. */
    public static function data(string $v): string
    {
        $v = trim($v);
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m)) return checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : 'inválida';
        if (preg_match('/^\d{5}(\.\d+)?$/', $v)) return gmdate('Y-m-d', ((int)$v - 25569) * 86400);
        return $v === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : 'inválida';
    }

    /** Baixa um .xlsx simples. Texto que começa com = + - @ vai como texto puro, nunca como fórmula. */
    public static function baixar(string $arquivo, array $linhas, array $ajuda = []): never
    {
        $e = fn($t) => htmlspecialchars((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$t), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $folha = function (array $ls) use ($e) {
            $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>' . implode('', array_map(fn($i) => '<col min="' . $i . '" max="' . $i . '" width="24" customWidth="1"/>', range(1, max(1, count($ls[0] ?? []))))) . '</cols><sheetData>';
            foreach (array_values($ls) as $n => $l) {
                $x .= '<row r="' . ($n + 1) . '">';
                foreach (array_values($l) as $i => $c) {
                    $ref = ($i > 25 ? chr(64 + intdiv($i, 26)) : '') . chr(65 + $i % 26) . ($n + 1);
                    $x .= is_int($c) || is_float($c) ? '<c r="' . $ref . '"><v>' . $c . '</v></c>' : '<c r="' . $ref . '" t="inlineStr"' . ($n === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $e($c) . '</t></is></c>';
                }
                $x .= '</row>';
            }
            return $x . '</sheetData></worksheet>';
        };
        $abas = ['Dados' => $linhas] + ($ajuda ? ['Como preencher' => $ajuda] : []);
        $tmp = tempnam(sys_get_temp_dir(), 'fs');
        $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
        $ct = $sheets = $rels = ''; $i = 0;
        foreach ($abas as $nome => $ls) {
            $i++;
            $z->addFromString("xl/worksheets/sheet$i.xml", $folha($ls));
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheets .= '<sheet name="' . $e($nome) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $h = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $z->addFromString('[Content_Types].xml', $h . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $ct . '</Types>');
        $z->addFromString('_rels/.rels', $h . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', $h . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets . '</sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', $h . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rId99" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $z->addFromString('xl/styles.xml', $h . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $z->close();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $arquivo . '.xlsx"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp); unlink($tmp);
        exit;
    }
}
