<?php
$card = function (array $o, bool $novo = false) { ?>
  <a class="ped<?= $novo ? ' novo' : '' ?>" href="<?= url('painel/pedido/' . $o['id']) ?>">
    <div class="l1"><span><?= e($o['paciente']) ?></span><span><?= money($o['total']) ?></span></div>
    <div class="l2"><?= e($o['itens']) ?></div>
    <div class="l3"><span><?= e($o['codigo']) ?></span><span><?php
      if ($o['status'] === 'agendado') echo icon('calendar', 'ic') . ' ' . date('d/m H:i', strtotime($o['agendado_para']));
      elseif ($o['status'] === 'pago') echo 'pago ' . date('d/m H:i', strtotime($o['paid_at']));
      else echo date_br($o['confirmed_at']);
      if ((int)$o['nao_lidas']) echo ' <strong style="color:var(--verde-esc)">' . (int)$o['nao_lidas'] . ' msg</strong>';
    ?></span></div>
  </a>
<?php }; ?>
<div class="cab-pag">
  <div><h1>Pedidos</h1><p>Novos pedidos aparecem sozinhos, com alerta sonoro.</p></div>
  <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
    <label class="alerta-som check" style="margin:0"><input type="checkbox" id="som-pedidos" checked> Som de novo pedido</label>
    <button class="btn btn-linha btn-sm" id="ativar-notif" type="button"><?= icon('bell') ?>Avisos do navegador</button>
    <form method="post" action="<?= url('painel/validar-voucher') ?>" style="display:flex;gap:6px"><?= csrf_field() ?>
      <input name="voucher" placeholder="Voucher" maxlength="10" style="width:130px;text-transform:uppercase" aria-label="Código do voucher" required><button class="btn btn-sm">Buscar</button></form>
  </div>
</div>

<div class="quadro" data-orders-feed="<?= url('painel/pedidos/novos.json') ?>" data-last="<?= $ultimo ?>">
  <div class="coluna"><h3>Novos — aceitar <span><?= count($novos) ?></span></h3>
    <?php foreach ($novos as $o) $card($o, true); ?>
    <?php if (!$novos): ?><p class="small muted" style="margin:6px">Nenhum pedido novo.</p><?php endif; ?></div>
  <div class="coluna"><h3>Aceitos — agendar <span><?= count($aceitos) ?></span></h3>
    <?php foreach ($aceitos as $o) $card($o); ?>
    <?php if (!$aceitos): ?><p class="small muted" style="margin:6px">Nada para agendar.</p><?php endif; ?></div>
  <div class="coluna"><h3>Agendados <span><?= count($agendados) ?></span></h3>
    <?php foreach ($agendados as $o) $card($o); ?>
    <?php if (!$agendados): ?><p class="small muted" style="margin:6px">Sem agendamentos.</p><?php endif; ?></div>
</div>

<div class="cab-pag" style="margin-top:28px"><h2 style="margin:0">Histórico</h2>
  <a href="<?= url('painel/pedidos', $filtro === 'todos' ? [] : ['status' => 'todos']) ?>"><?= $filtro === 'todos' ? 'Só finalizados' : 'Incluir não pagos e expirados' ?></a></div>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Pedido</th><th>Paciente</th><th>Procedimentos</th><th>Status</th><th class="num">Total</th><th class="num">Líquido</th></tr></thead>
  <tbody>
  <?php foreach ($hist as $o): ?>
    <tr><td><a href="<?= url('painel/pedido/' . $o['id']) ?>"><?= e($o['codigo']) ?></a><br><span class="small muted"><?= date_br($o['created_at']) ?></span></td>
      <td><?= e($o['paciente']) ?></td><td class="small"><?= e($o['itens']) ?></td>
      <td><span class="st st-<?= order_status_tone($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td>
      <td class="num"><?= money($o['total']) ?></td><td class="num"><?= in_array($o['status'], ['realizado'], true) ? money($o['clinic_value']) : '—' ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$hist): ?><tr><td colspan="6" class="vazio">Sem pedidos finalizados ainda.</td></tr><?php endif; ?>
  </tbody></table></div>
