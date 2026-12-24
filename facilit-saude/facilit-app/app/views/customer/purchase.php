<?php $falta = array_filter($l, fn($o) => $o['status'] === 'aguardando_pagamento'); ?>
<div class="wrap" style="padding:28px 0 56px;max-width:820px">
  <h1>Sua compra</h1>
  <p class="muted"><?= $falta ? 'Falta pagar ' . count($falta) . ' de ' . count($l) . '. Cada clínica recebe o próprio pagamento e libera o próprio voucher.' : 'Tudo certo. Os vouchers estão em cada pedido.' ?></p>
  <?php foreach ($l as $o): $pg = $o['status'] === 'aguardando_pagamento'; ?><div class="caixa">
    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap"><div><h2 style="margin-bottom:4px"><?= e($o['clinica']) ?></h2><span class="st st-<?= order_status_tone($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></div><div class="saldo-grande"><?= money($o['total']) ?></div></div>
    <?php foreach ($o['itens'] as $i): ?><div class="resumo-linha"><span><?= (int)$i['quantidade'] ?>× <?= e($i['titulo']) ?></span></div><?php endforeach; ?>
    <a class="btn<?= $pg ? ' btn-verde' : ' btn-linha' ?>" style="margin-top:10px" href="<?= url(($pg ? 'pagamento/' : 'pedido/') . $o['codigo']) ?>"><?= $pg ? 'Pagar ' . money($o['total']) : 'Abrir pedido' ?></a></div><?php endforeach; ?>
</div>
