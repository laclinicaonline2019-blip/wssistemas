<?php
declare(strict_types=1);

/** Segurança da conta: senha e verificação em duas etapas (qualquer tipo de conta). */
final class SecurityController
{
    private function layout(array $u): ?string
    {
        return $u['role'] === 'admin' || ($u['role'] === 'clinica' && Auth::clinic()) ? 'panel' : 'main';
    }

    public function index(): void
    {
        $u = Auth::requireLogin();
        if (empty($_SESSION['totp_novo']) && !(int)$u['totp_ativo']) $_SESSION['totp_novo'] = Security::totpSecret();
        $acessos = DB::all("SELECT acao, ip, user_agent, created_at FROM audit_log WHERE user_id = ? AND acao IN ('login.ok','login.falha','login.conta_bloqueada','2fa.falha','senha.alterada','2fa.ativado','2fa.desativado') ORDER BY id DESC LIMIT 15", [$u['id']]);
        view('auth/security', ['u' => $u, 'secret' => $_SESSION['totp_novo'] ?? null, 'reserva' => $_SESSION['totp_reserva'] ?? null, 'restam' => count(json_decode((string)$u['totp_reserva'], true) ?: []), 'acessos' => $acessos, 'title' => 'Segurança da conta'], $this->layout($u));
        unset($_SESSION['totp_reserva']);
    }

    public function backupCodes(): void
    {
        $u = Auth::requireLogin();
        Security::throttle('2fa_reserva', 6, 900);
        if (!(int)$u['totp_ativo'] || !password_verify((string)($_POST['senha'] ?? ''), $u['password_hash'])) { flash('erro', 'Senha incorreta.'); redirect('seguranca'); }
        $_SESSION['totp_reserva'] = Security::reservaCriar((int)$u['id']);
        Security::audit('2fa.reserva_nova', 'user', (int)$u['id']);
        flash('ok', 'Códigos novos criados. Os antigos não valem mais.');
        redirect('seguranca');
    }

    public function password(): void
    {
        $u = Auth::requireLogin();
        Security::throttle('troca_senha', 8, 900);
        if (!password_verify((string)($_POST['senha_atual'] ?? ''), $u['password_hash'])) { flash('erro', 'Senha atual incorreta.'); redirect('seguranca'); }
        $nova = (string)($_POST['nova_senha'] ?? '');
        if ($p = Security::passwordProblem($nova, [$u['email'], $u['cpf'], ...explode(' ', $u['nome'])])) { flash('erro', $p); redirect('seguranca'); }
        if ($nova !== ($_POST['nova_senha2'] ?? '')) { flash('erro', 'As senhas novas não conferem.'); redirect('seguranca'); }
        DB::update('users', ['password_hash' => password_hash($nova, PASSWORD_DEFAULT), 'senha_alterada_em' => now()], 'id = :id', ['id' => $u['id']]);
        Security::audit('senha.alterada', 'user', (int)$u['id']);
        session_regenerate_id(true);
        flash('ok', 'Senha alterada.');
        redirect('seguranca');
    }

    public function enable2fa(): void
    {
        $u = Auth::requireLogin();
        Security::throttle('2fa_setup', 8, 900);
        $secret = (string)($_SESSION['totp_novo'] ?? '');
        if ($secret === '' || !Security::totpUnico($u, $secret, (string)input('codigo'))) {
            flash('erro', 'Código não confere. Confira se o horário do celular está automático e tente de novo.');
            redirect('seguranca');
        }
        DB::update('users', ['totp_secret' => encrypt_secret($secret), 'totp_ativo' => 1], 'id = :id', ['id' => $u['id']]);
        unset($_SESSION['totp_novo']);
        $_SESSION['totp_reserva'] = Security::reservaCriar((int)$u['id']);
        Security::audit('2fa.ativado', 'user', (int)$u['id']);
        flash('ok', 'Verificação em duas etapas ativada. A partir de agora o código do aplicativo será pedido no login.');
        redirect('seguranca');
    }

    public function disable2fa(): void
    {
        $u = Auth::requireLogin();
        if (!password_verify((string)($_POST['senha'] ?? ''), $u['password_hash'])) { flash('erro', 'Senha incorreta.'); redirect('seguranca'); }
        DB::update('users', ['totp_secret' => null, 'totp_ativo' => 0, 'totp_reserva' => null], 'id = :id', ['id' => $u['id']]);
        Security::audit('2fa.desativado', 'user', (int)$u['id']);
        flash('ok', $u['role'] === 'cliente' ? 'Verificação em duas etapas desativada.' : 'Ligue agora a verificação no aparelho novo. Sem ela a sua conta não entra nas áreas de trabalho.');
        redirect('seguranca');
    }
}
