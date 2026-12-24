<div class="auth">
  <div class="auth-lado">
    <h2>Crie sua conta grátis e veja os valores</h2>
    <ul>
      <li><?= icon('check') ?>Compare consultas e exames das clínicas do seu bairro</li>
      <li><?= icon('check') ?>Pague por Pix ou cartão, com voucher na hora</li>
      <li><?= icon('check') ?>Depois de pagar, combine o horário com a clínica</li>
      <li><?= icon('check') ?>Cadastro gratuito, sem mensalidade</li>
    </ul>
  </div>
  <div class="auth-form">
    <form class="caixa" method="post" action="<?= url('cadastro') ?>">
      <?= csrf_field() ?><?= Security::honeypotField() ?>
      <h1 style="font-size:1.6rem">Criar conta</h1>
      <div class="campo"><label for="nome">Nome completo</label><input id="nome" name="nome" value="<?= e(old('nome')) ?>" required autocomplete="name"></div>
      <div class="campo"><label for="telefone">Celular (WhatsApp)</label><input id="telefone" name="telefone" type="tel" value="<?= e(old('telefone')) ?>" required data-mask="tel" autocomplete="tel"></div>
      <div class="campo"><label for="email">E-mail</label><input id="email" type="email" name="email" value="<?= e(old('email')) ?>" required autocomplete="email"></div>
      <div class="grid-2">
        <div class="campo"><label for="uf">Estado</label><select id="uf" name="uf" required data-ibge="cidade"><option value="">Escolha</option><?php foreach (Geo::UFS as $x): ?><option <?= old('uf') === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="cidade">Cidade</label><input id="cidade" name="cidade" list="lista-cidades" value="<?= e(old('cidade')) ?>" required autocomplete="address-level2"><datalist id="lista-cidades"></datalist></div>
      </div>
      <div class="campo"><label for="bairro">Bairro (opcional)</label><input id="bairro" name="bairro" list="lista-bairros" value="<?= e(old('bairro')) ?>">
        <datalist id="lista-bairros"><?php foreach (array_unique($bairros) as $b): ?><option value="<?= e($b) ?>"><?php endforeach; ?></datalist>
        <div class="ajuda">Usamos para sugerir clínicas perto de você.</div></div>
      <div class="grid-2">
        <div class="campo"><label for="password">Senha</label><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"></div>
        <div class="campo"><label for="password_confirmation">Repita a senha</label><input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></div>
      </div>
      <label class="check campo"><input type="checkbox" name="termos" value="1" required> <span>Li e aceito os <a href="<?= url('termos') ?>" target="_blank">termos de uso</a>.</span></label>
      <label class="check campo"><input type="checkbox" name="privacidade" value="1" required> <span>Estou ciente da <a href="<?= url('privacidade') ?>" target="_blank">política de privacidade</a>.</span></label>
      <label class="check campo"><input type="checkbox" name="aceita_whatsapp" value="1"> <span>Quero receber voucher e avisos dos meus pedidos pelo WhatsApp (opcional).</span></label>
      <button class="btn btn-verde btn-bloco btn-lg">Criar conta</button>
      <p class="small muted" style="text-align:center;margin:14px 0 0">Já tem conta? <a href="<?= url('entrar') ?>">Entrar</a></p>
    </form>
  </div>
</div>
