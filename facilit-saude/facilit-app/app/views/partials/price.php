<?php
/** @var array $o oferta (preco, preco_cheio) */
if (Auth::check()): $off = discount_pct((float)$o['preco_cheio'], (float)$o['preco']); ?>
  <div class="preco">
    <?php if ($off > 0): ?><div class="de"><?= money($o['preco_cheio']) ?></div><?php endif; ?>
    <div class="por"><small>R$</small><?= number_format((float)$o['preco'], 2, ',', '.') ?><?php if ($off > 0): ?><span class="off"><?= $off ?>% OFF</span><?php endif; ?></div>
  </div>
<?php else: ?>
  <div class="preco"><div class="preco-bloq"><span class="cad"><?= icon('lock') ?>Cadastre-se gratuitamente para visualizar os valores.</span></div></div>
<?php endif; ?>
