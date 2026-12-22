<?php
declare(strict_types=1);

final class Auth
{
    private static ?array $user = null;
    private static ?array $clinic = null;

    public static function user(): ?array
    {
        if (self::$user !== null) return self::$user;
        $id = $_SESSION['uid'] ?? null;
        if (!$id) return null;
        self::$user = DB::one('SELECT * FROM users WHERE id = ? AND ativo = 1', [$id]);
        if (!self::$user) unset($_SESSION['uid']);
        return self::$user;
    }

    public static function id(): ?int
    {
        return self::user() ? (int)self::user()['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): ?string
    {
        return self::user()['role'] ?? null;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        unset($_SESSION['2fa_uid'], $_SESSION['2fa_ts']);
        $_SESSION['uid'] = (int)$user['id'];
        $_SESSION['role'] = $user['role'];
        self::$user = null;
        self::$clinic = null;
        DB::update('users', ['last_login_at' => now(), 'last_login_ip' => Security::ip(), 'falhas_login' => 0, 'bloqueado_ate' => null],
            'id = :id', ['id' => $user['id']]);
        Security::audit('login.ok', 'user', (int)$user['id']);
    }

    public static function logout(): void
    {
        if (!empty($_SESSION['uid'])) Security::audit('logout', 'user', (int)$_SESSION['uid']);
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
    }

    /**
     * Confere e-mail e senha. Após 5 erros a conta fica bloqueada por 15 minutos
     * (e o IP também é limitado em Security::throttle). Mensagem sempre genérica.
     * @return array|string  usuário ou código do erro ('invalido' | 'bloqueado')
     */
    public static function attempt(string $email, string $password): array|string
    {
        $u = DB::one('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
        if (!$u) {
            password_verify($password, '$2y$10$Hd2qBqRIG0ZC5kE.uhduxulZBQ9dm6WBGA2CysquN.PHot0hEFgGC'); // tempo constante
            Security::audit('login.falha', null, null, ['email' => mb_substr($email, 0, 120)]);
            return 'invalido';
        }
        if ($u['bloqueado_ate'] && strtotime($u['bloqueado_ate']) > time()) return 'bloqueado';
        if (!password_verify($password, $u['password_hash']) || !(int)$u['ativo']) {
            $f = (int)$u['falhas_login'] + 1;
            DB::update('users', ['falhas_login' => $f, 'bloqueado_ate' => $f >= 5 ? date('Y-m-d H:i:s', time() + 900) : null], 'id = :id', ['id' => $u['id']]);
            Security::audit($f >= 5 ? 'login.conta_bloqueada' : 'login.falha', 'user', (int)$u['id']);
            return $f >= 5 ? 'bloqueado' : 'invalido';
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = :id', ['id' => $u['id']]);
        }
        return $u;
    }

    /** Clínica administrada pelo usuário logado (papel "clinica"). */
    public static function clinic(): ?array
    {
        if (self::$clinic !== null) return self::$clinic;
        if (self::role() !== 'clinica') return null;
        self::$clinic = DB::one('SELECT * FROM clinics WHERE user_id = ?', [self::id()]);
        return self::$clinic;
    }

    public static function requireLogin(): array
    {
        if (!self::check()) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') $_SESSION['intended'] = Security::safeLocalPath($_SERVER['REQUEST_URI'] ?? '/');
            flash('info', 'Entre ou cadastre-se para continuar.');
            redirect('entrar');
        }
        return self::user();
    }

    public static function requireRole(string ...$roles): array
    {
        $u = self::requireLogin();
        if (!in_array($u['role'], $roles, true)) {
            Security::audit('acesso.negado', null, null, ['caminho' => $_SERVER['REQUEST_URI'] ?? '']);
            abort(403, 'Esta área não está disponível para o seu tipo de conta.');
        }
        // Admin sem verificação em duas etapas quando ela é obrigatória: só pode configurar
        if ($u['role'] === 'admin' && setting('admin_2fa_obrigatorio', '0') === '1' && !(int)$u['totp_ativo']) {
            flash('warn', 'Ative a verificação em duas etapas para acessar a administração.');
            redirect('seguranca');
        }
        return $u;
    }

    public static function requireClinic(bool $mustBeActive = false): array
    {
        self::requireRole('clinica');
        $c = self::clinic();
        if (!$c) abort(403, 'Nenhuma clínica vinculada a esta conta.');
        if ($mustBeActive && $c['status'] !== 'ativa') {
            flash('warn', 'Sua clínica ainda está em análise. Assim que for aprovada, esta função é liberada.');
            redirect('painel');
        }
        return $c;
    }
}
