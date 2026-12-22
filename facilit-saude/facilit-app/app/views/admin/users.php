<div class="cab-pag"><div><h1>Usuários</h1></div>
  <form style="display:flex;gap:8px"><input name="q" value="<?= e($q) ?>" placeholder="Nome, e-mail ou CPF" aria-label="Buscar">
    <select name="role" style="width:auto" aria-label="Tipo"><option value="">Todos</option><?php foreach (['cliente' => 'Pacientes', 'clinica' => 'Clínicas', 'admin' => 'Admins'] as $k => $v): ?><option value="<?= $k ?>" <?= $role === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm">Filtrar</button></form></div>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Nome</th><th>E-mail</th><th>Tipo</th><th>Último acesso</th><th>Segurança</th><th></th></tr></thead><tbody>
  <?php foreach ($list as $u): ?><tr style="<?= $u['ativo'] ? '' : 'opacity:.55' ?>"><td><?= e($u['nome']) ?></td><td><?= e($u['email']) ?></td><td><?= e($u['role']) ?></td>
    <td class="small"><?= date_br($u['last_login_at']) ?><br><span class="muted"><?= e($u['last_login_ip']) ?></span></td>
    <td class="small"><?= (int)$u['totp_ativo'] ? '<span class="st st-ok">2 etapas</span>' : '' ?><?= $u['bloqueado_ate'] && strtotime($u['bloqueado_ate']) > time() ? ' <span class="st st-bad">bloqueado</span>' : '' ?></td>
    <td style="white-space:nowrap"><?php if ((int)$u['id'] !== Auth::id()): ?>
      <form method="post" action="<?= url('admin/usuarios/' . $u['id']) ?>" style="display:inline" data-confirm="Confirmar?"><?= csrf_field() ?><button class="btn btn-linha btn-sm" name="acao" value="alternar"><?= $u['ativo'] ? 'Bloquear' : 'Liberar' ?></button></form>
      <form method="post" action="<?= url('admin/usuarios/' . $u['id']) ?>" style="display:inline" data-confirm="Gerar uma senha temporária para este usuário?"><?= csrf_field() ?><button class="btn btn-linha btn-sm" name="acao" value="senha">Nova senha</button></form>
      <?php if ((int)$u['totp_ativo']): ?><form method="post" action="<?= url('admin/usuarios/' . $u['id']) ?>" style="display:inline" data-confirm="Remover a verificação em duas etapas (celular perdido)?"><?= csrf_field() ?><button class="btn btn-linha btn-sm" name="acao" value="2fa">Zerar 2 etapas</button></form><?php endif; ?>
    <?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
