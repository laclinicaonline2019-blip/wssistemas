<?php $fin = Auth::adminPode('financeiro'); if ($fin): ?><?php if ($est = Orders::pendingRefunds()): ?><div class="flash flash-erro"><span><strong>Falta devolver dinheiro ao cliente.</strong> Entre no painel do gateway e autorize ou faça o estorno:
  <?php foreach ($est as $x): ?><a href="<?= url('admin/pedidos/' . $x['id']) ?>"><?= e($x['codigo']) ?></a> (<?= e($x['paciente']) ?>, <?= money($x['total']) ?><?= ['estorno_autorizar' => ', autorizar no Asaas com SMS ou Token', 'estorno_andamento' => ', em processamento no Asaas'][$x['gateway_status']] ?? '' ?>) <?php endforeach; ?></span></div><?php endif; ?>
<?php if ($sem = Orders::withoutCharge()): ?><div class="flash flash-erro"><span><strong>Cliente sem conseguir pagar.</strong> O gateway recusou a cobrança. Confira a carteira da clínica, se o split está ligado e se a comissão cobre a tarifa:
  <?php foreach ($sem as $x): ?><a href="<?= url('admin/pedidos/' . $x['id']) ?>"><?= e($x['codigo']) ?></a> (<?= e($x['clinica']) ?>, <?= money($x['total']) ?>) <?php endforeach; ?></span></div><?php endif; ?><?php endif; ?>
<div class="cab-pag"><div><h1>Visão geral</h1><p><?= ucfirst(strftime_br()) ?></p></div></div>
<?php if (setting('modo_demo', '0') === '1'): ?><div class="flash flash-warn">Modo demonstração ligado: pagamentos são simulados. Desligue em <a href="<?= url('admin/configuracoes') ?>">&nbsp;Pagamentos e ajustes&nbsp;</a> antes de abrir ao público.</div><?php endif; ?>
<?php if ($fin): ?><div class="kpis">
  <div class="kpi"><div class="v"><?= money($k['gmv']) ?></div><div class="r">vendido no mês (<?= (int)$k['n'] ?> pedidos)</div></div>
  <div class="kpi destaque"><div class="v"><?= money($k['receita']) ?></div><div class="r">comissão da plataforma no mês</div></div>
  <div class="kpi"><div class="v"><?= $totais['clinicas'] ?></div><div class="r">clínicas ativas, <?= $totais['ofertas'] ?> ofertas</div></div>
  <div class="kpi"><div class="v"><?= $totais['pacientes'] ?></div><div class="r">pacientes cadastrados</div></div>
</div><?php endif; ?>
<div class="quadro-ind"><?php foreach ($quadro as $grupo => $l): if (!$fin && in_array($grupo, ['Vendas', 'Financeiro'], true)) continue; ?><div class="caixa"><h3><?= e($grupo) ?></h3><?php foreach ($l as [$r, $x, $link]): ?><div class="resumo-linha"><span><?= $link && Auth::adminMenu('/' . strtok($link, '?')) ? '<a href="' . url($link) . '">' . e($r) . '</a>' : e($r) ?></span><strong><?= e((string)$x) ?></strong></div><?php endforeach; ?></div><?php endforeach; ?></div><p class="small muted">Números do mês atual, quando dependem de período.</p>
<?php if ($totais['parados']): ?><div class="flash flash-erro"><?= $totais['parados'] ?> pedido(s) pago(s) há mais de 24h sem a clínica aceitar. <a href="<?= url('admin/pedidos', ['status' => 'pago']) ?>">&nbsp;Ver pedidos</a></div><?php endif; ?>

<?php if ($porDia && $fin): $max = max(array_map(fn($d) => (float)$d['gmv'], $porDia)) ?: 1; ?>
<div class="caixa">
  <h3>Vendas nos últimos 30 dias</h3>
  <div style="display:flex;align-items:flex-end;gap:4px;height:140px;margin-top:10px" role="img" aria-label="Gráfico de vendas por dia">
    <?php foreach ($porDia as $d): ?><div title="<?= date_br($d['dia'], false) ?>: <?= money($d['gmv']) ?> (comissão <?= money($d['receita']) ?>)" style="flex:1;background:var(--azul);border-radius:4px 4px 0 0;height:<?= max(3, round((float)$d['gmv'] / $max * 100)) ?>%"></div><?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="grid-2" style="gap:16px;align-items:start">
  <div class="caixa">
    <h3>Clínicas aguardando aprovação</h3>
    <?php if (!$pend): ?><p class="muted">Nenhuma.</p><?php endif; ?>
    <?php foreach ($pend as $c): ?><div class="resumo-linha"><a href="<?= url('admin/clinicas/' . $c['id']) ?>"><strong><?= e($c['nome']) ?></strong></a><span class="small muted"><?= e($c['bairro']) ?>, <?= date_br($c['created_at'], false) ?></span></div><?php endforeach; ?>
    <?php if ($novosServicos): ?>
      <h3 style="margin-top:18px">Sugestões das clínicas para o catálogo</h3>
      <?php foreach ($novosServicos as $s): ?><div class="resumo-linha"><span><strong><?= e($s['nome']) ?></strong> <span class="small muted">por <?= e($s['clinica'] ?? '—') ?></span></span></div><?php endforeach; ?>
      <p class="small"><a href="<?= url('admin/procedimentos', ['status' => 'pendente']) ?>">Procedimentos</a>, <a href="<?= url('admin/categorias') ?>">categorias</a></p>
    <?php endif; ?>
  </div>
  <div class="caixa">
    <h3>Últimos pedidos</h3>
    <?php foreach ($ultimos as $o): ?>
      <div class="resumo-linha"><a href="<?= url('admin/pedidos/' . $o['id']) ?>"><?= e($o['codigo']) ?></a><span class="small"><?= e($o['clinica']) ?></span><span class="st st-<?= order_status_tone($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></div>
    <?php endforeach; ?>
  </div>
</div>
