<?php
declare(strict_types=1);

/** Cadastro de clínicas e filiais, e acesso da equipe. Usado pelo administrador, pelo auto-cadastro e pelo painel. */
final class Clinicas
{
    private const CAMPOS = ['nome' => 150, 'razao_social' => 190, 'descricao' => 1500, 'responsavel_tecnico' => 150, 'registro_conselho' => 60, 'telefone' => 20, 'whatsapp' => 20, 'email' => 190, 'cep' => 9, 'endereco' => 190, 'numero' => 20, 'complemento' => 100, 'bairro' => 100, 'cidade' => 100, 'uf' => 2, 'horario' => 1000];

    /** @return array campos prontos para gravar; os problemas vão para $erros */
    public static function ler(array $in, array &$erros, ?array $atual = null, ?array $matriz = null): array
    {
        $d = [];
        foreach (self::CAMPOS as $k => $n) $d[$k] = mb_substr(trim((string)($in[$k] ?? '')), 0, $n) ?: null;
        $d['uf'] = mb_strtoupper((string)$d['uf']);
        $d['email'] = $d['email'] ? mb_strtolower($d['email']) : null;
        if (mb_strlen((string)$d['nome']) < 3) $erros[] = 'Informe o nome da clínica.';
        foreach (['endereco' => 'o endereço', 'numero' => 'o número (use S/N se não houver)', 'bairro' => 'o bairro', 'cidade' => 'a cidade', 'responsavel_tecnico' => 'o responsável técnico'] as $k => $n) if (!$d[$k]) $erros[] = "Informe $n.";
        if (!in_array($d['uf'], Geo::UFS, true)) $erros[] = 'Informe a UF. Ex.: CE.';
        if ($d['email'] && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail da clínica inválido.';
        try { Contatos::exigir(['Nome da clínica' => $d['nome'], 'Sobre a clínica' => $d['descricao'], 'Horário' => $d['horario'], 'Complemento' => $d['complemento'], 'Responsável técnico' => $d['responsavel_tecnico'], 'Endereço' => $d['endereco'], 'Bairro' => $d['bairro']]); } catch (RuntimeException $e) { $erros[] = $e->getMessage(); }
        if (isset($in['h'])) try { $d['horarios'] = Geo::horarios((array)$in['h']); } catch (RuntimeException $e) { $erros[] = $e->getMessage(); }
        if (!$atual) {
            $n = only_digits((string)($in['cnpj'] ?? ''));
            if (!valid_cnpj($n)) $erros[] = 'CNPJ inválido.';
            else {
                $d['cnpj'] = AuthController::fmtCnpj($n);
                // A filial pode usar o CNPJ da própria matriz; fora isso, cada CNPJ entra uma vez
                foreach (DB::all('SELECT id, matriz_id FROM clinics WHERE cnpj = ?', [$d['cnpj']]) as $x) if (!$matriz || ((int)$x['id'] !== (int)$matriz['id'] && (int)$x['matriz_id'] !== (int)$matriz['id'])) { $erros[] = 'Este CNPJ já está associado.'; break; }
            }
        }
        return $d;
    }

    public static function slug(string $nome, string $bairro): string
    {
        $b = $s = mb_substr(slugify($nome . ' ' . $bairro), 0, 160);
        for ($i = 2; DB::value('SELECT COUNT(*) FROM clinics WHERE slug = ?', [$s]); $i++) $s = "$b-$i";
        return $s;
    }

    /** Cria a clínica ou a filial. Os responsáveis da matriz já entram na filial. */
    public static function criar(array $d, int $userId, string $status, ?array $matriz = null, bool $mesmaConta = false): int
    {
        return DB::tx(function () use ($d, $userId, $status, $matriz, $mesmaConta) {
            $x = ['user_id' => $matriz ? $matriz['user_id'] : $userId, 'matriz_id' => $matriz['id'] ?? null, 'slug' => self::slug((string)$d['nome'], (string)$d['bairro']), 'status' => $status, 'aprovada_em' => $status === 'ativa' ? now() : null,
                'cadastrada_por' => Auth::role() === 'admin' ? Auth::id() : null, 'created_at' => now()];
            if ($matriz && $mesmaConta) $x += ['gateway' => $matriz['gateway'], 'asaas_wallet_id' => $matriz['asaas_wallet_id'], 'cielo_subordinate_id' => $matriz['cielo_subordinate_id']];
            $id = DB::insert('clinics', $d + $x);
            foreach ($matriz ? array_column(DB::all("SELECT user_id FROM clinic_users WHERE clinic_id = ? AND papel = 'responsavel' AND ativo = 1", [$matriz['id']]), 'user_id') : [] as $u) self::vincular($id, (int)$u, 'responsavel', []);
            if (!$matriz) self::vincular($id, $userId, 'responsavel', []);
            Security::audit($matriz ? 'filial.criar' : 'clinica.criar', 'clinic', $id, ['matriz' => $matriz['id'] ?? null, 'status' => $status]);
            return $id;
        });
    }

    public static function vincular(int $clinicId, int $userId, string $papel, array $areas, bool $ativo = true): void
    {
        $d = ['papel' => $papel === 'responsavel' ? 'responsavel' : 'funcionario', 'permissoes' => $papel === 'responsavel' ? null : implode(',', array_intersect(array_keys(Auth::AREAS_CLINICA), $areas)), 'ativo' => $ativo ? 1 : 0];
        if ($id = DB::value('SELECT id FROM clinic_users WHERE clinic_id = ? AND user_id = ?', [$clinicId, $userId])) DB::update('clinic_users', $d, 'id = :id', ['id' => $id]);
        else DB::insert('clinic_users', $d + ['clinic_id' => $clinicId, 'user_id' => $userId, 'created_at' => now()]);
    }

    public static function equipe(int $clinicId): array
    {
        return DB::all('SELECT v.*, u.nome, u.email, u.telefone, u.totp_ativo, u.last_login_at, u.ativo AS conta_ativa FROM clinic_users v JOIN users u ON u.id = v.user_id WHERE v.clinic_id = ? ORDER BY v.ativo DESC, v.papel DESC, u.nome', [$clinicId]);
    }

    /**
     * Cria o acesso de uma pessoa e devolve o link para ela escolher a própria senha. Ninguém mais fica sabendo a senha.
     * @return array{user_id:int, link:?string}
     */
    public static function convidar(array $clinicas, string $nome, string $email, string $telefone, string $papel, array $areas): array
    {
        $email = mb_strtolower(trim($email)); $nome = trim($nome);
        if (mb_strlen($nome) < 5 || !str_contains($nome, ' ')) throw new RuntimeException('Informe nome e sobrenome da pessoa.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('E-mail da pessoa inválido.');
        if ($papel !== 'responsavel' && !array_intersect(array_keys(Auth::AREAS_CLINICA), $areas)) throw new RuntimeException('Marque pelo menos uma área para o funcionário.');
        $u = DB::one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($u && ($u['role'] !== 'clinica' || !(int)$u['ativo'])) throw new RuntimeException('Este e-mail não pode ser usado aqui. Use um e-mail de trabalho que ainda não tenha conta de cliente.');
        return DB::tx(function () use ($u, $clinicas, $nome, $email, $telefone, $papel, $areas) {
            $uid = $u ? (int)$u['id'] : DB::insert('users', ['role' => 'clinica', 'nome' => mb_substr($nome, 0, 150), 'email' => $email, 'telefone' => mb_substr(trim($telefone), 0, 20) ?: null, 'password_hash' => password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT), 'ativo' => 1, 'created_at' => now()]);
            foreach ($clinicas as $cid) {
                self::vincular((int)$cid, $uid, $papel, $areas);
                Security::audit('equipe.vincular', 'clinic', (int)$cid, ['usuario' => $uid, 'papel' => $papel, 'areas' => $areas]);
            }
            return ['user_id' => $uid, 'link' => $u && $u['last_login_at'] ? null : self::convite($uid)];
        });
    }

    /** Link de primeiro acesso, válido por 7 dias. */
    public static function convite(int $userId): string
    {
        $u = DB::one('SELECT * FROM users WHERE id = ?', [$userId]);
        $t = bin2hex(random_bytes(32));
        DB::run('UPDATE password_resets SET usado_em = ? WHERE user_id = ? AND usado_em IS NULL', [now(), $userId]);
        DB::insert('password_resets', ['user_id' => $userId, 'token_hash' => hash('sha256', $t), 'expira_em' => date('Y-m-d H:i:s', time() + 7 * 86400), 'ip' => Security::ip(), 'created_at' => now()]);
        $link = url('redefinir-senha/' . $t);
        Mailer::send($u['email'], 'Seu acesso à Facilit Saúde', 'Olá, ' . explode(' ', $u['nome'])[0] . "!\n\nVocê recebeu acesso ao painel da Facilit Saúde. Abra o link para criar a sua senha (vale por 7 dias):\n\n" . $link . "\n\nNo primeiro acesso pedimos a verificação em duas etapas, com um aplicativo autenticador no celular.");
        return $link;
    }

    /** Um responsável precisa sobrar em cada unidade. */
    public static function mudarAcesso(int $clinicId, int $userId, string $papel, array $areas, bool $ativo): void
    {
        $v = DB::one('SELECT * FROM clinic_users WHERE clinic_id = ? AND user_id = ?', [$clinicId, $userId]);
        if (!$v) throw new RuntimeException('Esta pessoa não é da equipe.');
        if ($v['papel'] === 'responsavel' && (int)$v['ativo'] && ($papel !== 'responsavel' || !$ativo) && (int)DB::value("SELECT COUNT(*) FROM clinic_users WHERE clinic_id = ? AND papel = 'responsavel' AND ativo = 1", [$clinicId]) < 2) throw new RuntimeException('A unidade precisa de pelo menos um responsável.');
        self::vincular($clinicId, $userId, $papel, $areas, $ativo);
        Security::audit('equipe.alterar', 'clinic', $clinicId, ['usuario' => $userId, 'papel' => $papel, 'areas' => $areas, 'ativo' => $ativo]);
    }
}
