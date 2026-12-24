<div class="cab-pag"><div><h1>Perfil da clínica</h1><p>Estas informações aparecem na sua página pública.</p></div>
  <a class="btn btn-linha" href="<?= url('clinica/' . $c['slug']) ?>" target="_blank"><?= icon('eye') ?>Ver minha página</a></div>
<form method="post" action="<?= url('painel/perfil') ?>" enctype="multipart/form-data" style="max-width:900px">
  <?= csrf_field() ?>
  <div class="caixa">
    <div class="grid-2">
      <div class="campo"><label for="nome">Nome fantasia</label><input id="nome" name="nome" value="<?= e($c['nome']) ?>" required></div>
      <div class="campo"><label for="razao_social">Razão social</label><input id="razao_social" name="razao_social" value="<?= e($c['razao_social']) ?>"></div>
      <div class="campo"><label>CNPJ</label><input value="<?= e($c['cnpj']) ?>" disabled><div class="ajuda">Para trocar o CNPJ, fale com a Facilit Saúde.</div></div>
      <div class="campo"><label for="email">E-mail</label><input id="email" type="email" name="email" value="<?= e($c['email']) ?>"></div>
      <div class="campo"><label for="telefone">Telefone</label><input id="telefone" name="telefone" value="<?= e($c['telefone']) ?>" data-mask="tel"></div>
      <div class="campo"><label for="whatsapp">WhatsApp</label><input id="whatsapp" name="whatsapp" value="<?= e($c['whatsapp']) ?>" data-mask="tel"></div>
      <div class="campo"><label for="responsavel_tecnico">Responsável técnico</label><input id="responsavel_tecnico" name="responsavel_tecnico" value="<?= e($c['responsavel_tecnico']) ?>"></div>
      <div class="campo"><label for="registro_conselho">Registro no conselho</label><input id="registro_conselho" name="registro_conselho" value="<?= e($c['registro_conselho']) ?>"></div>
    </div>
    <div class="campo"><label for="descricao">Sobre a clínica</label><textarea id="descricao" name="descricao" maxlength="1500"><?= e($c['descricao']) ?></textarea></div>
    <?php partial('hours_fields', ['json' => $c['horarios']]); ?>
    <div class="campo"><label for="horario">Observação sobre o horário (opcional)</label><textarea id="horario" name="horario" placeholder="Coleta só até as 10h"><?= e($c['horario']) ?></textarea></div>
  </div>
  <div class="caixa">
    <h3>Endereço</h3>
    <div class="grid-3">
      <div class="campo"><label for="cep">CEP</label><input id="cep" name="cep" value="<?= e($c['cep']) ?>" data-mask="cep" data-cep></div>
      <div class="campo" style="grid-column:span 2"><label for="endereco">Rua / avenida</label><input id="endereco" name="endereco" value="<?= e($c['endereco']) ?>" required></div>
      <div class="campo"><label for="numero">Número</label><input id="numero" name="numero" value="<?= e($c['numero']) ?>"></div>
      <div class="campo" style="grid-column:span 2"><label for="complemento">Complemento</label><input id="complemento" name="complemento" value="<?= e($c['complemento']) ?>"></div>
      <div class="campo"><label for="bairro">Bairro</label><input id="bairro" name="bairro" value="<?= e($c['bairro']) ?>" required></div>
      <div class="campo"><label for="cidade">Cidade</label><input id="cidade" name="cidade" value="<?= e($c['cidade']) ?>" required></div>
      <div class="campo"><label for="uf">UF</label><input id="uf" name="uf" maxlength="2" value="<?= e($c['uf']) ?>" required></div>
    </div>
  </div>
  <div class="caixa">
    <h3>Imagens</h3>
    <div class="grid-2">
      <div class="campo"><label for="logo">Logo (quadrado)</label><?php if ($c['logo']): ?><img src="<?= e(upload_url($c['logo'])) ?>" alt="" style="width:72px;height:72px;object-fit:cover;border-radius:16px;margin-bottom:8px"><?php endif; ?><input id="logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp"></div>
      <div class="campo"><label for="capa">Capa (horizontal)</label><?php if ($c['capa']): ?><img src="<?= e(upload_url($c['capa'])) ?>" alt="" style="height:72px;object-fit:cover;border-radius:12px;margin-bottom:8px"><?php endif; ?><input id="capa" type="file" name="capa" accept="image/jpeg,image/png,image/webp"></div>
    </div>
    <p class="small muted" style="margin:0">Fotos do ambiente ficam em <a href="<?= url('painel/fotos') ?>">Fotos da clínica</a>.</p>
  </div>
  <?php if (Auth::responsavel() && !Auth::gerenciando()): ?><div class="caixa"><h3>Ajuda da Facilit Saúde</h3><label class="check"><input type="checkbox" name="autoriza_admin" value="1" <?= (int)$c['autoriza_admin'] ? 'checked' : '' ?>> <span>Autorizo a equipe Facilit Saúde a cadastrar procedimentos e alterar preços e ofertas em nome da clínica. Posso desligar quando quiser; tudo fica registrado.</span></label><?php if ($c['autoriza_obs']): ?><p class="small muted" style="margin:8px 0 0"><?= e($c['autoriza_obs']) ?></p><?php endif; ?></div><?php endif; ?>
  <button class="btn btn-lg">Salvar perfil</button>
</form>
