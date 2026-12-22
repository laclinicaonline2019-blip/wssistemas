<div class="cab-pag"><div><h1>Serviços oferecidos</h1><p>Marque o que a clínica atende. Se faltar algum, cadastre um serviço novo.</p></div></div>
<form class="caixa" method="post" action="<?= url('painel/servicos') ?>">
  <?= csrf_field() ?>
  <div class="servicos-grid">
    <?php foreach ($cats as $k): ?>
      <label class="servico"><input type="checkbox" name="servicos[]" value="<?= $k['id'] ?>" <?= in_array($k['id'], $sel) ? 'checked' : '' ?>><?= icon($k['icone'] ?: 'tag') ?>
        <span><?= e($k['nome']) ?><small><?= pct(Orders::commissionPct($c, $k['commission_pct'] !== null ? (float)$k['commission_pct'] : null)) ?> de comissão</small></span></label>
    <?php endforeach; ?>
  </div>
  <div class="campo" style="margin-top:16px"><label for="novos_servicos">Serviço que não está na lista</label>
    <input id="novos_servicos" name="novos_servicos" placeholder="Ex.: Fisioterapia, Audiometria, Densitometria óssea">
    <div class="ajuda">Separe por vírgula. O serviço é criado na hora com a comissão padrão de <?= pct($comissao) ?>. A plataforma pode ajustar essa taxa, sempre com aviso prévio aqui no painel.</div></div>
  <button class="btn">Salvar serviços</button>
  <a class="btn btn-linha" href="<?= url('painel/ofertas/nova') ?>">Cadastrar procedimentos com preço</a>
</form>
