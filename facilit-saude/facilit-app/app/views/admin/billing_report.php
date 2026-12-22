<?php $s = fn($k) => array_sum(array_column($l, $k)); ?>
<p class="nao-imprimir"><a href="<?= url('admin/recebimentos') ?>"><?= icon('back', 'ic') ?> Receber das clínicas</a></p>
<div class="cab-pag"><div><h1>Relatório de comissões</h1><p>Por clínica: o que já entrou pelo split e o que a clínica precisa pagar.</p></div></div>
<?php partial('periodo', ['p' => $p, 'rota' => 'admin/recebimentos/relatorio']); ?>
<div class="kpis">
  <div class="kpi destaque"><div class="v"><?= money($s('site_c') + $s('cli_c')) ?></div><div class="r">comissão total do período</div></div>
  <div class="kpi"><div class="v"><?= money($s('site_c')) ?></div><div class="r">retida no split (<?= $s('site_n') ?> vendas no site)</div></div>
  <div class="kpi"><div class="v"><?= money($s('cli_c')) ?></div><div class="r">a cobrar (<?= $s('cli_n') ?> pagos na clínica)</div></div>
  <div class="kpi"><div class="v"><?= money($s('site_v') + $s('cli_v')) ?></div><div class="r">vendido pelas clínicas</div></div>
</div>
<div class="tabela-wrap"><table class="tabela"><thead><tr><th>Clínica</th><th class="num">Vendas no site</th><th class="num">Comissão no split</th><th class="num">Pago na clínica</th><th class="num">Comissão a cobrar</th><th class="num">Comissão total</th><th class="num">Saldo devedor hoje</th></tr></thead><tbody>
  <?php foreach ($l as $r): ?><tr><td><a href="<?= url('admin/recebimentos', ['clinica' => $r['id'], 'status' => 'todos']) ?>"><?= e($r['nome']) ?></a><?= $r['inadimplente'] ? ' <span class="st st-bad">Inadimplente</span>' : '' ?></td>
    <td class="num"><?= money($r['site_v']) ?><br><span class="small muted"><?= $r['site_n'] ?></span></td><td class="num"><?= money($r['site_c']) ?></td><td class="num"><?= money($r['cli_v']) ?><br><span class="small muted"><?= $r['cli_n'] ?></span></td><td class="num"><?= money($r['cli_c']) ?></td><td class="num"><strong><?= money($r['site_c'] + $r['cli_c']) ?></strong></td><td class="num"><?= money($r['saldo']) ?></td></tr><?php endforeach; ?>
  <?php if (!$l): ?><tr><td colspan="7" class="vazio">Nenhuma comissão neste período.</td></tr><?php endif; ?>
</tbody></table></div>
