<?php /** @var array $k campanha com 'itens' (preços só saem do servidor para quem entrou na conta) */
$i = $k['itens'][0] ?? null; if (!$i) return; $resto = count($k['itens']) - 1; ?>
<article class="camp" data-campanha="<?= (int)$k['id'] ?>">
  <a class="camp-img" href="<?= url('campanha/' . $k['id']) ?>" tabindex="-1" aria-hidden="true"><?php if ($k['imagem']): ?><img src="<?= e(upload_url($k['imagem'])) ?>" alt="" loading="lazy" width="600" height="338"><?php elseif ($ig = oferta_img($i)): ?><img src="<?= e($ig) ?>" alt="" loading="lazy" width="600" height="338"><?php else: ?><span><?= icon($i['categoria_icone'] ?: 'tag') ?></span><?php endif; ?></a>
  <?php if ((int)$k['patrocinada']): ?><span class="camp-selo patro">Patrocinado</span><?php elseif ((int)$k['destaque']): ?><span class="camp-selo">Destaque Facilit</span><?php endif; ?>
  <div class="camp-corpo">
    <p class="camp-clinica"><?= e($k['clinica']) ?> <span><?= e($k['bairro']) ?></span></p>
    <h3><a href="<?= url('campanha/' . $k['id']) ?>"><?= e($k['titulo']) ?></a></h3>
    <p class="camp-proc"><?= e(Contatos::publico($i['titulo'])) ?><?= $resto > 0 ? ' e mais ' . $resto : '' ?></p>
    <?php partial('price', ['o' => ['preco' => $i['preco_promo'], 'preco_cheio' => $i['preco_regular']]]); ?>
    <p class="camp-val"><?= icon('clock', 'ic') ?> Até <?= date_br($k['fim'], false) ?></p>
    <a class="btn btn-verde btn-bloco" href="<?= url('campanha/' . $k['id']) ?>">Contratar</a>
  </div>
</article>
