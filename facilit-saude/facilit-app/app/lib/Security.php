<?php
declare(strict_types=1);

/**
 * Camada de segurança da Facilit Saúde.
 *  - Cabeçalhos HTTP (CSP, HSTS, anti-clickjacking, anti-sniffing, Permissions-Policy)
 *  - HTTPS obrigatório em produção
 *  - Sessão: expiração por inatividade, novo ID a cada login, vínculo com o navegador
 *  - Limite de tentativas por IP gravado no banco (não dá para burlar apagando cookies)
 *  - Bloqueio temporário de conta após senhas erradas
 *  - Verificação em duas etapas (TOTP — Google Authenticator / Authy)
 *  - Checagem de origem em todo POST (além do token CSRF)
 *  - Armadilha (honeypot) contra robôs de cadastro
 *  - Trilha de auditoria
 */
final class Security
{
    private static ?string $nonce = null;

    public static function ip(): string
    {
        // Só confia em REMOTE_ADDR. Cabeçalhos X-Forwarded-For podem ser forjados pelo atacante.
        // Se o site ficar atrás do Cloudflare, ative 'trust_cloudflare' no config.php.
        if (config('trust_cloudflare') && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return substr((string)$_SERVER['HTTP_CF_CONNECTING_IP'], 0, 45);
        }
        return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || (config('trust_proxy_https') && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    public static function nonce(): string
    {
        return self::$nonce ??= base64_encode(random_bytes(16));
    }

    /** Executado no início de toda requisição. */
    public static function boot(): void
    {
        // HTTPS obrigatório quando o site está em https (produção)
        if (config('force_https') && !self::isHttps() && PHP_SAPI !== 'cli') {
            header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
            exit;
        }
        self::headers();
        self::sessionGuard();
        self::blockBadRequests();
    }

    public static function headers(): void
    {
        header_remove('X-Powered-By');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(self), payment=(self), usb=(), interest-cohort=()');
        if (self::isHttps()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        $csp = [
            "default-src 'self'",
            "script-src 'self'",                                   // nenhum script inline ou de terceiros
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com",
            "img-src 'self' data: https:",
            "connect-src 'self' https://viacep.com.br https://servicodados.ibge.gov.br",
            "form-action 'self' https://*.mercadopago.com.br https://*.mercadopago.com https://*.asaas.com",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
        ];
        if (self::isHttps()) $csp[] = 'upgrade-insecure-requests';
        header('Content-Security-Policy: ' . implode('; ', $csp));
    }

    /** Expira sessão parada, troca o ID periodicamente e amarra a sessão ao navegador. */
    private static function sessionGuard(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        $now = time();
        $limite = !empty($_SESSION['uid']) && in_array($_SESSION['role'] ?? '', ['admin', 'clinica'], true) ? 4 * 3600 : 12 * 3600;
        if (!empty($_SESSION['_last']) && $now - $_SESSION['_last'] > $limite) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['_flash'][] = ['type' => 'info', 'msg' => 'Sua sessão expirou por inatividade. Entre de novo.'];
        }
        $ua = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if (!empty($_SESSION['uid']) && !empty($_SESSION['_ua']) && !hash_equals($_SESSION['_ua'], $ua)) {
            self::audit('sessao.navegador_diferente', 'user', (int)$_SESSION['uid']);
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['_ua'] = $ua;
        $_SESSION['_last'] = $now;
    }

    /** Recusa métodos estranhos, corpos gigantes e POST vindo de outro site. */
    private static function blockBadRequests(): void
    {
        $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($m, ['GET', 'POST', 'HEAD'], true)) { http_response_code(405); exit; }
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 64 * 1024 * 1024) { http_response_code(413); exit; }
        $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if ($m === 'POST' && !str_contains($path, '/webhook/')) {
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            if ($origin === '' && !empty($_SERVER['HTTP_REFERER'])) $origin = (string)$_SERVER['HTTP_REFERER'];
            $host = strtolower((string)parse_url(base_url(), PHP_URL_HOST));
            $oHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
            if ($origin !== '' && $origin !== 'null' && $oHost !== $host && $oHost !== strtolower((string)($_SERVER['HTTP_HOST'] ?? ''))) {
                self::audit('post.origem_externa', null, null, ['origem' => $origin, 'caminho' => $path]);
                http_response_code(403);
                exit('Origem não permitida.');
            }
        }
    }

    /* ---------------- Limite de tentativas ---------------- */

    /**
     * Conta uma tentativa. Retorna false se o limite estourou (e bloqueia por $bloqueioSeg).
     */
    public static function hit(string $acao, int $max, int $janelaSeg, int $bloqueioSeg = 900, ?string $sujeito = null): bool
    {
        $key = substr($acao . ':' . ($sujeito ?? self::ip()), 0, 190);
        $now = time();
        $r = DB::one('SELECT * FROM rate_limits WHERE chave = ?', [$key]);
        if ($r && $r['bloqueado_ate'] && (int)$r['bloqueado_ate'] > $now) return false;
        if (!$r || $now - (int)$r['janela_inicio'] > $janelaSeg) {
            if ($r) DB::run('UPDATE rate_limits SET tentativas = 1, janela_inicio = ?, bloqueado_ate = NULL WHERE chave = ?', [$now, $key]);
            else try {
                DB::insert('rate_limits', ['chave' => $key, 'tentativas' => 1, 'janela_inicio' => $now]);
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') throw $e; // outro acesso do mesmo endereço criou a linha no mesmo instante
                DB::run('UPDATE rate_limits SET tentativas = tentativas + 1 WHERE chave = ?', [$key]);
            }
            return true;
        }
        $t = (int)$r['tentativas'] + 1;
        if ($t > $max) {
            DB::run('UPDATE rate_limits SET tentativas = ?, bloqueado_ate = ? WHERE chave = ?', [$t, $now + $bloqueioSeg, $key]);
            self::audit('limite.bloqueio', null, null, ['acao' => $acao]);
            return false;
        }
        DB::run('UPDATE rate_limits SET tentativas = ? WHERE chave = ?', [$t, $key]);
        return true;
    }

    public static function clearHits(string $acao, ?string $sujeito = null): void
    {
        DB::run('DELETE FROM rate_limits WHERE chave = ?', [substr($acao . ':' . ($sujeito ?? self::ip()), 0, 190)]);
    }

    /** Use em ações sensíveis: devolve 429 se passar do limite. */
    public static function throttle(string $acao, int $max, int $janelaSeg, int $bloqueioSeg = 900): void
    {
        if (!self::hit($acao, $max, $janelaSeg, $bloqueioSeg)) {
            http_response_code(429);
            header('Retry-After: ' . $bloqueioSeg);
            flash('erro', 'Muitas tentativas seguidas. Aguarde alguns minutos e tente de novo.');
            if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['erro' => 'muitas tentativas'], 429);
            view('public/error', ['code' => 429, 'title' => 'Muitas tentativas', 'msg' => 'Por segurança, bloqueamos novas tentativas por alguns minutos.']);
            exit;
        }
    }

    /* ---------------- Robôs ---------------- */

    public static function honeypotField(): string
    {
        $_SESSION['_form_ts'] = time();
        return '<div aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden">'
            . '<label>Deixe em branco<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
    }

    /** Robôs preenchem o campo escondido ou enviam o formulário rápido demais. */
    public static function isBot(): bool
    {
        if (!empty($_POST['website'])) return true;
        $ts = (int)($_SESSION['_form_ts'] ?? 0);
        return $ts > 0 && time() - $ts < 2;
    }

    /* ---------------- Senhas ---------------- */

    public static function passwordProblem(string $senha, array $dadosPessoais = []): ?string
    {
        if (strlen($senha) < 8) return 'A senha precisa ter pelo menos 8 caracteres.';
        if (strlen($senha) > 200) return 'Senha longa demais.';
        if (!preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) return 'Use letras e números na senha.';
        $comuns = ['12345678', '123456789', 'password', 'senha123', 'senha1234', 'qwerty123', 'abc12345', '11111111', 'facilit123', 'mudar123', 'admin123'];
        if (in_array(strtolower($senha), $comuns, true)) return 'Essa senha é muito comum. Escolha outra.';
        foreach ($dadosPessoais as $d) {
            $d = strtolower(trim((string)$d));
            if (strlen($d) >= 4 && str_contains(strtolower($senha), $d)) return 'Não use seu nome, e-mail ou CPF na senha.';
        }
        return null;
    }

    /* ---------------- Verificação em duas etapas (TOTP, RFC 6238) ---------------- */

    public static function totpSecret(): string
    {
        $alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $s = '';
        for ($i = 0; $i < 32; $i++) $s .= $alfabeto[random_int(0, 31)];
        return $s;
    }

    private static function base32Decode(string $b32): string
    {
        $alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32))) as $c) {
            $bits .= str_pad(decbin(strpos($alfabeto, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }

    public static function totpCode(string $secret, ?int $t = null): string
    {
        $counter = intdiv($t ?? time(), 30);
        $bin = pack('N*', 0) . pack('N*', $counter);
        $h = hash_hmac('sha1', $bin, self::base32Decode($secret), true);
        $o = ord($h[19]) & 0xf;
        $code = ((ord($h[$o]) & 0x7f) << 24 | (ord($h[$o + 1]) & 0xff) << 16 | (ord($h[$o + 2]) & 0xff) << 8 | (ord($h[$o + 3]) & 0xff)) % 1000000;
        return str_pad((string)$code, 6, '0', STR_PAD_LEFT);
    }

    public static function totpVerify(string $secret, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) return false;
        foreach ([-1, 0, 1] as $w) {
            if (hash_equals(self::totpCode($secret, time() + $w * 30), $code)) return true;
        }
        return false;
    }

    /** Cada código do aplicativo entra uma vez só, mesmo dentro do minuto em que ainda valeria. */
    public static function totpUnico(array $u, string $secret, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code);
        return self::totpVerify($secret, $code) && self::hit('totp', 1, 120, 120, 'u' . $u['id'] . ':' . hash('sha256', $code));
    }

    /** Códigos de reserva para quem perdeu o celular. Guardados embaralhados; cada um vale uma vez. */
    public static function reservaCriar(int $userId): array
    {
        $c = [];
        for ($i = 0; $i < 8; $i++) $c[] = random_code(4, 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789') . '-' . random_code(4, 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789');
        DB::update('users', ['totp_reserva' => json_encode(array_map(fn($x) => hash_hmac('sha256', $x, (string)config('app_key')), $c))], 'id = :id', ['id' => $userId]);
        return $c;
    }

    public static function reservaUsar(array $u, string $code): bool
    {
        $l = json_decode((string)$u['totp_reserva'], true) ?: [];
        $h = hash_hmac('sha256', strtoupper(trim($code)), (string)config('app_key'));
        $r = array_values(array_filter($l, fn($x) => !hash_equals($x, $h)));
        if (count($r) === count($l)) return false;
        // A troca só vale se ninguém usou o mesmo código no mesmo instante
        if (!DB::run('UPDATE users SET totp_reserva = ? WHERE id = ? AND totp_reserva = ?', [json_encode($r), $u['id'], $u['totp_reserva']])->rowCount()) return false;
        self::audit('2fa.codigo_reserva', 'user', (int)$u['id'], ['restam' => count($r)]);
        flash('warn', 'Você usou um código de reserva. Restam ' . count($r) . '.');
        return true;
    }

    public static function totpUri(string $secret, string $email): string
    {
        return 'otpauth://totp/' . rawurlencode('Facilit Saúde:' . $email) . '?secret=' . $secret . '&issuer=' . rawurlencode('Facilit Saúde');
    }

    /* ---------------- Auditoria ---------------- */

    public static function audit(string $acao, ?string $alvoTipo = null, ?int $alvoId = null, array $dados = []): void
    {
        try {
            DB::insert('audit_log', [
                'user_id' => $_SESSION['uid'] ?? null, 'acao' => $acao, 'alvo_tipo' => $alvoTipo, 'alvo_id' => $alvoId,
                'ip' => self::ip(), 'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'dados' => $dados ? mb_substr(json_encode($dados, JSON_UNESCAPED_UNICODE), 0, 4000) : null, 'created_at' => now(),
            ]);
        } catch (Throwable) {
            // auditoria nunca derruba a requisição
        }
    }

    /** Redirecionamento interno seguro (evita "open redirect" para sites de golpe). */
    public static function safeLocalPath(?string $path): ?string
    {
        if (!$path || !str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('#[\r\n]#', $path)) return null;
        return $path;
    }
}
