<div class="wrap" style="padding:28px 0 56px;max-width:820px">
  <h1>Associar minha clínica</h1>
  <p class="muted">Preencha os dados abaixo. Nossa equipe confere o cadastro e libera a sua vitrine. Enquanto isso, você já pode configurar o recebimento e cadastrar os procedimentos.</p>
  <form class="caixa" method="post" action="<?= url('associar-clinica') ?>">
    <?= csrf_field() ?><?= Security::honeypotField() ?>
    <h2>Dados da clínica</h2>
    <div class="grid-2">
      <div class="campo"><label for="clinica_nome">Nome fantasia</label><input id="clinica_nome" name="clinica_nome" value="<?= e(old('clinica_nome')) ?>" required></div>
      <div class="campo"><label for="razao_social">Razão social</label><input id="razao_social" name="razao_social" value="<?= e(old('razao_social')) ?>"></div>
      <div class="campo"><label for="cnpj">CNPJ</label><input id="cnpj" name="cnpj" value="<?= e(old('cnpj')) ?>" required data-mask="cnpj" inputmode="numeric"></div>
      <div class="campo"><label for="clinica_email">E-mail da clínica</label><input id="clinica_email" type="email" name="clinica_email" value="<?= e(old('clinica_email')) ?>"></div>
      <div class="campo"><label for="clinica_telefone">Telefone</label><input id="clinica_telefone" name="clinica_telefone" value="<?= e(old('clinica_telefone')) ?>" data-mask="tel"></div>
      <div class="campo"><label for="whatsapp">WhatsApp de atendimento</label><input id="whatsapp" name="whatsapp" value="<?= e(old('whatsapp')) ?>" data-mask="tel"></div>
      <div class="campo"><label for="responsavel_tecnico">Responsável técnico</label><input id="responsavel_tecnico" name="responsavel_tecnico" value="<?= e(old('responsavel_tecnico')) ?>" required></div>
      <div class="campo"><label for="registro_conselho">Registro no conselho</label><input id="registro_conselho" name="registro_conselho" value="<?= e(old('registro_conselho')) ?>" placeholder="Ex.: CRM-CE 12345"></div>
    </div>

    <h2 style="margin-top:12px">Endereço</h2>
    <div class="grid-3">
      <div class="campo"><label for="cep">CEP</label><input id="cep" name="cep" value="<?= e(old('cep')) ?>" data-mask="cep" data-cep inputmode="numeric"></div>
      <div class="campo" style="grid-column:span 2"><label for="endereco">Rua / avenida</label><input id="endereco" name="endereco" value="<?= e(old('endereco')) ?>" required></div>
      <div class="campo"><label for="numero">Número</label><input id="numero" name="numero" value="<?= e(old('numero')) ?>" required></div>
      <div class="campo" style="grid-column:span 2"><label for="complemento">Complemento</label><input id="complemento" name="complemento" value="<?= e(old('complemento')) ?>"></div>
      <div class="campo"><label for="bairro">Bairro</label><input id="bairro" name="bairro" value="<?= e(old('bairro')) ?>" required></div>
      <div class="campo"><label for="cidade">Cidade</label><input id="cidade" name="cidade" value="<?= e(old('cidade')) ?>" required></div>
      <div class="campo"><label for="uf">UF</label><input id="uf" name="uf" maxlength="2" value="<?= e(old('uf')) ?>" required></div>
    </div>

    <h2 style="margin-top:12px">Serviços que a clínica oferece</h2>
    <p class="muted small" style="margin-top:-4px">Marque tudo o que vocês atendem. Depois do cadastro você define os procedimentos, preços e vagas de cada um.</p>
    <?php $sel = array_map('strval', (array)old('servicos', [])); ?>
    <div class="servicos-grid">
      <?php foreach ($cats as $k): ?>
        <label class="servico"><input type="checkbox" name="servicos[]" value="<?= $k['id'] ?>" <?= in_array((string)$k['id'], $sel, true) ? 'checked' : '' ?>><?= icon($k['icone'] ?: 'tag') ?><span><?= e($k['nome']) ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="campo" style="margin-top:14px"><label for="novos_servicos">Algum serviço que não está na lista?</label>
      <input id="novos_servicos" name="novos_servicos" value="<?= e(old('novos_servicos')) ?>" placeholder="Ex.: Fisioterapia, Densitometria óssea, Audiometria">
      <div class="ajuda">Separe por vírgula. O serviço novo aparece no site depois da aprovação da nossa equipe.</div></div>

    <h2 style="margin-top:12px">Seu acesso ao painel</h2>
    <div class="grid-2">
      <div class="campo"><label for="nome">Seu nome completo</label><input id="nome" name="nome" value="<?= e(old('nome')) ?>" required></div>
      <div class="campo"><label for="telefone">Seu celular</label><input id="telefone" name="telefone" value="<?= e(old('telefone')) ?>" required data-mask="tel"></div>
      <div class="campo" style="grid-column:1/-1"><label for="email">E-mail de acesso</label><input id="email" type="email" name="email" value="<?= e(old('email')) ?>" required></div>
      <div class="campo"><label for="password">Senha</label><input id="password" type="password" name="password" required minlength="8"></div>
      <div class="campo"><label for="password_confirmation">Repita a senha</label><input id="password_confirmation" type="password" name="password_confirmation" required minlength="8"></div>
    </div>
    <label class="check campo"><input type="checkbox" name="termos" value="1" required> <span>Declaro que a clínica possui alvará e responsável técnico, e aceito os <a href="<?= url('termos') ?>" target="_blank">termos</a> . As condições comerciais são apresentadas pela nossa equipe antes da ativação.</span></label>
    <label class="check campo"><input type="checkbox" name="privacidade" value="1" required> <span>Li a <a href="<?= url('privacidade') ?>" target="_blank">política de privacidade</a>.</span></label>
    <button class="btn btn-verde btn-lg">Enviar cadastro</button>
  </form>
</div>
