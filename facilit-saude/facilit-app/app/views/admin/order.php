<p><a href="<?= url('admin/pedidos') ?>"><?= icon('back', 'ic') ?> Pedidos</a></p>
<div class="cab-pag"><div><h1>Pedido <?= e($o['codigo']) ?></h1><p><?= e($pac['nome']) ?> na <?= e($clinic['nome']) ?></p></div>
  <span class="st st-<?= order_status_tone($o['status']) ?>" style="font-size:.95rem"><?= e(order_status_label($o['status'])) ?></span></div>
<div class="grid-2" style="gap:16px;align-items:start">
  <div class="caixa">
    <?php foreach ($items as $it): ?><div class="resumo-linha"><span><?= (int)$it['quantidade'] ?>× <?= e($it['titulo']) ?></span><span><?= money($it['total']) ?></span></div><?php endforeach; ?>
    <?php if ($o['desconto'] > 0): ?><div class="resumo-linha"><span>Cupom (<?= e($o['cupom_custeado_por']) ?>)</span><span>− <?= money($o['desconto']) ?></span></div><?php endif; ?>
    <div class="resumo-total"><span>Total</span><span><?= money($o['total']) ?></span></div>
    <dl class="dl" style="margin-top:10px">
      <dt>Comissão (<?= pct($o['commission_pct']) ?>)</dt><dd><?= money($o['commission_value']) ?></dd>
      <dt>Split para a clínica</dt><dd><?= money($o['clinic_value']) ?></dd>
      <dt>Gateway</dt><dd><?= e(gateway_label($o['gateway'])) ?> <?= e($o['forma_pagamento']) ?></dd>
      <dt>ID no gateway</dt><dd class="small"><?= e($o['gateway_payment_id'] ?: '—') ?> (<?= e($o['gateway_status'] ?: '—') ?>)</dd>
      <dt>Criado</dt><dd><?= date_br($o['created_at']) ?></dd><dt>Pago</dt><dd><?= date_br($o['paid_at']) ?></dd>
      <dt>Aceito</dt><dd><?= date_br($o['confirmed_at']) ?></dd><dt>Agendado</dt><dd><?= date_br($o['agendado_para']) ?></dd>
      <dt>Realizado</dt><dd><?= date_br($o['done_at']) ?></dd>
      <?php if ($o['motivo_cancelamento']): ?><dt>Motivo</dt><dd><?= e($o['motivo_cancelamento']) ?></dd><?php endif; ?>
    </dl>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
      <?php if (in_array($o['status'], ['aguardando_pagamento', 'expirado'], true)): ?>
        <form method="post" action="<?= url('admin/pedidos/' . $o['id'] . '/marcar-pago') ?>" data-confirm="Só marque como pago se você conferiu o pagamento no painel do gateway. Continuar?"><?= csrf_field() ?><button class="btn btn-linha btn-sm">Marcar como pago (conferido no gateway)</button></form>
      <?php endif; ?>
      <?php if ($o['status'] === 'cancelado' && $o['paid_at']): ?>
        <form method="post" action="<?= url('admin/pedidos/' . $o['id'] . '/estornado') ?>" data-confirm="Confirma que o valor já foi devolvido ao cliente?"><?= csrf_field() ?><button class="btn btn-sm">Já devolvi o dinheiro</button></form>
      <?php endif; ?>
      <?php if (!in_array($o['status'], ['realizado', 'cancelado', 'estornado', 'expirado'], true)): ?>
        <form method="post" action="<?= url('admin/pedidos/' . $o['id'] . '/cancelar') ?>" style="display:flex;gap:6px" data-confirm="Cancelar e estornar este pedido?"><?= csrf_field() ?><input name="motivo" placeholder="Motivo" required aria-label="Motivo"><button class="btn btn-perigo btn-sm">Cancelar/estornar</button></form>
      <?php endif; ?>
    </div>
  </div>
  <div>
    <div class="caixa"><h3>Conversa</h3><div class="chat">
      <?php foreach ($msgs as $m): ?><div class="msg <?= $m['autor'] === 'clinica' ? 'minha' : 'outra' ?>"><?= nl2br(e($m['texto'])) ?><span class="hora"><?= e($m['autor']) ?>, <?= date_br($m['created_at']) ?></span></div><?php endforeach; ?>
      <?php if (!$msgs): ?><p class="muted small">Sem mensagens.</p><?php endif; ?></div></div>
    <div class="caixa"><h3>Avisos do gateway</h3>
      <?php foreach ($eventos as $ev): ?><div class="small" style="padding:6px 0;border-bottom:1px solid var(--linha)"><strong><?= e($ev['evento']) ?></strong> — <?= e($ev['resultado']) ?> <span class="muted"><?= date_br($ev['created_at']) ?></span></div><?php endforeach; ?>
      <?php if (!$eventos): ?><p class="muted small">Nenhum aviso recebido.</p><?php endif; ?></div>
  </div>
</div>
