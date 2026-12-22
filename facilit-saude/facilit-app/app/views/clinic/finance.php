<div class="cab-pag">
  <div><h1>Financeiro</h1><p>Cada venda é dividida no pagamento: a sua parte vai direto para a sua conta no <?= e(gateway_label($c['gateway'])) ?>.</p></div>
  <form style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">
    <div><label for="de">De</label><input id="de" type="date" name="de" value="<?= e($de) ?>"></div>
    <div><label for="ate">Até</label><input id="ate" type="date" name="ate" value="<?= e($ate) ?>"></div>
    <button class="btn btn-sm">Filtrar</button>
    <a class="btn btn-linha btn-sm" href="<?= url('painel/financeiro', ['de' => $de, 'ate' => $ate, 'exportar' => 'csv']) ?>"><?= icon('doc') ?>Exportar planilha</a>
  </form>
</div>
<div class="kpis">
  <div class="kpi"><div class="v"><?= (int)$tot['n'] ?></div><div class="r">vendas pagas no período</div></div>
  <div class="kpi"><div class="v"><?= money($tot['bruto']) ?></div><div class="r">total pago pelos pacientes</div></div>
  <div class="kpi"><div class="v"><?= money($tot['comissao']) ?></div><div class="r">comissão Facilit retida</div></div>
  <div class="kpi destaque"><div class="v"><?= money($tot['liquido']) ?></div><div class="r">enviado para a clínica</div></div>
</div>
<?php if ((int)$estornos['n']): ?><p class="small muted"><?= (int)$estornos['n'] ?> pedido(s) cancelado(s)/estornado(s) no período, somando <?= money($estornos['v']) ?>, não entram nos totais.</p><?php endif; ?>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Pedido</th><th>Pago em</th><th>Paciente</th><th>Status</th><th>Forma</th><th class="num">Total</th><th class="num">Comissão</th><th class="num">Líquido</th></tr></thead>
  <tbody>
  <?php foreach ($list as $o): $canc = in_array($o['status'], ['cancelado', 'estornado'], true); ?>
    <tr style="<?= $canc ? 'opacity:.55' : '' ?>"><td><a href="<?= url('painel/pedido/' . $o['id']) ?>"><?= e($o['codigo']) ?></a></td><td><?= date_br($o['paid_at']) ?></td><td><?= e($o['paciente']) ?></td>
      <td><span class="st st-<?= order_status_tone($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td><td><?= e($o['forma_pagamento'] ?: '—') ?></td>
      <td class="num"><?= money($o['total']) ?></td><td class="num"><?= money($o['commission_value']) ?> <span class="small muted">(<?= pct($o['commission_pct']) ?>)</span></td><td class="num"><strong><?= $canc ? '—' : money($o['clinic_value']) ?></strong></td></tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="8" class="vazio">Nenhuma venda paga no período.</td></tr><?php endif; ?>
  </tbody></table></div>
<p class="small muted" style="margin-top:12px">O prazo para o dinheiro ficar disponível segue o meio de pagamento: Pix cai em minutos; cartão segue o calendário de recebíveis do gateway (pode antecipar na sua conta do gateway). As tarifas do gateway seguem o contrato de cada um.</p>
