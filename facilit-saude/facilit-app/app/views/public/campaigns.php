<div class="wrap" style="padding:28px 0 56px">
  <h1>Campanhas das clínicas</h1><p class="muted">Condições por tempo limitado. As do lugar escolhido aparecem primeiro.</p>
  <?php partial('local_form', ['local' => $local, 'bairros' => $bairros, 'acao' => 'campanhas', 'f' => $f]); ?>
  <div class="chips"><a class="chip<?= $f ? '' : ' ativo' ?>" href="<?= url('campanhas') ?>">Tudo</a><?php foreach ($cats as $c): ?><a class="chip<?= ($f['categoria'] ?? '') === $c['slug'] ? ' ativo' : '' ?>" href="<?= url('campanhas', ['categoria' => $c['slug']]) ?>"><?= e($c['nome']) ?></a><?php endforeach; ?></div>
  <?php if (!$v['itens']): ?><div class="caixa vazio"><?= icon('tag') ?><p>Nenhuma campanha no ar agora.</p><a class="btn" href="<?= url('buscar') ?>">Ver procedimentos</a></div>
  <?php else: ?><div class="camp-grade" data-camp-lista data-mais="<?= url('campanhas/mais.json', $f) ?>" data-vistas="<?= url('campanhas/vistas') ?>" data-csrf="<?= e(csrf_token()) ?>" data-proximo="<?= count($v['itens']) ?>" data-total="<?= (int)$v['total'] ?>"><?php foreach ($v['itens'] as $k) partial('campaign_card', ['k' => $k]); ?></div>
  <?php if ($v['total'] > count($v['itens'])): ?><p style="text-align:center;margin-top:20px"><button type="button" class="btn btn-linha" data-camp-mais>Mostrar mais</button></p><?php endif; endif; ?>
</div>
