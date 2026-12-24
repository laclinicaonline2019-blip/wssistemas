<?php /** @var array|null $w */ if (!$w) return; ?>
<section class="whats-banner" aria-labelledby="wb-t">
  <?php if ($w['imagem']): ?><img src="<?= e(upload_url($w['imagem'])) ?>" alt="" loading="lazy"><?php else: ?><span class="whats-ic" aria-hidden="true"><?= icon('whatsapp') ?></span><?php endif; ?>
  <div><h2 id="wb-t"><?= e($w['titulo']) ?></h2><p><?= nl2br(e($w['descricao'])) ?></p><?php if ($w['horario']): ?><p class="small"><?= icon('clock', 'ic') ?> <?= e($w['horario']) ?></p><?php endif; ?></div>
  <a class="btn btn-verde btn-lg" href="<?= url('b/' . $w['id']) ?>" target="_blank" rel="noopener"><?= icon('whatsapp') ?><?= e($w['botao'] ?: 'Solicitar orçamento pelo WhatsApp.') ?></a>
</section>
