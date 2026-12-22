<div class="cab-pag"><div><h1>Pedidos</h1></div>
  <form style="display:flex;gap:8px"><input name="q" value="<?= e($q) ?>" placeholder="Código, paciente ou clínica" aria-label="Buscar">
    <select name="status" style="width:auto" aria-label="Status"><option value="">Todos</option><?php foreach (['aguardando_pagamento', 'pago', 'confirmado', 'agendado', 'realizado', 'cancelado', 'estornado', 'expirado'] as $s): ?><option value="<?= $s ?>" <?= $st === $s ? 'selected' : '' ?>><?= e(order_status_label($s)) ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm">Filtrar</button></form></div>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Pedido</th><th>Paciente</th><th>Clínica</th><th>Status</th><th>Gateway</th><th class="num">Total</th><th class="num">Comissão</th><th class="num">Clínica</th></tr></thead><tbody>
  <?php foreach ($list as $o): ?>
    <tr><td><a href="<?= url('admin/pedidos/' . $o['id']) ?>"><?= e($o['codigo']) ?></a><br><span class="small muted"><?= date_br($o['created_at']) ?></span></td><td><?= e($o['paciente']) ?></td><td><?= e($o['clinica']) ?></td>
      <td><span class="st st-<?= order_status_tone($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td><td><?= e(gateway_label($o['gateway'])) ?></td>
      <td class="num"><?= money($o['total']) ?></td><td class="num"><?= money($o['commission_value']) ?></td><td class="num"><?= money($o['clinic_value']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="8" class="vazio">Nenhum pedido.</td></tr><?php endif; ?>
  </tbody></table></div>
