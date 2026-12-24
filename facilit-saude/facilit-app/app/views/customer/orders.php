<div class="wrap" style="padding:28px 0 56px;max-width:900px">
  <h1>Meus pedidos</h1>
  <?php if (!$orders): ?>
    <div class="caixa vazio"><?= icon('doc') ?><p><strong>Você ainda não fez nenhum pedido.</strong></p><a class="btn" href="<?= url('buscar') ?>">Ver ofertas</a></div>
  <?php else: foreach ($orders as $o): ?>
    <a class="caixa" href="<?= url('pedido/' . $o['codigo']) ?>" style="display:flex;gap:16px;align-items:center;color:var(--ink);text-decoration:none;margin-bottom:12px">
      <div style="flex:1;min-width:0">
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><strong><?= e($o['clinica']) ?></strong><span class="st st-<?= order_status_tone($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></div>
        <div class="small muted" style="margin-top:4px"><?= e($o['itens']) ?></div>
        <div class="small muted">Pedido <?= e($o['codigo']) ?>, <?= date_br($o['created_at']) ?><?= $o['agendado_para'] ? ' — atendimento em ' . date_br($o['agendado_para']) : '' ?></div>
      </div>
      <strong><?= money($o['total']) ?></strong>
    </a>
  <?php endforeach; ?>
  <?php if (count($orders) >= $n): ?><a class="btn btn-linha" href="<?= url('meus-pedidos?ate=' . ($n + 100)) ?>">Mostrar pedidos mais antigos</a><?php endif; ?>
  <?php endif; ?>
</div>
