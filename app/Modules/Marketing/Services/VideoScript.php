<?php

namespace App\Modules\Marketing\Services;

/** Roteiro do vídeo sem apresentador: valida e normaliza o JSON da IA (ou da edição na tela). */
class VideoScript
{
    public const MAX_SCENES = 10;

    /** @return array{cenas: list<array{texto: string, narracao: string, segundos: int}>, legenda: string}|null */
    public static function parse(string $text): ?array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = $start !== false && $end > $start ? json_decode(substr($text, $start, $end - $start + 1), true) : null;

        return is_array($data) ? self::normalize($data) : null;
    }

    public static function normalize(array $data): ?array
    {
        $scenes = [];
        foreach (is_array($data['cenas'] ?? null) ? $data['cenas'] : [] as $s) {
            $text = is_array($s) ? self::clean($s['texto'] ?? '', 120) : '';
            if ($text === '') {
                continue;
            }
            $scenes[] = ['texto' => $text, 'narracao' => self::clean($s['narracao'] ?? '', 400), 'segundos' => max(2, min(15, (int) ($s['segundos'] ?? 4)))];
        }
        if ($scenes === []) {
            return null;
        }

        return ['cenas' => array_slice($scenes, 0, self::MAX_SCENES), 'legenda' => is_string($data['legenda'] ?? null) ? mb_substr(trim($data['legenda']), 0, 2000) : ''];
    }

    public static function toText(array $video): string
    {
        $out = '';
        foreach ($video['cenas'] as $i => $s) {
            $out .= 'Cena '.($i + 1)." ({$s['segundos']} s)\n  Texto na tela: {$s['texto']}\n  Narração: ".($s['narracao'] ?: '(sem narração)')."\n";
        }

        return $out."\nLegenda da publicação:\n".$video['legenda'];
    }

    private static function clean(mixed $v, int $max): string
    {
        return is_string($v) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $v)), 0, $max) : '';
    }
}
