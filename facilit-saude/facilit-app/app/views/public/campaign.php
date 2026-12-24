<div class="wrap" style="padding:20px 0 56px;max-width:1000px">
  <nav class="migalha"><a href="<?= url('/') ?>">Início</a> › <a href="<?= url('campanhas') ?>">Campanhas</a> › <?= e($k['titulo']) ?></nav>
  <?php if ($k['imagem']): ?><img src="<?= e(upload_url($k['imagem'])) ?>" alt="" style="width:100%;max-height:360px;object-fit:cover;border-radius:var(--r-l);margin:12px 0 18px"><?php endif; ?>
  <h1 style="margin-bottom:4px"><?= e($k['titulo']) ?></h1>
  <p class="muted"><a href="<?= url('clinica/' . $k['clinica_slug']) ?>"><strong><?= e($k['clinica']) ?></strong></a>, <?= e($k['bairro'] . ', ' . $k['cidade']) ?>. Válida até <?= date_br($k['fim'], false) ?>.</p>
  <?php if ($k['descricao']): ?><p style="white-space:pre-line;max-width:70ch"><?= e($k['descricao']) ?></p><?php endif; ?>
  <div class="caixa" style="margin-top:18px"><h2>Procedimentos da campanha</h2>
    <?php foreach ($itens as $i): $r = Campanhas::restam($i); ?>
      <div class="camp-item"><div><a href="<?= url('oferta/' . $i['offer_id'] . '-' . $i['slug']) ?>"><strong><?= e(Contatos::publico($i['titulo'])) ?></strong></a>
          <div class="small muted"><?= e($i['categoria']) ?><?= (int)$i['sessoes'] > 1 ? ', ' . (int)$i['sessoes'] . ' sessões' : '' ?><?= $r !== null ? ', ' . ($r ? 'restam ' . $r : 'esgotado') : '' ?></div></div>
        <?php partial('price', ['o' => ['preco' => $i['preco_promo'], 'preco_cheio' => $i['preco_regular']]]); ?>
        <?php if (!Auth::check()): ?><a class="btn btn-verde" href="<?= url('cadastro') ?>">Ver preço e contratar</a>
        <?php elseif (Auth::role() === 'cliente' && $r !== 0): ?><form method="post" action="<?= url('sacola/adicionar') ?>"><?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$i['offer_id'] ?>"><input type="hidden" name="campanha" value="<?= (int)$k['id'] ?>"><button class="btn btn-verde" name="comprar" value="1">Contratar</button> <button class="btn btn-linha" aria-label="Adicionar à sacola"><?= icon('bag') ?></button></form><?php endif; ?></div>
    <?php endforeach; ?></div>
  <?php if ($k['condicoes']): ?><div class="caixa"><h2>Condições de atendimento</h2><p style="white-space:pre-line;margin:0"><?= e($k['condicoes']) ?></p></div><?php endif; ?>
  <p class="small muted">Dúvidas antes de comprar? <a href="<?= e(Contatos::facilit('Olá! Tenho uma dúvida sobre a campanha "' . $k['titulo'] . '" (' . $k['clinica'] . ').')) ?>">Fale com a equipe Facilit Saúde</a>. Os contatos da clínica aparecem no seu pedido depois do pagamento.</p>
</div>
