<?php
declare(strict_types=1);

/** Localização: CEP e endereço viram coordenadas. Só o CEP ou o endereço sai daqui, nunca quem perguntou. */
final class Geo
{
    public const UFS = ['AC','AL','AM','AP','BA','CE','DF','ES','GO','MA','MG','MS','MT','PA','PB','PE','PI','PR','RJ','RN','RO','RR','RS','SC','SE','SP','TO'];

    private static function get(string $url): ?array
    {
        if (!function_exists('curl_init')) return null;
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'FacilitSaude/1.0', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $r = curl_exec($c);
        $ok = $r !== false && curl_getinfo($c, CURLINFO_HTTP_CODE) === 200;
        curl_close($c);
        $d = $ok ? json_decode((string)$r, true) : null;
        return is_array($d) ? $d : null;
    }

    private static function cache(string $chave, callable $fn): array
    {
        $chave = mb_substr($chave, 0, 190);
        $c = DB::one('SELECT * FROM geo_cache WHERE chave = ?', [$chave]);
        // Resposta vazia vale um dia; depois tenta de novo
        if ($c && ($c['lat'] !== null || $c['cidade'] !== null || $c['created_at'] > date('Y-m-d H:i:s', time() - 86400))) return $c;
        $d = $fn() + ['lat' => null, 'lng' => null, 'uf' => null, 'cidade' => null, 'bairro' => null];
        // Fora do Brasil é resposta errada do serviço
        if ($d['lat'] !== null && ((float)$d['lat'] > 6 || (float)$d['lat'] < -34.5 || (float)$d['lng'] > -28 || (float)$d['lng'] < -74.5)) $d['lat'] = $d['lng'] = null;
        DB::run('DELETE FROM geo_cache WHERE chave = ?', [$chave]);
        try { DB::insert('geo_cache', $d + ['chave' => $chave, 'created_at' => now()]); } catch (PDOException) {}
        return $d;
    }

    private static function nominatim(string $q): array
    {
        $r = self::get(rtrim((string)setting('geo_url_busca', 'https://nominatim.openstreetmap.org'), '/') . '/search?' . http_build_query(['q' => $q, 'format' => 'json', 'limit' => 1, 'countrycodes' => 'br']));
        return isset($r[0]['lat'], $r[0]['lon']) ? ['lat' => round((float)$r[0]['lat'], 6), 'lng' => round((float)$r[0]['lon'], 6)] : [];
    }

    /** @return array{lat:?float,lng:?float,uf:?string,cidade:?string,bairro:?string} */
    public static function cep(string $cep): ?array
    {
        $cep = only_digits($cep);
        if (strlen($cep) !== 8) return null;
        $r = self::cache('cep:' . $cep, function () use ($cep) {
            $d = self::get(rtrim((string)setting('geo_url_cep', 'https://brasilapi.com.br'), '/') . '/api/cep/v2/' . $cep);
            if (!$d || empty($d['city'])) return [];
            $r = ['uf' => mb_substr((string)$d['state'], 0, 2), 'cidade' => mb_substr((string)$d['city'], 0, 100), 'bairro' => mb_substr((string)($d['neighborhood'] ?? ''), 0, 100) ?: null];
            $c = $d['location']['coordinates'] ?? [];
            if (!empty($c['latitude']) && !empty($c['longitude'])) return $r + ['lat' => round((float)$c['latitude'], 6), 'lng' => round((float)$c['longitude'], 6)];
            return $r + (self::nominatim(implode(', ', array_filter([$d['street'] ?? '', $r['bairro'], $r['cidade'], $r['uf']]))) ?: self::nominatim($r['cidade'] . ', ' . $r['uf']));
        });
        return $r['lat'] !== null || $r['cidade'] !== null ? $r : null;
    }

    /** Descobre a posição da clínica. O administrador pode corrigir à mão. */
    public static function clinica(int $id): bool
    {
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$id]);
        if (!$c || !$c['cidade']) return false;
        $end = implode(', ', array_filter([trim($c['endereco'] . ' ' . $c['numero']), $c['bairro'], $c['cidade'], $c['uf']]));
        $g = self::cache('end:' . md5($end), fn() => self::nominatim($end) ?: self::nominatim($c['bairro'] . ', ' . $c['cidade'] . ', ' . $c['uf']));
        if ($g['lat'] === null && $c['cep']) $g = self::cep((string)$c['cep']) ?? $g;
        if ($g['lat'] === null) return false;
        DB::update('clinics', ['lat' => $g['lat'], 'lng' => $g['lng']], 'id = :id', ['id' => $id]);
        return true;
    }

    /** Clínicas antigas sem posição: algumas por dia, sem atrasar ninguém. */
    public static function completar(int $n = 5): void
    {
        foreach (DB::all("SELECT id FROM clinics WHERE lat IS NULL AND status = 'ativa' ORDER BY id LIMIT " . $n) as $c) self::clinica((int)$c['id']);
    }

    /** Horário por dia da semana: ['seg' => ['07:00','18:00'], ...]. */
    public const DIAS = ['dom' => 'Domingo', 'seg' => 'Segunda', 'ter' => 'Terça', 'qua' => 'Quarta', 'qui' => 'Quinta', 'sex' => 'Sexta', 'sab' => 'Sábado'];

    public static function horarios(array $post): ?string
    {
        $r = [];
        foreach (self::DIAS as $d => $n) {
            [$a, $b] = [(string)($post[$d][0] ?? ''), (string)($post[$d][1] ?? '')];
            if ($a === '' && $b === '') continue;
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $a) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $b) || $a >= $b) throw new RuntimeException("Confira o horário de $n: a abertura precisa ser antes do fechamento.");
            $r[$d] = [$a, $b];
        }
        return $r ? json_encode($r) : null;
    }

    public static function aberta(?string $json, ?int $t = null): ?bool
    {
        $h = $json ? json_decode($json, true) : null;
        if (!$h) return null;
        $t ??= time();
        $d = $h[array_keys(self::DIAS)[(int)date('w', $t)]] ?? null;
        return $d !== null && date('H:i', $t) >= $d[0] && date('H:i', $t) < $d[1];
    }
}
