<?php $ms = strtotime($mes . '-01'); $u = fn($q) => url('admin/conciliacao', $q + ['mes' => $mes, 'ver' => $ver]);
$sit = ['ok' => ['st-ok', 'Confere'], 'pendente' => ['st-warn', 'Em andamento'], 'divergente' => ['st-bad', 'Divergente']];
$forma = ['PIX' => 'Pix', 'BOLETO' => 'Boleto', 'CREDIT_CARD' => 'Cartão', 'UNDEFINED' => 'A escolher']; $corrige = ['pagar' => 'Marcar como pago', 'estornar' => 'Marcar como estornado', 'cancelar' => 'Cancelar cobrança']; ?>
<div class="cab-pag"><div><h1>Conciliação</h1><p>Cada pedido pago pelo site comparado com a cobrança no Asaas.<?= $ultima ? ' Última conferência: ' . date_br($ultima) . '.' : '' ?></p></div>
  <?php if ($pronto): ?><form method="post" action="<?= url('admin/conciliacao') ?>"><?= csrf_field() ?><input type="hidden" name="mes" value="<?= e($mes) ?>"><button class="btn">Conferir agora</button></form><?php endif; ?></div>
<?php if (!$pronto): ?><div class="flash flash-warn"><span>Cadastre a chave do Asaas em <a href="<?= url('admin/configuracoes') ?>">Pagamentos e ajustes</a>.</span></div><?php endif; ?>
<div class="periodo nao-imprimir"><a class="btn btn-linha btn-sm" href="<?= $u(['mes' => date('Y-m', strtotime('-1 month', $ms))]) ?>" aria-label="Mês anterior">‹</a><span class="faixa-data"><?= date('m/Y', $ms) ?></span><a class="btn btn-linha btn-sm" href="<?= $u(['mes' => date('Y-m', strtotime('+1 month', $ms))]) ?>" aria-label="Próximo mês">›</a>
  <?php foreach (['todos' => 'Todos', 'atencao' => 'Precisa de atenção', 'divergente' => 'Divergentes', 'ok' => 'Conferem'] as $k => $n): ?><a class="aba<?= $ver === $k ? ' ativo' : '' ?>" href="<?= $u(['ver' => $k]) ?>"><?= $n ?></a><?php endforeach; ?>
  <a class="btn btn-linha btn-sm" href="<?= $u(['exportar' => 'csv']) ?>"><?= icon('doc') ?>Baixar planilha</a><button class="btn btn-linha btn-sm" type="button" data-print>Imprimir</button></div>
<div class="kpis" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">
  <div class="kpi"><div class="v"<?= $tot['div_n'] ? ' style="color:var(--vermelho)"' : '' ?>><?= (int)$tot['div_n'] ?></div><div class="r">divergência<?= (int)$tot['div_n'] === 1 ? '' : 's' ?> para resolver, em <?= (int)$tot['n'] ?> conferidos</div></div>
  <div class="kpi"><div class="v"><?= money($tot['valor']) ?></div><div class="r">pago pelos clientes</div></div>
  <div class="kpi"><div class="v"><?= money($tot['repasse']) ?></div><div class="r">parte das clínicas</div></div>
  <div class="kpi"><div class="v"><?= money($tot['tarifa']) ?></div><div class="r">tarifas do Asaas</div></div>
  <div class="kpi destaque"><div class="v"><?= money($tot['liquido']) ?></div><div class="r">comissão líquida da Facilit</div></div>
</div>
<div class="tabela-wrap"><table class="tabela"><thead><tr><th>Pedido</th><th>Resultado</th><th class="num">Pago</th><th class="num">Clínica</th><th class="num">Tarifa</th><th class="num">Líquido</th><th></th></tr></thead><tbody>
  <?php foreach ($list as $r): $visto = $r['situacao'] === 'divergente' && $r['visto_em']; ?><tr>
    <td><?php if ($r['order_id']): ?><a href="<?= url('admin/pedidos/' . $r['order_id']) ?>"><?= e($r['codigo']) ?></a><?php else: ?><?= e($r['codigo']) ?><?php endif; ?><br><span class="small muted"><?= date_br($r['data'], false) ?><?= $r['clinica'] ? ', ' . e($r['clinica']) : '' ?></span></td>
    <td style="min-width:230px"><span class="st <?= $visto ? 'st-muted' : $sit[$r['situacao']][0] ?>"><?= $visto ? 'Resolvido' : $sit[$r['situacao']][1] ?></span><br><span class="small"><?= e($r['detalhe']) ?></span></td>
    <td class="num"><?= money($r['valor']) ?><br><span class="small muted"><?= e($forma[$r['forma']] ?? '') ?></span></td><td class="num"><?= money($r['repasse']) ?></td><td class="num"><?= money($r['tarifa']) ?></td><td class="num"><strong><?= money($r['liquido']) ?></strong></td>
    <td><?php if ($r['situacao'] !== 'ok' && !$visto): ?><form method="post" action="<?= url('admin/conciliacao/' . $r['id']) ?>" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrf_field() ?>
      <?php if ($r['acao']): ?><button class="btn btn-sm" name="acao" value="corrigir"><?= $corrige[$r['acao']] ?></button><?php endif; ?>
      <?php if ($r['order_id']): ?><button class="btn btn-linha btn-sm" name="acao" value="conferir">Conferir</button><?php endif; ?>
      <?php if ($r['situacao'] === 'divergente'): ?><button class="btn btn-linha btn-sm" name="acao" value="ciente">Já resolvi</button><?php endif; ?></form><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="7" class="vazio"><?= $tot['n'] ? 'Nada nesta lista.' : 'Nenhum pedido conferido neste mês. Clique em Conferir agora.' ?></td></tr><?php endif; ?></tbody></table></div>
<p class="small muted" style="margin-top:12px">Os valores vêm do Asaas.<?= (float)$tot['fora'] ? ' Pagamentos sem pedido no sistema (' . money($tot['fora']) . ') não entram nos totais.' : '' ?> Vendas pelo Mercado Pago e pela Cielo não entram aqui.</p>
