<?php
declare(strict_types=1);

final class Auth
{
    /** Áreas do administrador. Conta sem áreas marcadas (vazio) tem acesso total; o que não está no mapa é só do acesso total. */
    public const AREAS_ADMIN = ['atendimento' => 'Atendimento e orçamentos', 'conteudo' => 'Conteúdo do site e catálogo', 'clinicas' => 'Clínicas parceiras', 'financeiro' => 'Pedidos e financeiro', 'comissoes' => 'Definir comissões'];
    private const MAPA_ADMIN = [
        'atendimento' => 'atendimento', 'orcamentos' => 'atendimento', 'whatsapp' => 'atendimento', 'encaminhamentos' => 'atendimento',
        'catalogo' => 'conteudo', 'procedimentos' => 'conteudo', 'categorias' => 'conteudo', 'especialidades' => 'conteudo', 'banners' => 'conteudo', 'campanhas' => 'conteudo', 'moderacao' => 'conteudo', 'avaliacoes' => 'conteudo', 'clube' => 'conteudo', 'cupons' => 'conteudo',
        'clinicas' => 'clinicas', 'importar' => 'clinicas', 'pedidos' => 'financeiro', 'recebimentos' => 'financeiro', 'conciliacao' => 'financeiro', 'vouchers' => 'financeiro', 'indicadores' => 'financeiro',
        'comissoes' => 'comissoes', 'gerenciar' => 'clinicas', 'sair-da-clinica' => 'livre', '' => 'livre'];

    /** Áreas da equipe da clínica. Responsável acessa tudo; equipe, unidades e recebimento são só dele. */
    public const AREAS_CLINICA = ['pedidos' => 'Pedidos e conversa com o cliente', 'vouchers' => 'Validar vouchers', 'ofertas' => 'Procedimentos, preços e importação', 'campanhas' => 'Campanhas', 'orcamentos' => 'Responder orçamentos', 'financeiro' => 'Financeiro e comissões', 'perfil' => 'Perfil, fotos e avaliações'];
    private const MAPA_CLINICA = ['' => 'livre', 'unidade' => 'livre', 'pedido' => 'pedidos', 'pedidos' => 'pedidos', 'voucher' => 'vouchers', 'validar-voucher' => 'vouchers', 'ofertas' => 'ofertas', 'servicos' => 'ofertas', 'medicos' => 'ofertas', 'importar' => 'ofertas',
        'campanhas' => 'campanhas', 'orcamentos' => 'orcamentos', 'financeiro' => 'financeiro', 'fechamentos' => 'financeiro', 'comissoes' => 'financeiro', 'perfil' => 'perfil', 'fotos' => 'perfil', 'avaliacoes' => 'perfil'];

    private static ?array $user = null;
    private static ?array $clinic = null;
    private static ?array $vinculo = null;
    private static bool $anotou = false;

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

    /** Caminho pedido, sem a pasta de instalação: ['painel', 'ofertas', '12', ...]. */
    private static function caminho(): array
    {
        $base = rtrim((string)parse_url(base_url(), PHP_URL_PATH), '/');
        return explode('/', trim(substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen($base)), '/')) + ['', '', ''];
    }

    /** Unidades (matriz e filiais) em que o usuário trabalha. */
    public static function unidades(): array
    {
        if (self::role() !== 'clinica') return [];
        return DB::all("SELECT c.*, v.papel, v.permissoes FROM clinic_users v JOIN clinics c ON c.id = v.clinic_id WHERE v.user_id = ? AND v.ativo = 1 ORDER BY c.matriz_id IS NOT NULL, c.nome", [self::id()]);
    }

    /** Clínica em uso: a unidade escolhida pela equipe ou, dentro do painel, a que o administrador está gerenciando. */
    public static function clinic(): ?array
    {
        if (self::$clinic !== null) return self::$clinic;
        if (self::role() === 'admin') {
            if (empty($_SESSION['gerenciar']) || self::caminho()[0] !== 'painel' || !self::adminPode('clinicas')) return null;
            self::$vinculo = ['papel' => 'responsavel', 'permissoes' => null];
            return self::$clinic = DB::one('SELECT * FROM clinics WHERE id = ?', [(int)$_SESSION['gerenciar']]);
        }
        $l = self::unidades();
        if (!$l) return null;
        $u = $l[0];
        foreach ($l as $x) if ((int)$x['id'] === (int)($_SESSION['unidade'] ?? 0)) $u = $x;
        self::$vinculo = ['papel' => $u['papel'], 'permissoes' => $u['permissoes']];
        unset($u['papel'], $u['permissoes']);
        return self::$clinic = $u;
    }

    public static function trocarUnidade(int $id): void
    {
        foreach (self::unidades() as $u) if ((int)$u['id'] === $id) { $_SESSION['unidade'] = $id; self::$clinic = null; return; }
        Security::audit('acesso.negado', 'clinic', $id);
        abort(403, 'Você não tem acesso a esta unidade.');
    }

    public static function gerenciando(): bool
    {
        return self::role() === 'admin' && self::clinic() !== null;
    }

    public static function responsavel(): bool
    {
        return self::clinic() !== null && self::$vinculo['papel'] === 'responsavel';
    }

    public static function pode(string $area): bool
    {
        return self::responsavel() || (self::clinic() !== null && in_array($area, explode(',', (string)self::$vinculo['permissoes']), true));
    }

    public static function adminTotal(): bool
    {
        return self::role() === 'admin' && (string)self::user()['admin_permissoes'] === '';
    }

    public static function adminPode(string $area): bool
    {
        return self::adminTotal() || (self::role() === 'admin' && in_array($area, explode(',', (string)self::user()['admin_permissoes']), true));
    }

    /** Aviso para os administradores. */
    /** O menu mostra só o que a conta pode abrir. */
    public static function adminMenu(string $caminho): bool
    {
        $x = self::MAPA_ADMIN[explode('/', trim($caminho, '/'))[1] ?? ''] ?? 'total';
        return $x === 'livre' || self::adminTotal() || self::adminPode($x);
    }

    public static function clinicaMenu(string $caminho): bool
    {
        $x = self::MAPA_CLINICA[explode('/', trim($caminho, '/'))[1] ?? ''] ?? 'responsavel';
        return $x === 'livre' || ($x === 'responsavel' ? self::responsavel() : self::pode($x));
    }

    public static function avisarAdmins(string $texto, string $link, string $tipo): void
    {
        foreach (DB::all("SELECT id FROM users WHERE role = 'admin' AND ativo = 1") as $a) notify((int)$a['id'], null, mb_substr($texto, 0, 250), $link, $tipo);
    }

    private static function negar(string $msg): never
    {
        Security::audit('acesso.negado', null, null, ['caminho' => mb_substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), 0, 190)]);
        abort(403, $msg);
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
        // Administração e clínicas só entram com a verificação em duas etapas. Cliente não precisa.
        if ($u['role'] !== 'cliente' && !(int)$u['totp_ativo']) {
            flash('warn', 'Para proteger os dados, ative a verificação em duas etapas antes de continuar.');
            redirect('seguranca');
        }
        if ($u['role'] === 'admin' && $roles === ['admin']) {
            [$p0, $area] = self::caminho();
            if ($p0 === 'admin') {
                $precisa = self::MAPA_ADMIN[$area] ?? 'total';
                if ($precisa !== 'livre' && !self::adminTotal() && !self::adminPode($precisa)) self::negar('Sua conta não tem acesso a esta área. Peça a um administrador com acesso total.');
            }
        }
        return $u;
    }

    public static function requireClinic(bool $mustBeActive = false): array
    {
        $u = self::requireRole('clinica', 'admin');
        $c = self::clinic();
        if (!$c) $u['role'] === 'admin' ? redirect('admin/clinicas') : abort(403, 'Nenhuma clínica vinculada a esta conta, ou o seu acesso foi desligado.');
        $cam = self::caminho();
        $area = self::MAPA_CLINICA[$cam[1]] ?? 'responsavel';
        if ($cam[0] === 'painel' && $area !== 'livre' && !($area === 'responsavel' ? self::responsavel() : self::pode($area))) self::negar('Seu acesso não inclui esta área. Peça ao responsável pela clínica.');
        if (self::gerenciando() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !self::$anotou) {
            self::$anotou = true;
            // Preço, oferta e campanha em nome da clínica: só com autorização dela
            if (in_array($cam[1], ['ofertas', 'importar', 'campanhas'], true) && !(int)$c['autoriza_admin']) {
                flash('erro', 'A clínica ainda não autorizou a Facilit Saúde a mexer em preços e ofertas. Registre a autorização na ficha da clínica.');
                redirect('admin/clinicas/' . $c['id'] . '#autorizacao');
            }
            Security::audit('gerenciar.' . mb_substr($cam[1] ?: 'inicio', 0, 40), 'clinic', (int)$c['id'], ['caminho' => implode('/', array_filter($cam)), 'campos' => array_slice(array_keys($_POST), 0, 30)]);
        }
        if ($mustBeActive && $c['status'] !== 'ativa') {
            flash('warn', 'Sua clínica ainda está em análise. Assim que for aprovada, esta função é liberada.');
            redirect('painel');
        }
        return $c;
    }
}
