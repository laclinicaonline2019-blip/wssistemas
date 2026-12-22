<div class="auth-form" style="min-height:70vh">
  <form class="caixa" method="post" action="<?= url('redefinir-senha/' . $token) ?>">
    <?= csrf_field() ?>
    <h1 style="font-size:1.5rem">Criar nova senha</h1>
    <div class="campo"><label for="password">Nova senha</label><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"><div class="ajuda">Mínimo 8 caracteres, com letras e números.</div></div>
    <div class="campo"><label for="password_confirmation">Repita a nova senha</label><input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></div>
    <button class="btn btn-verde btn-bloco btn-lg">Salvar nova senha</button>
  </form>
</div>
