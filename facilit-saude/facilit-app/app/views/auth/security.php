<?php $panel = in_array($u['role'], ['admin', 'clinica'], true); ?>
<div class="<?= $panel ? '' : 'wrap' ?>" style="<?= $panel ? '' : 'padding:28px 0 56px;' ?>max-width:900px">
  <h1>Segurança da conta</h1>
  <?php if ($reserva): ?><div class="caixa" style="border-color:#f3dc9c;background:var(--ambar-claro)"><h2>Guarde estes códigos de reserva</h2><p>Cada um entra uma vez, se você perder o celular. Eles não aparecem de novo.</p><p class="reserva" id="cod-res"><?= e(implode('   ', $reserva)) ?></p><button type="button" class="btn btn-linha btn-sm" data-copy="cod-res">Copiar</button> <button type="button" class="btn btn-linha btn-sm" data-print>Imprimir</button><?php if ($panel): ?> <a class="btn btn-sm" href="<?= url($u['role'] === 'admin' ? 'admin' : 'painel') ?>">Já guardei, abrir o painel</a><?php endif; ?></div><?php endif; ?>
  <div class="grid-2" style="gap:16px;align-items:start">
    <div class="caixa">
      <h2>Verificação em duas etapas</h2>
      <?php if ((int)$u['totp_ativo']): ?>
        <p><span class="st st-ok">Ativada</span></p>
        <p class="small muted">No login pedimos o código de 6 dígitos do seu aplicativo autenticador. Mesmo que alguém descubra sua senha, não entra sem o celular.</p>
        <p class="small">Códigos de reserva: <strong><?= (int)$restam ?></strong> de 8 disponíveis.</p>
        <form method="post" action="<?= url('seguranca/2fa/reserva') ?>" style="margin-bottom:16px"><?= csrf_field() ?><div class="campo"><label for="sr">Sua senha, para gerar códigos novos</label><input id="sr" type="password" name="senha" required autocomplete="current-password"></div><button class="btn btn-linha btn-sm">Gerar códigos de reserva</button></form>
        <form method="post" action="<?= url('seguranca/2fa/desativar') ?>" data-confirm="<?= $panel ? 'Trocar de celular? Você vai configurar a verificação de novo agora, porque ela é obrigatória.' : 'Desativar a verificação em duas etapas?' ?>">
          <?= csrf_field() ?><div class="campo"><label for="sd">Sua senha</label><input id="sd" type="password" name="senha" required autocomplete="current-password"></div>
          <button class="btn btn-perigo btn-sm"><?= $panel ? 'Trocar de celular' : 'Desativar' ?></button></form>
      <?php else: ?>
        <p class="small muted">Proteja a conta com um código que muda a cada 30 segundos. <?= $panel ? '<strong>É obrigatório para a sua conta de trabalho</strong>: o painel abre depois que você ativar.' : 'É opcional para clientes.' ?></p>
        <ol class="passos small">
          <li>Instale o Google Authenticator, Microsoft Authenticator ou Authy no celular.</li>
          <li>No aplicativo, toque em adicionar e aponte a câmera para o código abaixo. Se não der, digite a chave.</li>
          <li>Digite o código de 6 dígitos que aparecer.</li>
        </ol>
        <div class="qr-2fa"><?= Qr::svg(Security::totpUri((string)$secret, $u['email']), 180) ?></div>
        <div class="copia" style="margin-bottom:12px"><input id="totp-chave" value="<?= e(trim(chunk_split((string)$secret, 4, ' '))) ?>" readonly aria-label="Chave de configuração" style="font-family:ui-monospace,monospace;letter-spacing:.06em"><button type="button" class="btn btn-linha btn-sm" data-copy="totp-chave"><?= icon('copy', 'ic') ?>Copiar</button></div>
        <form method="post" action="<?= url('seguranca/2fa/ativar') ?>">
          <?= csrf_field() ?><div class="campo"><label for="cod">Código do aplicativo</label><input id="cod" name="codigo" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required style="letter-spacing:.3em;font-weight:700"></div>
          <button class="btn btn-verde">Ativar</button></form>
      <?php endif; ?>
    </div>
    <form class="caixa" method="post" action="<?= url('seguranca/senha') ?>">
      <?= csrf_field() ?>
      <h2>Trocar senha</h2>
      <div class="campo"><label for="sa">Senha atual</label><input id="sa" type="password" name="senha_atual" required autocomplete="current-password"></div>
      <div class="campo"><label for="ns">Nova senha</label><input id="ns" type="password" name="nova_senha" required minlength="8" autocomplete="new-password"><div class="ajuda">Mínimo 8 caracteres, com letras e números.</div></div>
      <div class="campo"><label for="ns2">Repita a nova senha</label><input id="ns2" type="password" name="nova_senha2" required minlength="8" autocomplete="new-password"></div>
      <button class="btn">Trocar senha</button>
    </form>
  </div>
  <div class="caixa">
    <h2>Acessos recentes</h2>
    <p class="small muted">Se você não reconhece algum acesso, troque a senha agora.</p>
    <div class="tabela-wrap" style="border:0"><table class="tabela">
      <thead><tr><th>Quando</th><th>O quê</th><th>IP</th></tr></thead><tbody>
      <?php $nomes = ['login.ok' => 'Entrou', 'login.falha' => 'Senha errada', 'login.conta_bloqueada' => 'Conta bloqueada', '2fa.falha' => 'Código errado', 'senha.alterada' => 'Senha alterada', '2fa.ativado' => 'Duas etapas ativada', '2fa.desativado' => 'Duas etapas desativada'];
      foreach ($acessos as $a): ?><tr><td><?= date_br($a['created_at']) ?></td><td><?= e($nomes[$a['acao']] ?? $a['acao']) ?></td><td class="small"><?= e($a['ip']) ?></td></tr><?php endforeach; ?>
      <?php if (!$acessos): ?><tr><td colspan="3" class="muted">Sem registros.</td></tr><?php endif; ?>
      </tbody></table></div>
  </div>
</div>
