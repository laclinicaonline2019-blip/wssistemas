<?php

namespace App\Modules\Help\Services;

/**
 * Reconhece links do YouTube e do Vimeo e extrai o ID do vídeo.
 * Qualquer outro endereço é recusado (o player é embutido com CSP restrita a esses dois).
 */
final class VideoUrl
{
    /** @return array{provider: string, video_id: string}|null */
    public static function parse(string $url): ?array
    {
        $url = trim($url);
        $parts = parse_url($url);

        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', $parts['host'] ?? ''));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        $youtube = null;
        if ($host === 'youtu.be') {
            $youtube = trim($path, '/');
        } elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            if ($path === '/watch') {
                $youtube = $query['v'] ?? null;
            } elseif (preg_match('#^/(embed|shorts|live|v)/([^/]+)#', $path, $m)) {
                $youtube = $m[2];
            }
        }

        if ($youtube !== null) {
            return is_string($youtube) && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $youtube)
                ? ['provider' => 'youtube', 'video_id' => $youtube]
                : null;
        }

        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true) && preg_match('#/(\d{5,12})(?:/|$)#', $path, $m)) {
            return ['provider' => 'vimeo', 'video_id' => $m[1]];
        }

        return null;
    }
}
