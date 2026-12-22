<div class="cab-pag"><div><h1>Clínicas</h1></div>
  <form style="display:flex;gap:8px"><input name="q" value="<?= e($q) ?>" placeholder="Nome, CNPJ ou bairro" aria-label="Buscar">
    <select name="status" aria-label="Status" style="width:auto"><option value="">Todas</option><?php foreach (['pendente' => 'Pendentes', 'ativa' => 'Ativas', 'suspensa' => 'Suspensas'] as $k => $v): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm">Filtrar</button></form></div>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Clínica</th><th>Bairro</th><th>Status</th><th>Recebimento</th><th class="num">Comissão</th><th class="num">Ofertas</th><th class="num">Vendido</th><th class="num">Nota</th></tr></thead>
  <tbody>
  <?php foreach ($list as $c): $gw = PaymentGateway::resolveForClinic($c); ?>
    <tr><td><a href="<?= url('admin/clinicas/' . $c['id']) ?>"><strong><?= e($c['nome']) ?></strong></a><br><span class="small muted"><?= e($c['cnpj']) ?></span></td>
      <td><?= e($c['bairro']) ?></td>
      <td><span class="st <?= ['ativa' => 'st-ok', 'pendente' => 'st-warn', 'suspensa' => 'st-bad'][$c['status']] ?? 'st-muted' ?>"><?= e(ucfirst($c['status'])) ?></span><?= (int)$c['inadimplente'] ? ' <span class="st st-bad">Inadimplente</span>' : '' ?></td>
      <td><?= $gw ? e(gateway_label($gw)) : '<span class="muted">—</span>' ?></td>
      <td class="num"><?= $c['commission_pct'] !== null ? pct($c['commission_pct']) . ' <span class="small muted">negociada</span>' : '<span class="muted">padrão</span>' ?></td>
      <td class="num"><?= (int)$c['ofertas'] ?></td><td class="num"><?= money($c['vendido']) ?></td>
      <td class="num"><?= (int)$c['rating_count'] ? number_format((float)$c['rating_avg'], 1, ',', '') . '★' : '—' ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="8" class="vazio">Nenhuma clínica.</td></tr><?php endif; ?>
  </tbody></table></div>
