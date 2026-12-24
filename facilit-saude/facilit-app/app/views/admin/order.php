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
    <div class="caixa"><h3>Vouchers</h3><?php foreach ($vouchers as $v): $s = Vouchers::SITUACOES[Vouchers::situacao($v)]; ?><div style="padding:8px 0;border-bottom:1px solid var(--linha)"><strong><?= e(Vouchers::formatar($v['codigo'])) ?></strong> <span class="st st-<?= $s[1] ?>"><?= $s[0] ?></span><br><span class="small"><?= e($v['titulo']) ?>, <?= (int)$v['usadas'] ?> de <?= (int)$v['sessoes'] ?> usada(s), <?= money($v['valor']) ?>, vale até <?= date_br($v['valido_ate'], false) ?></span>
        <?php if ($v['status'] === 'ativo'): ?><form method="post" action="<?= url('admin/vouchers/' . $v['id'] . '/prorrogar') ?>" style="display:flex;gap:6px;margin-top:6px"><?= csrf_field() ?><input type="date" name="valido_ate" required min="<?= date('Y-m-d') ?>" aria-label="Nova validade" style="width:170px"><button class="btn btn-linha btn-sm">Prorrogar</button></form><?php endif; ?></div><?php endforeach; ?><?php if (!$vouchers): ?><p class="muted small">Emitidos quando o pagamento é confirmado.</p><?php endif; ?>
      <?php if (!Contatos::liberado($o)): ?><form method="post" action="<?= url('admin/pedidos/' . $o['id'] . '/liberar-contato') ?>" style="margin-top:14px"><?= csrf_field() ?><label for="lib">Liberar os contatos da clínica para este cliente</label><div style="display:flex;gap:6px"><input id="lib" name="motivo" required minlength="5" placeholder="Motivo (reclamação, segurança)"><button class="btn btn-linha btn-sm">Liberar</button></div></form><?php elseif ($o['contato_liberado_em']): ?><p class="small muted" style="margin:10px 0 0">Contatos liberados pela administração em <?= date_br($o['contato_liberado_em']) ?>.</p><?php endif; ?></div>
    <div class="caixa"><h3>Conversa</h3><div class="chat">
      <?php foreach ($msgs as $m): ?><div class="msg <?= $m['autor'] === 'clinica' ? 'minha' : 'outra' ?>"><?= nl2br(e($m['texto'])) ?><span class="hora"><?= e($m['autor']) ?>, <?= date_br($m['created_at']) ?></span></div><?php endforeach; ?>
      <?php if (!$msgs): ?><p class="muted small">Sem mensagens.</p><?php endif; ?></div></div>
    <div class="caixa"><h3>Avisos do gateway</h3>
      <?php foreach ($eventos as $ev): ?><div class="small" style="padding:6px 0;border-bottom:1px solid var(--linha)"><strong><?= e($ev['evento']) ?></strong> — <?= e($ev['resultado']) ?> <span class="muted"><?= date_br($ev['created_at']) ?></span></div><?php endforeach; ?>
      <?php if (!$eventos): ?><p class="muted small">Nenhum aviso recebido.</p><?php endif; ?></div>
  </div>
</div>
