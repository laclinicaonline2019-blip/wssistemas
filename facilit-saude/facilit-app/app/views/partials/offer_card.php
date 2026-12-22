<?php /** @var array $o */
$destaque = $o['destaque_ate'] && strtotime($o['destaque_ate']) > time(); ?>
<a class="oferta" href="<?= url('oferta/' . $o['id'] . '-' . $o['slug']) ?>">
  <?php if ($destaque): ?><span class="selo-destaque">Destaque</span><?php endif; ?>
  <div class="oferta-topo">
    <span class="oferta-ic"><?= icon($o['categoria_icone'] ?: 'tag') ?></span>
    <span class="oferta-cat"><?= e($o['categoria']) ?><?php if ($o['especialidade']): ?><br><?= e($o['especialidade']) ?><?php endif; ?></span>
  </div>
  <h3><?= e($o['titulo']) ?></h3>
  <?php if ($o['medico']): ?><p class="quem"><?= e($o['medico']) ?></p><?php endif; ?>
  <p class="onde"><?= icon('pin') ?><?= e($o['clinica']) ?>, <?= e($o['bairro']) ?></p>
  <div class="oferta-rodape">
    <?php partial('price', ['o' => $o]); ?>
    <?php if ($o['estoque'] !== null && (int)$o['estoque'] <= 5): ?><span class="vagas">Últimas <?= (int)$o['estoque'] ?> vagas</span><?php endif; ?>
  </div>
</a>
