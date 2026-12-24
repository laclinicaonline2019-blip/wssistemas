<div class="cab-pag"><div><h1>Fotos da clínica</h1><p>Mostre a fachada, a recepção, as salas e os equipamentos. A primeira foto aparece maior na sua página. Até 20 fotos, sem telefone, link ou rede social na imagem.</p></div>
  <a class="btn btn-linha" href="<?= url('clinica/' . $c['slug']) ?>" target="_blank"><?= icon('eye') ?>Ver minha página</a></div>
<form class="caixa" method="post" action="<?= url('painel/fotos') ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <div class="grid-2">
    <div class="campo"><label for="fotos">Escolher fotos (JPG, PNG ou WEBP, até 6 MB cada)</label><input id="fotos" type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp" multiple required></div>
    <div class="campo"><label for="legenda">Legenda (opcional)</label><input id="legenda" name="legenda" maxlength="150" placeholder="Ex.: Recepção, Sala de ultrassom, Fachada"></div>
  </div>
  <button class="btn"><?= icon('plus') ?>Enviar fotos</button>
</form>
<?php if (!$fotos): ?>
  <div class="caixa vazio"><?= icon('eye') ?>Nenhuma foto ainda. Clínicas com fotos passam mais confiança e vendem mais.</div>
<?php else: ?>
<div class="fotos-adm">
  <?php foreach ($fotos as $f): ?>
    <div class="foto-adm">
      <img src="<?= e(upload_url($f['arquivo'])) ?>" alt="<?= e($f['legenda']) ?>" loading="lazy">
      <?php if (!(int)$f['aprovada']): ?><p style="margin:8px 8px 0"><span class="st st-warn">Em conferência</span></p><?php endif; ?>
      <form method="post" action="<?= url('painel/fotos/' . $f['id'] . '/legenda') ?>"><?= csrf_field() ?>
        <input name="legenda" value="<?= e($f['legenda']) ?>" placeholder="Legenda" aria-label="Legenda">
        <input name="ordem" type="number" value="<?= (int)$f['ordem'] ?>" style="width:64px" title="Ordem" aria-label="Ordem">
        <button class="btn btn-linha btn-sm" title="Salvar"><?= icon('check', 'ic') ?></button></form>
      <form method="post" action="<?= url('painel/fotos/' . $f['id'] . '/excluir') ?>" data-confirm="Remover esta foto?" style="padding-top:0"><?= csrf_field() ?><button class="btn btn-perigo btn-sm btn-bloco"><?= icon('trash', 'ic') ?>Remover</button></form>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
