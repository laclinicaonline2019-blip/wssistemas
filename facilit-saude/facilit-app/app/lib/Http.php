<?php
declare(strict_types=1);

/** Cliente HTTP mínimo (cURL) para as APIs de pagamento. */
final class Http
{
    /**
     * @return array{status:int, body:mixed, raw:string}
     */
    public static function request(string $method, string $url, array $headers = [], $body = null, bool $form = false): array
    {
        $ch = curl_init($url);
        $h = [];
        foreach ($headers as $k => $v) $h[] = "$k: $v";
        if ($body !== null) {
            if ($form) {
                $payload = is_array($body) ? http_build_query($body) : (string)$body;
                $h[] = 'Content-Type: application/x-www-form-urlencoded';
            } else {
                $payload = is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE);
                $h[] = 'Content-Type: application/json';
            }
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $h[] = 'Accept: application/json';
        $h[] = 'User-Agent: FacilitSaude/1.0';
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $h,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) {
            log_app('HTTP falhou', ['url' => $url, 'erro' => $err]);
            throw new RuntimeException('Não foi possível conectar ao serviço de pagamento: ' . $err);
        }
        $decoded = json_decode((string)$raw, true);
        if ($status >= 400) log_app('HTTP ' . $status, ['url' => $url, 'resposta' => mb_substr((string)$raw, 0, 2000)]);
        return ['status' => $status, 'body' => $decoded ?? $raw, 'raw' => (string)$raw];
    }

    /** Várias consultas GET ao mesmo tempo. @return array<int|string, ?array> corpo de cada uma, ou null se falhou */
    public static function getMany(array $urls, array $headers = []): array
    {
        $h = ['Accept: application/json', 'User-Agent: FacilitSaude/1.0'];
        foreach ($headers as $k => $v) $h[] = "$k: $v";
        $mh = curl_multi_init();
        $chs = [];
        foreach ($urls as $k => $u) {
            $chs[$k] = curl_init($u);
            curl_setopt_array($chs[$k], [CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10]);
            curl_multi_add_handle($mh, $chs[$k]);
        }
        do {
            $st = curl_multi_exec($mh, $rodando);
            if ($rodando) curl_multi_select($mh, 1.0);
        } while ($rodando && $st === CURLM_OK);
        $out = [];
        foreach ($chs as $k => $ch) {
            $b = json_decode((string)curl_multi_getcontent($ch), true);
            $out[$k] = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && is_array($b) ? $b : null;
            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);
        return $out;
    }
}
