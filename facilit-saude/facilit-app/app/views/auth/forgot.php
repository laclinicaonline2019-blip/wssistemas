<div class="auth-form" style="min-height:70vh">
  <form class="caixa" method="post" action="<?= url('esqueci-senha') ?>">
    <?= csrf_field() ?>
    <h1 style="font-size:1.5rem">Esqueci minha senha</h1>
    <p class="muted">Digite o e-mail da sua conta. Enviamos um link para você criar uma nova senha.</p>
    <div class="campo"><label for="email">E-mail</label><input id="email" type="email" name="email" required autocomplete="email" autofocus></div>
    <button class="btn btn-bloco btn-lg">Enviar link</button>
    <p class="small" style="text-align:center;margin:14px 0 0"><a href="<?= url('entrar') ?>">Voltar para entrar</a></p>
  </form>
</div>
