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

    public function loginForm(): void
    {
        if (Auth::check()) $this->home(Auth::user());
        if (isset($_GET['instalado'])) flash('ok', 'Instalação concluída! Entre com o administrador que você criou e apague o arquivo install.php do servidor.');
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
        if (!$u || !Security::totpVerify((string)decrypt_secret($u['totp_secret']), (string)input('codigo'))) {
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
        if (Auth::check()) redirect('/');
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
            'nome' => trim((string)input('nome')),
            'email' => mb_strtolower(trim((string)input('email'))),
            'cpf' => only_digits((string)input('cpf')),
            'telefone' => trim((string)input('telefone')),
            'password' => (string)($_POST['password'] ?? ''),
        ];
        if (mb_strlen($d['nome']) < 5 || !str_contains($d['nome'], ' ')) $erros[] = 'Informe nome e sobrenome.';
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail inválido.';
        elseif (DB::value('SELECT COUNT(*) FROM users WHERE email = ?', [$d['email']])) $erros[] = 'Já existe uma conta com este e-mail. Use "Entrar".';
        if (strlen(only_digits($d['telefone'])) < 10) $erros[] = 'Informe um celular com DDD.';
        if ($p = Security::passwordProblem($d['password'], [$d['email'], $d['cpf'], ...explode(' ', $d['nome'])])) $erros[] = $p;
        if (($_POST['password_confirmation'] ?? '') !== $d['password']) $erros[] = 'As senhas não conferem.';
        if (empty($_POST['termos'])) $erros[] = 'É preciso aceitar os termos de uso.';
        return $d;
    }

    public function register(): void
    {
        $erros = [];
        $d = $this->validateUser($erros);
        if (!valid_cpf($d['cpf'])) $erros[] = 'CPF inválido. Ele é usado para emitir a cobrança.';
        elseif (DB::value('SELECT COUNT(*) FROM users WHERE cpf = ?', [self::fmtCpf($d['cpf'])])) $erros[] = 'Este CPF já tem cadastro.';
        $bairro = trim((string)input('bairro'));
        if ($bairro === '') $erros[] = 'Informe o seu bairro para sugerirmos as clínicas mais perto.';
        if ($erros) {
            keep_old();
            foreach ($erros as $e) flash('erro', $e);
            redirect('cadastro');
        }
        $id = DB::insert('users', [
            'role' => 'cliente', 'nome' => $d['nome'], 'email' => $d['email'], 'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT),
            'cpf' => self::fmtCpf($d['cpf']), 'telefone' => $d['telefone'], 'nascimento' => input('nascimento') ?: null,
            'bairro' => $bairro, 'cidade' => trim((string)input('cidade')) ?: setting('cidade_padrao', 'Fortaleza'),
            'uf' => mb_strtoupper(trim((string)input('uf')) ?: setting('uf_padrao', 'CE')),
            'ativo' => 1, 'aceite_termos_em' => now(), 'aceita_whatsapp_em' => input('aceita_whatsapp') ? now() : null, 'created_at' => now(),
        ]);
        Auth::login(DB::one('SELECT * FROM users WHERE id = ?', [$id]));
        flash('ok', 'Conta criada! Agora você vê os preços com desconto.');
        $this->home(Auth::user());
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
            'cats' => Catalog::categories(), 'comissao' => (float)setting('comissao_padrao', 15)]);
    }

    public function clinicRegister(): void
    {
        $erros = [];
        $d = $this->validateUser($erros);
        $cnpj = only_digits((string)input('cnpj'));
        $c = [
            'nome' => trim((string)input('clinica_nome')), 'razao_social' => trim((string)input('razao_social')),
            'responsavel_tecnico' => trim((string)input('responsavel_tecnico')), 'registro_conselho' => trim((string)input('registro_conselho')),
            'telefone' => trim((string)input('clinica_telefone')), 'whatsapp' => trim((string)input('whatsapp')),
            'email' => mb_strtolower(trim((string)input('clinica_email'))) ?: $d['email'],
            'cep' => trim((string)input('cep')), 'endereco' => trim((string)input('endereco')), 'numero' => trim((string)input('numero')),
            'complemento' => trim((string)input('complemento')), 'bairro' => trim((string)input('bairro')),
            'cidade' => trim((string)input('cidade')), 'uf' => mb_strtoupper(trim((string)input('uf'))),
        ];
        if (mb_strlen($c['nome']) < 3) $erros[] = 'Informe o nome da clínica.';
        try { Contatos::exigir(['Nome da clínica' => $c['nome'], 'Complemento' => $c['complemento']]); } catch (RuntimeException $e) { $erros[] = $e->getMessage(); }
        if (!valid_cnpj($cnpj)) $erros[] = 'CNPJ inválido.';
        elseif (DB::value('SELECT COUNT(*) FROM clinics WHERE cnpj = ?', [self::fmtCnpj($cnpj)])) $erros[] = 'Este CNPJ já está associado.';
        foreach (['endereco' => 'endereço', 'bairro' => 'bairro', 'cidade' => 'cidade', 'uf' => 'UF', 'responsavel_tecnico' => 'responsável técnico'] as $k => $n) {
            if ($c[$k] === '') $erros[] = "Informe o $n.";
        }
        $servicos = array_filter((array)($_POST['servicos'] ?? []), 'is_numeric');
        $novos = trim((string)input('novos_servicos'));
        if (!$servicos && $novos === '') $erros[] = 'Marque os serviços que a clínica oferece (ou digite um serviço novo).';
        if (empty($c['numero'])) $erros[] = 'Informe o número do endereço (use S/N se não houver).';
        if ($erros) {
            keep_old();
            foreach ($erros as $e) flash('erro', $e);
            redirect('associar-clinica');
        }
        DB::tx(function () use ($d, $c, $cnpj, $servicos, $novos) {
            $uid = DB::insert('users', [
                'role' => 'clinica', 'nome' => $d['nome'], 'email' => $d['email'], 'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT),
                'telefone' => $d['telefone'], 'ativo' => 1, 'aceite_termos_em' => now(), 'created_at' => now(),
            ]);
            $slug = slugify($c['nome'] . ' ' . $c['bairro']);
            $base = $slug; $i = 2;
            while (DB::value('SELECT COUNT(*) FROM clinics WHERE slug = ?', [$slug])) $slug = $base . '-' . $i++;
            $cid = DB::insert('clinics', $c + [
                'user_id' => $uid, 'cnpj' => self::fmtCnpj($cnpj), 'slug' => $slug, 'status' => 'pendente', 'created_at' => now(),
            ]);
            Catalog::saveClinicServices($cid, $servicos, $novos);
            Auth::login(DB::one('SELECT * FROM users WHERE id = ?', [$uid]));
        });
        flash('ok', 'Cadastro enviado! Enquanto analisamos, configure o recebimento e cadastre seus procedimentos.');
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
        return DB::one('SELECT r.*, u.email, u.nome, u.cpf FROM password_resets r JOIN users u ON u.id = r.user_id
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
        DB::update('users', ['password_hash' => password_hash($nova, PASSWORD_DEFAULT), 'senha_alterada_em' => now(), 'falhas_login' => 0, 'bloqueado_ate' => null],
            'id = :id', ['id' => $r['user_id']]);
        DB::update('password_resets', ['usado_em' => now()], 'id = :id', ['id' => $r['id']]);
        Security::audit('senha.redefinida', 'user', (int)$r['user_id']);
        flash('ok', 'Senha alterada. Entre com a nova senha.');
        redirect('entrar');
    }
}
