<?php /** @var array $o */
$destaque = $o['destaque_ate'] && strtotime($o['destaque_ate']) > time(); $img = oferta_img($o);
$promo = $o['preco_normal'] !== null && $o['promo_fim']; ?>
<a class="oferta" href="<?= url('oferta/' . $o['id'] . '-' . $o['slug']) ?>">
  <?php if ($img): ?><span class="oferta-img"><img src="<?= e($img) ?>" alt="" loading="lazy" width="320" height="200"></span><?php endif; ?>
  <?php if ($promo): ?><span class="selo-destaque selo-promo">Promoção até <?= date('d/m', strtotime($o['promo_fim'])) ?></span><?php elseif ($destaque): ?><span class="selo-destaque">Destaque</span><?php endif; ?>
  <div class="oferta-topo">
    <?php if (!$img): ?><span class="oferta-ic"><?= icon($o['categoria_icone'] ?: 'tag') ?></span><?php endif; ?>
    <span class="oferta-cat"><?= e($o['categoria']) ?><?= $o['especialidade'] ? ', ' . e($o['especialidade']) : '' ?></span>
  </div>
  <h3><?= e($o['titulo']) ?></h3>
  <?php if ($o['medico']): ?><p class="quem"><?= e($o['medico']) ?></p><?php endif; ?>
  <p class="onde"><?= icon('pin') ?><?= e($o['clinica']) ?>, <?= e($o['bairro']) ?><?= isset($o['cidade']) ? ', ' . e($o['cidade']) : '' ?><?= isset($o['distancia']) ? ' (' . number_format((float)$o['distancia'], 1, ',', '') . ' km)' : '' ?></p>
  <?php if ((int)($o['requer_avaliacao'] ?? 0)): ?><p class="onde"><?= icon('shield') ?>Depende de avaliação profissional</p><?php endif; ?>
  <div class="oferta-rodape">
    <?php partial('price', ['o' => $o]); ?>
    <?php if ($o['estoque'] !== null && (int)$o['estoque'] <= 5): ?><span class="vagas">Últimas <?= (int)$o['estoque'] ?> vagas</span><?php endif; ?>
  </div>
</a>
