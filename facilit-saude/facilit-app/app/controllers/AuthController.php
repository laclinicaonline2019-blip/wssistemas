<?php
declare(strict_types=1);

final class AuthController
{
    private function home(array $u): never
    {
        $to = Security::safeLocalPath($_SESSION['intended'] ?? null);
        unset($_SESSION['intended']);
        if ($u['role'] === 'admin') redirect('admin');
        if ($u['role'] === 'clinica') redirect('painel');
        $base = (string)parse_url(base_url(), PHP_URL_PATH);
        redirect($to ? base_url() . ($base !== '' && str_starts_with($to, $base) ? substr($to, strlen($base)) : $to) : '/');
    }

    /** ?volta=/oferta/12: página em que a pessoa estava. Só endereço do próprio site. */
    private function volta(): void
    {
        if (is_string($_GET['volta'] ?? null) && ($v = Security::safeLocalPath($_GET['volta']))) $_SESSION['intended'] = $v;
    }

    public function loginForm(): void
    {
        if (Auth::check()) $this->home(Auth::user());
        if (isset($_GET['instalado'])) flash('ok', 'Instalação concluída! Entre com o administrador que você criou e apague o arquivo install.php do servidor.');
        $this->volta();
        view('auth/login', ['title' => 'Entrar', 'hideTopSearch' => true]);
    }

    public function login(): void
    {
        Security::throttle('login', 10, 900, 900);
        $u = Auth::attempt((string)input('email'), (string)($_POST['password'] ?? ''));
        if (!is_array($u)) {
            keep_old();
            flash('erro', $u === 'bloqueado'
                ? 'Por segurança, esta conta ficou bloqueada por 15 minutos após várias senhas erradas.'
                : 'E-mail ou senha incorretos.');
            redirect('entrar');
        }
        if ((int)$u['totp_ativo']) {
            session_regenerate_id(true);
            $_SESSION['2fa_uid'] = (int)$u['id'];
            $_SESSION['2fa_ts'] = time();
            redirect('entrar/verificacao');
        }
        Security::clearHits('login');
        Auth::login($u);
        $this->home($u);
    }

    public function twoFactorForm(): void
    {
        if (empty($_SESSION['2fa_uid']) || time() - (int)($_SESSION['2fa_ts'] ?? 0) > 300) { unset($_SESSION['2fa_uid']); redirect('entrar'); }
        view('auth/two_factor', ['title' => 'Verificação em duas etapas', 'hideTopSearch' => true]);
    }

    public function twoFactor(): void
    {
        Security::throttle('2fa', 6, 600, 900);
        $uid = (int)($_SESSION['2fa_uid'] ?? 0);
        if (!$uid || time() - (int)($_SESSION['2fa_ts'] ?? 0) > 300) { unset($_SESSION['2fa_uid']); flash('erro', 'Tempo esgotado. Entre de novo.'); redirect('entrar'); }
        $u = DB::one('SELECT * FROM users WHERE id = ? AND ativo = 1', [$uid]);
        $cod = (string)input('codigo');
        $ok = $u && (Security::totpUnico($u, (string)decrypt_secret($u['totp_secret']), $cod) || Security::reservaUsar($u, $cod));
        if (!$ok) {
            Security::audit('2fa.falha', 'user', $uid);
            flash('erro', 'Código incorreto. Confira o aplicativo autenticador.');
            redirect('entrar/verificacao');
        }
        Security::clearHits('login');
        Auth::login($u);
        $this->home($u);
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/');
    }

    public function registerForm(): void
    {
        $this->volta();
        if (Auth::check()) $this->home(Auth::user());
        $bairros = array_column(Catalog::bairros(), 'bairro');
        view('auth/register', ['title' => 'Criar conta', 'bairros' => $bairros, 'hideTopSearch' => true]);
    }

    private function validateUser(array &$erros): array
    {
        if (Security::isBot()) {
            Security::audit('cadastro.robo');
            flash('erro', 'Não foi possível concluir o cadastro. Tente de novo.');
            redirect('/');
        }
        Security::throttle('cadastro', 6, 3600, 3600);
        $d = [
            'nome' => mb_substr(trim((string)input('nome')), 0, 150),
            'email' => mb_strtolower(trim((string)input('email'))),
            'telefone' => mb_substr(trim((string)input('telefone')), 0, 20),
            'password' => (string)($_POST['password'] ?? ''),
        ];
        if (mb_strlen($d['nome']) < 5 || !str_contains($d['nome'], ' ')) $erros[] = 'Informe nome e sobrenome.';
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || strlen($d['email']) > 190) $erros[] = 'E-mail inválido.';
        elseif (DB::value('SELECT COUNT(*) FROM users WHERE email = ?', [$d['email']])) $erros[] = 'Já existe uma conta com este e-mail. Use "Entrar".';
        if (Contacts::phoneKey($d['telefone']) === '') $erros[] = 'Informe um celular com DDD.';
        if ($p = Security::passwordProblem($d['password'], [$d['email'], only_digits($d['telefone']), ...explode(' ', $d['nome'])])) $erros[] = $p;
        if (isset($_POST['password_confirmation']) && $_POST['password_confirmation'] !== $d['password']) $erros[] = 'As senhas não conferem.';
        if (empty($_POST['termos'])) $erros[] = 'É preciso aceitar os termos de uso.';
        if (empty($_POST['privacidade'])) $erros[] = 'Confirme que leu a política de privacidade.';
        return $d;
    }

    /** Cadastro curto. CPF só é pedido na hora de pagar, porque a cobrança exige. */
    public function register(): void
    {
        $erros = [];
        $d = $this->validateUser($erros);
        $uf = mb_strtoupper(trim((string)input('uf'))); $cidade = mb_substr(trim((string)input('cidade')), 0, 100);
        if (!in_array($uf, Geo::UFS, true)) $erros[] = 'Escolha o seu estado.';
        if (mb_strlen($cidade) < 2) $erros[] = 'Informe a sua cidade.';
        // Contas em série com o mesmo telefone costumam ser fraude de cupom
        $fim = substr(only_digits($d['telefone']), -8);
        if (!$erros && (int)DB::value("SELECT COUNT(*) FROM users WHERE role = 'cliente' AND RIGHT(REGEXP_REPLACE(telefone, '[^0-9]', ''), 8) = ?", [$fim]) >= 3) {
            Security::audit('cadastro.telefone_repetido');
            $erros[] = 'Este celular já está em outras contas. Entre com uma delas ou fale com a gente.';
        }
        if ($erros) {
            keep_old();
            foreach ($erros as $e) flash('erro', $e);
            redirect('cadastro');
        }
        $id = DB::insert('users', [
            'role' => 'cliente', 'nome' => $d['nome'], 'email' => $d['email'], 'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT),
            'telefone' => $d['telefone'], 'bairro' => mb_substr(trim((string)input('bairro')), 0, 100) ?: null, 'cidade' => $cidade, 'uf' => $uf,
            'ativo' => 1, 'aceite_termos_em' => now(), 'aceita_whatsapp_em' => input('aceita_whatsapp') ? now() : null, 'created_at' => now(),
        ]);
        $u = DB::one('SELECT * FROM users WHERE id = ?', [$id]);
        Auth::login($u);
        self::enviarCodigo($u);
        flash('ok', 'Conta criada! Agora você vê os preços. Mandamos um código para o seu e-mail: confirme quando puder em Minha conta.');
        $this->home(Auth::user());
    }

    /* ---------------- Confirmação do e-mail ---------------- */

    public static function enviarCodigo(array $u): bool
    {
        if (!Security::hit('codigo_email', 4, 3600, 3600, 'u' . $u['id'])) return false;
        $c = random_code(6, '0123456789');
        DB::run('UPDATE contact_codes SET usado_em = ? WHERE user_id = ? AND usado_em IS NULL', [now(), $u['id']]);
        DB::insert('contact_codes', ['user_id' => $u['id'], 'codigo_hash' => password_hash($c, PASSWORD_DEFAULT), 'expira_em' => date('Y-m-d H:i:s', time() + 1800), 'created_at' => now()]);
        return Mailer::send($u['email'], 'Seu código da Facilit Saúde', 'Olá, ' . explode(' ', $u['nome'])[0] . "!\n\nSeu código de confirmação é: " . $c . "\n\nVale por 30 minutos. Digite em " . url('confirmar-contato') . ". Se não foi você, ignore.");
    }

    public function confirmForm(): void
    {
        $u = Auth::requireLogin();
        $this->volta();
        if ($u['email_verificado_em']) $this->home($u);
        view('auth/confirm', ['u' => $u, 'title' => 'Confirmar e-mail', 'hideTopSearch' => true]);
    }

    public function confirm(): void
    {
        $u = Auth::requireLogin();
        if (input('acao') === 'reenviar') {
            flash(self::enviarCodigo($u) ? 'ok' : 'warn', 'Se o endereço estiver certo, o código chega em instantes. Confira também o spam. Para pedir de novo, espere um pouco.');
            redirect('confirmar-contato');
        }
        Security::throttle('confirmar', 12, 900, 900);
        $c = DB::one('SELECT * FROM contact_codes WHERE user_id = ? AND usado_em IS NULL AND expira_em > ? AND tentativas < 5 ORDER BY id DESC LIMIT 1', [$u['id'], now()]);
        if ($c) DB::run('UPDATE contact_codes SET tentativas = tentativas + 1 WHERE id = ?', [$c['id']]);
        if (!$c || !password_verify(only_digits((string)input('codigo')), $c['codigo_hash'])) { flash('erro', 'Código errado ou vencido. Peça outro.'); redirect('confirmar-contato'); }
        DB::update('contact_codes', ['usado_em' => now()], 'id = :id', ['id' => $c['id']]);
        DB::update('users', ['email_verificado_em' => now()], 'id = :id', ['id' => $u['id']]);
        Security::audit('email.confirmado', 'user', (int)$u['id']);
        flash('ok', 'E-mail confirmado. Obrigado!');
        $this->home($u);
    }

    /** CPF informado na hora de pagar: válido e de uma conta só. @return array usuário atualizado */
    public static function gravarCpf(array $u, string $cpf): array
    {
        $cpf = only_digits($cpf);
        if (!valid_cpf($cpf)) throw new RuntimeException('Informe um CPF válido para emitir a cobrança.');
        if (DB::value('SELECT COUNT(*) FROM users WHERE cpf = ? AND id <> ?', [self::fmtCpf($cpf), $u['id']])) {
            Security::audit('cpf.repetido', 'user', (int)$u['id']);
            throw new RuntimeException('Este CPF já está em outra conta. Entre com ela ou fale com a nossa equipe.');
        }
        DB::update('users', ['cpf' => self::fmtCpf($cpf)], 'id = :id', ['id' => $u['id']]);
        return DB::one('SELECT * FROM users WHERE id = ?', [$u['id']]);
    }

    /** O administrador pode exigir e-mail confirmado antes da compra. */
    public static function exigirContato(array $u, string $volta): void
    {
        if (setting('exigir_email_confirmado', '0') !== '1' || $u['email_verificado_em']) return;
        flash('info', 'Antes de comprar, confirme o seu e-mail com o código que enviamos.');
        redirect('confirmar-contato?volta=' . rawurlencode((string)parse_url(url($volta), PHP_URL_PATH)));
    }

    public static function fmtCpf(string $d): string
    {
        return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $d);
    }

    public static function fmtCnpj(string $d): string
    {
        return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $d);
    }

    public function clinicForm(): void
    {
        if (Auth::role() === 'clinica') redirect('painel');
        view('auth/clinic_register', ['title' => 'Associar minha clínica', 'hideTopSearch' => true,
            'cats' => Catalog::categories()]);
    }

    public function clinicRegister(): void
    {
        $erros = [];
        $d = $this->validateUser($erros);
        $in = $_POST;
        foreach (['clinica_nome' => 'nome', 'clinica_telefone' => 'telefone', 'clinica_email' => 'email'] as $k => $v) $in[$v] = input($k);
        $in['email'] = $in['email'] ?: $d['email'];
        $c = Clinicas::ler($in, $erros);
        $servicos = array_filter((array)($_POST['servicos'] ?? []), 'is_numeric');
        $novos = trim((string)input('novos_servicos'));
        if (!$servicos && $novos === '') $erros[] = 'Marque os serviços que a clínica oferece (ou digite um serviço novo).';
        if ($erros) {
            keep_old();
            foreach ($erros as $e) flash('erro', $e);
            redirect('associar-clinica');
        }
        $cid = DB::tx(function () use ($d, $c, $servicos, $novos) {
            $uid = DB::insert('users', ['role' => 'clinica', 'nome' => $d['nome'], 'email' => $d['email'], 'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT), 'telefone' => $d['telefone'], 'ativo' => 1, 'aceite_termos_em' => now(), 'created_at' => now()]);
            $cid = Clinicas::criar($c, $uid, 'pendente');
            Catalog::saveClinicServices($cid, $servicos, $novos);
            Auth::login(DB::one('SELECT * FROM users WHERE id = ?', [$uid]));
            return $cid;
        });
        Geo::clinica($cid);
        Auth::avisarAdmins('Nova clínica aguardando aprovação: ' . $c['nome'], 'admin/clinicas/' . $cid, 'conta');
        flash('ok', 'Cadastro enviado! Primeiro ative a verificação em duas etapas. Depois configure o recebimento e cadastre seus procedimentos enquanto analisamos.');
        redirect('painel');
    }

    /* ---------------- Recuperação de senha ---------------- */

    public function forgotForm(): void
    {
        view('auth/forgot', ['title' => 'Esqueci minha senha', 'hideTopSearch' => true]);
    }

    public function forgot(): void
    {
        Security::throttle('esqueci', 5, 3600, 3600);
        $email = mb_strtolower(trim((string)input('email')));
        $u = filter_var($email, FILTER_VALIDATE_EMAIL) ? DB::one('SELECT * FROM users WHERE email = ? AND ativo = 1', [$email]) : null;
        if ($u && Security::hit('esqueci_conta', 3, 3600, 3600, 'u' . $u['id'])) {
            $token = bin2hex(random_bytes(32));
            DB::run('UPDATE password_resets SET usado_em = ? WHERE user_id = ? AND usado_em IS NULL', [now(), $u['id']]);
            DB::insert('password_resets', ['user_id' => $u['id'], 'token_hash' => hash('sha256', $token),
                'expira_em' => date('Y-m-d H:i:s', time() + 3600), 'ip' => Security::ip(), 'created_at' => now()]);
            Mailer::send($u['email'], 'Redefinir sua senha — Facilit Saúde',
                "Olá, " . explode(' ', $u['nome'])[0] . "!\n\nRecebemos um pedido para redefinir a senha da sua conta na Facilit Saúde.\n"
                . "Para criar uma nova senha, abra o link abaixo (vale por 1 hora):\n\n" . url('redefinir-senha/' . $token)
                . "\n\nSe não foi você, ignore este e-mail: sua senha continua a mesma.\n\nEquipe Facilit Saúde");
            Security::audit('senha.pedido_reset', 'user', (int)$u['id']);
        }
        // Mesma resposta exista ou não a conta (não revela quais e-mails estão cadastrados)
        flash('ok', 'Se este e-mail tiver cadastro, enviamos um link para criar uma nova senha. Confira também a caixa de spam.');
        redirect('entrar');
    }

    private function validToken(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) return null;
        return DB::one('SELECT r.*, u.email, u.nome, u.cpf, u.email_verificado_em FROM password_resets r JOIN users u ON u.id = r.user_id
                        WHERE r.token_hash = ? AND r.usado_em IS NULL AND r.expira_em > ?', [hash('sha256', $token), now()]);
    }

    public function resetForm(string $token): void
    {
        if (!$this->validToken($token)) { flash('erro', 'Este link expirou ou já foi usado. Peça um novo.'); redirect('esqueci-senha'); }
        view('auth/reset', ['token' => $token, 'title' => 'Nova senha', 'hideTopSearch' => true]);
    }

    public function reset(string $token): void
    {
        Security::throttle('reset', 10, 900);
        $r = $this->validToken($token);
        if (!$r) { flash('erro', 'Este link expirou ou já foi usado. Peça um novo.'); redirect('esqueci-senha'); }
        $nova = (string)($_POST['password'] ?? '');
        if ($p = Security::passwordProblem($nova, [$r['email'], $r['cpf'], ...explode(' ', $r['nome'])])) { flash('erro', $p); redirect('redefinir-senha/' . $token); }
        if ($nova !== ($_POST['password_confirmation'] ?? '')) { flash('erro', 'As senhas não conferem.'); redirect('redefinir-senha/' . $token); }
        DB::update('users', ['password_hash' => password_hash($nova, PASSWORD_DEFAULT), 'senha_alterada_em' => now(), 'falhas_login' => 0, 'bloqueado_ate' => null, 'email_verificado_em' => $r['email_verificado_em'] ?: now()],
            'id = :id', ['id' => $r['user_id']]);
        DB::update('password_resets', ['usado_em' => now()], 'id = :id', ['id' => $r['id']]);
        Security::audit('senha.redefinida', 'user', (int)$r['user_id']);
        flash('ok', 'Senha alterada. Entre com a nova senha.');
        redirect('entrar');
    }
}
