<div class="wrap" style="padding:28px 0 56px;max-width:900px">
  <h1>Minha conta</h1>
  <?php if (!$u['email_verificado_em']): ?><div class="flash flash-warn" style="justify-content:space-between;align-items:center;flex-wrap:wrap"><span>Confirme o seu e-mail para receber vouchers e recuperar a senha.</span><a class="btn btn-sm" href="<?= url('confirmar-contato', ['volta' => 'minha-conta']) ?>">Confirmar</a></div><?php endif; ?>
  <form class="caixa" method="post" action="<?= url('minha-conta') ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="campo"><label for="nome">Nome</label><input id="nome" name="nome" value="<?= e($u['nome']) ?>"></div>
      <div class="campo"><label>E-mail</label><input value="<?= e($u['email']) ?>" disabled></div>
      <div class="campo"><label>CPF</label><input value="<?= e($u['cpf'] ?: 'Pedido só na hora de pagar') ?>" disabled></div>
      <div class="campo"><label for="telefone">Celular</label><input id="telefone" name="telefone" value="<?= e($u['telefone']) ?>" data-mask="tel"></div>
      <div class="campo"><label for="bairro">Bairro</label><input id="bairro" name="bairro" value="<?= e($u['bairro']) ?>"><div class="ajuda">As clínicas deste bairro aparecem primeiro nas sugestões.</div></div>
      <div class="campo"><label for="uf">Estado</label><select id="uf" name="uf" data-ibge="cidade"><option value="">Escolha</option><?php foreach (Geo::UFS as $x): ?><option <?= $u['uf'] === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></div>
      <div class="campo"><label for="cidade">Cidade</label><input id="cidade" name="cidade" list="lista-cidades" value="<?= e($u['cidade']) ?>"><datalist id="lista-cidades"></datalist></div>
    </div>
    <label class="check campo"><input type="checkbox" name="aceita_whatsapp" value="1" <?= $u['aceita_whatsapp_em'] ? 'checked' : '' ?>> <span>Quero receber voucher e avisos dos meus pedidos pelo WhatsApp</span></label>
    <button class="btn">Salvar alterações</button>
    <a class="btn btn-linha" href="<?= url('seguranca') ?>"><?= icon('lock') ?>Senha e segurança</a>
  </form>
  <?php if ($favs): ?>
    <h2 style="margin-top:28px">Clínicas favoritas</h2>
    <div class="clinicas"><?php foreach ($favs as $c) partial('clinic_card', ['c' => $c]); ?></div>
  <?php endif; ?>
  <div class="caixa" style="margin-top:28px"><div class="resumo-linha"><strong>Meus orçamentos</strong><a href="<?= url('meus-orcamentos') ?>">Ver<?= $orcamentos ? ' (' . (int)$orcamentos . ')' : '' ?></a></div></div>
  <div class="caixa" id="dados"><h2>Meus dados (LGPD)</h2><p class="small muted">Baixe uma cópia do que guardamos ou encerre a conta. Compras já feitas ficam guardadas pelo prazo da lei. <a href="<?= url('privacidade') ?>">Política de privacidade</a></p>
    <div class="grid-2"><form method="post" action="<?= url('minha-conta/dados') ?>"><?= csrf_field() ?><div class="campo"><label for="sd1">Sua senha</label><input id="sd1" type="password" name="senha" required autocomplete="current-password"></div><button class="btn btn-linha btn-sm">Baixar meus dados</button></form>
      <form method="post" action="<?= url('minha-conta/excluir') ?>" data-confirm="Encerrar a conta? Você perde o acesso e isso não pode ser desfeito."><?= csrf_field() ?><div class="campo"><label for="sd2">Sua senha</label><input id="sd2" type="password" name="senha" required autocomplete="current-password"></div><button class="btn btn-perigo btn-sm">Encerrar minha conta</button></form></div></div>
  <form method="post" action="<?= url('sair') ?>" style="margin-top:28px"><?= csrf_field() ?><button class="btn btn-linha"><?= icon('logout') ?>Sair da conta</button></form>
</div>
