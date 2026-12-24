<div class="auth-form" style="min-height:70vh">
  <form class="caixa" method="post" action="<?= url('entrar/verificacao') ?>">
    <?= csrf_field() ?>
    <h1 style="font-size:1.5rem"><?= icon('shield', 'ic') ?> Verificação em duas etapas</h1>
    <p class="muted">Abra o aplicativo autenticador no celular e digite o código de 6 dígitos da Facilit Saúde.</p>
    <div class="campo"><label for="codigo">Código</label><input id="codigo" name="codigo" inputmode="text" maxlength="9" autocapitalize="characters" autocomplete="one-time-code" required autofocus style="font-size:1.6rem;letter-spacing:.2em;text-align:center;font-weight:700"></div>
    <button class="btn btn-bloco btn-lg">Confirmar</button>
    <p class="small muted" style="text-align:center;margin:14px 0 0">Perdeu o celular? Digite um dos seus códigos de reserva. Sem eles, fale com o administrador da plataforma.</p>
  </form>
</div>
