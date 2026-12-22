<div class="cab-pag"><div><h1>Receber das clínicas</h1><p>Comissão dos clientes que pagaram na clínica. O que é pago pelo site já é descontado no split.</p></div>
  <a class="btn" href="<?= url('admin/recebimentos/relatorio') ?>"><?= icon('chart') ?>Relatório de comissões</a></div>
<div class="kpis">
  <div class="kpi destaque"><div class="v"><?= money($tot['aberto']) ?></div><div class="r">a receber</div></div>
  <div class="kpi"><div class="v" style="<?= $tot['vencido'] > 0 ? 'color:var(--vermelho)' : '' ?>"><?= money($tot['vencido']) ?></div><div class="r">vencido</div></div>
  <div class="kpi"><div class="v"><?= money($tot['mes']) ?></div><div class="r">recebido neste mês</div></div>
  <div class="kpi"><div class="v"><?= $tot['inad'] ?></div><div class="r">clínica<?= $tot['inad'] === 1 ? '' : 's' ?> inadimplente<?= $tot['inad'] === 1 ? '' : 's' ?></div></div>
</div>
<div class="periodo">
  <?php foreach (['pendentes' => 'Pendentes', 'vencidos' => 'Vencidos', 'pagos' => 'Quitados', 'todos' => 'Todos'] as $k => $v): ?><a class="aba<?= $st === $k ? ' ativo' : '' ?>" href="<?= url('admin/recebimentos', ['status' => $k] + ($cid ? ['clinica' => $cid] : [])) ?>"><?= $v ?></a><?php endforeach; ?>
  <form style="margin:0"><input type="hidden" name="status" value="<?= e($st) ?>"><select name="clinica" data-autosubmit aria-label="Clínica"><option value="">Todas as clínicas</option><?php foreach ($clinicas as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $cid === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?></select></form>
</div>
<div class="tabela-wrap"><table class="tabela"><thead><tr><th>Nº</th><th>Clínica</th><th>Período</th><th>Vencimento</th><th>Situação</th><th class="num">Comissão</th><th class="num">Saldo</th><th></th></tr></thead><tbody>
  <?php foreach ($list as $f): $s = Fechamento::situacao($f); $saldo = Fechamento::saldo($f); ?>
  <tr><td><?= (int)$f['id'] ?></td><td><a href="<?= url('admin/clinicas/' . $f['clinic_id']) ?>"><?= e($f['clinica']) ?></a><?= (int)$f['inadimplente'] ? ' <span class="st st-bad">Inadimplente</span>' : '' ?></td>
    <td><?= date_br($f['de'], false) ?> a <?= date_br($f['ate'], false) ?><br><span class="small muted"><?= e(Periodo::TIPOS[$f['ciclo']] ?? '') ?>, <?= (int)$f['qtd'] ?> atend.</span></td><td><?= date_br($f['vencimento'], false) ?></td>
    <td><span class="st st-<?= Fechamento::tone($s) ?>"><?= Fechamento::label($s) ?></span></td><td class="num"><?= money($f['total_comissao']) ?></td><td class="num"><strong><?= money($saldo) ?></strong></td>
    <td><a class="btn btn-sm <?= $saldo > 0 ? 'btn-verde' : 'btn-linha' ?>" href="<?= url('admin/recebimentos/' . $f['id']) ?>"><?= $saldo > 0 ? 'Dar baixa' : 'Ver' ?></a></td></tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="8" class="vazio">Nenhum fechamento aqui.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="grid-2" style="gap:16px;align-items:start;margin-top:22px">
  <div class="caixa"><h3>Comissões ainda não fechadas</h3>
    <p class="small muted">O fechamento sai sozinho quando termina a semana, a quinzena ou o mês de cada clínica.</p>
    <?php if (!$aFechar): ?><p class="muted" style="margin:0">Nenhuma comissão esperando fechamento.</p><?php endif; ?>
    <?php foreach ($aFechar as $c): ?><div class="resumo-linha" style="align-items:center"><span><strong><?= e($c['nome']) ?></strong><br><span class="small muted"><?= e(Periodo::TIPOS[$c['fechamento_ciclo']] ?? '') ?>, <?= (int)$c['n'] ?> atend., <?= money($c['v']) ?></span></span>
      <form method="post" action="<?= url('admin/recebimentos/fechar') ?>" data-confirm="Fechar agora e avisar a clínica?"><?= csrf_field() ?><input type="hidden" name="clinica" value="<?= (int)$c['id'] ?>"><button class="btn btn-linha btn-sm">Fechar agora</button></form></div><?php endforeach; ?>
  </div>
  <form class="caixa" method="post" action="<?= url('admin/recebimentos/regras') ?>"><?= csrf_field() ?>
    <h3>Regras de cobrança</h3>
    <div class="grid-2"><div class="campo"><label for="prazo">Dias para pagar</label><input id="prazo" type="number" name="prazo" min="0" max="60" value="<?= Fechamento::prazo() ?>"></div>
      <div class="campo"><label for="suspende">Suspender após (dias)</label><input id="suspende" type="number" name="suspende" min="0" max="180" value="<?= (int)setting('cobranca_suspende_dias', 0) ?>"><div class="ajuda">Dias de atraso. 0 = nunca suspender.</div></div></div>
    <div class="campo"><label for="instr">Como a clínica paga</label><textarea id="instr" name="instrucoes" maxlength="500" placeholder="Ex.: Pix para a chave financeiro@..."><?= e(setting('cobranca_instrucoes', '')) ?></textarea></div>
    <p class="small muted">Venceu sem baixa, a clínica fica inadimplente e para de receber novos clientes. O ciclo de cada uma é escolhido em Clínicas.</p>
    <button class="btn">Salvar regras</button></form>
</div>
