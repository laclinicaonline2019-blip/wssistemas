<div class="auth">
  <div class="auth-lado">
    <h2>Bom ter você de volta</h2>
    <ul>
      <li><?= icon('check') ?>Veja seus vouchers e o status de cada pedido</li>
      <li><?= icon('check') ?>Converse com a clínica para agendar</li>
      <li><?= icon('check') ?>Clínicas: acesse o gestor de pedidos</li>
    </ul>
  </div>
  <div class="auth-form">
    <form class="caixa" method="post" action="<?= url('entrar') ?>">
      <?= csrf_field() ?>
      <h1 style="font-size:1.6rem">Entrar</h1>
      <div class="campo"><label for="email">E-mail</label><input id="email" type="email" name="email" value="<?= e(old('email')) ?>" required autocomplete="email" autofocus></div>
      <div class="campo"><label for="password">Senha</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
      <p style="text-align:right;margin:-8px 0 14px" class="small"><a href="<?= url('esqueci-senha') ?>">Esqueci minha senha</a></p>
      <button class="btn btn-bloco btn-lg">Entrar</button>
      <div class="separador">não tem conta?</div>
      <a class="btn btn-linha btn-bloco" href="<?= url('cadastro') ?>">Criar conta de paciente</a>
      <p class="small muted" style="text-align:center;margin:14px 0 0">É clínica ou laboratório? <a href="<?= url('associar-clinica') ?>">Associe-se aqui</a></p>
    </form>
  </div>
</div>
