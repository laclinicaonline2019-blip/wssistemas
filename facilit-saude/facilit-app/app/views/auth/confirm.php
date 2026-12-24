<div class="auth-form" style="min-height:70vh">
  <div class="caixa">
    <h1 style="font-size:1.5rem">Confirme o seu e-mail</h1>
    <p class="muted">Mandamos um código de 6 números para <strong><?= e($u['email']) ?></strong>. Ele vale por 30 minutos.</p>
    <form method="post" action="<?= url('confirmar-contato') ?>"><?= csrf_field() ?>
      <div class="campo"><label for="codigo">Código</label><input id="codigo" name="codigo" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required autofocus style="font-size:1.6rem;letter-spacing:.3em;text-align:center;font-weight:700"></div>
      <button class="btn btn-verde btn-bloco btn-lg">Confirmar</button></form>
    <form method="post" action="<?= url('confirmar-contato') ?>" style="margin-top:12px;text-align:center"><?= csrf_field() ?><button class="btn btn-linha btn-sm" name="acao" value="reenviar">Mandar outro código</button></form>
  </div>
</div>
