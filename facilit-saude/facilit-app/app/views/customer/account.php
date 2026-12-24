<div class="wrap" style="padding:28px 0 56px;max-width:900px">
  <h1>Minha conta</h1>
  <form class="caixa" method="post" action="<?= url('minha-conta') ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="campo"><label for="nome">Nome</label><input id="nome" name="nome" value="<?= e($u['nome']) ?>"></div>
      <div class="campo"><label>E-mail</label><input value="<?= e($u['email']) ?>" disabled></div>
      <div class="campo"><label>CPF</label><input value="<?= e($u['cpf']) ?>" disabled></div>
      <div class="campo"><label for="telefone">Celular</label><input id="telefone" name="telefone" value="<?= e($u['telefone']) ?>" data-mask="tel"></div>
      <div class="campo"><label for="bairro">Bairro</label><input id="bairro" name="bairro" value="<?= e($u['bairro']) ?>"><div class="ajuda">As clínicas deste bairro aparecem primeiro nas sugestões.</div></div>
      <div class="campo"><label for="cidade">Cidade</label><input id="cidade" name="cidade" value="<?= e($u['cidade']) ?>"></div>
    </div>
    <label class="check campo"><input type="checkbox" name="aceita_whatsapp" value="1" <?= $u['aceita_whatsapp_em'] ? 'checked' : '' ?>> <span>Quero receber voucher e avisos dos meus pedidos pelo WhatsApp</span></label>
    <button class="btn">Salvar alterações</button>
    <a class="btn btn-linha" href="<?= url('seguranca') ?>"><?= icon('lock') ?>Senha e segurança</a>
  </form>
  <?php if ($favs): ?>
    <h2 style="margin-top:28px">Clínicas favoritas</h2>
    <div class="clinicas"><?php foreach ($favs as $c) partial('clinic_card', ['c' => $c]); ?></div>
  <?php endif; ?>
  <form method="post" action="<?= url('sair') ?>" style="margin-top:28px"><?= csrf_field() ?><button class="btn btn-linha"><?= icon('logout') ?>Sair da conta</button></form>
</div>
