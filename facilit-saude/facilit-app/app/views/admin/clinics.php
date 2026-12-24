<div class="cab-pag"><div><h1>Clínicas</h1></div><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn-verde" href="<?= url('admin/clinicas/nova') ?>">+ Cadastrar Clínica Parceira</a>
  <form style="display:flex;gap:8px;flex-wrap:wrap"><input name="q" value="<?= e($q) ?>" placeholder="Nome, CNPJ, cidade ou bairro" aria-label="Buscar" style="width:230px">
    <select name="status" aria-label="Status" style="width:auto"><option value="">Todas</option><?php foreach (['pendente' => 'Pendentes', 'ativa' => 'Ativas', 'suspensa' => 'Suspensas'] as $k => $v): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm">Filtrar</button></form></div></div>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Clínica</th><th>Local</th><th>Status</th><th>No site</th><th class="num">Vendas</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($list as $c): $gw = PaymentGateway::resolveForClinic($c); ?>
    <tr><td><div class="mini-cat<?= $c['matriz'] ? ' sub' : '' ?>"><?php if ($c['logo']): ?><img src="<?= e(upload_url($c['logo'])) ?>" alt="" width="40" height="40"><?php else: ?><span class="avatar" style="width:40px;height:40px;font-size:1rem"><?= e(mb_strtoupper(mb_substr($c['nome'], 0, 1))) ?></span><?php endif; ?><span><a href="<?= url('admin/clinicas/' . $c['id']) ?>"><strong><?= e($c['nome']) ?></strong></a><br><span class="small muted"><?= $c['matriz'] ? 'filial de ' . e($c['matriz']) : e($c['cnpj']) ?></span></span></div></td>
      <td class="small"><?= e($c['cidade'] . '/' . $c['uf']) ?><br><span class="muted"><?= e($c['bairro']) ?></span></td>
      <td><span class="st <?= ['ativa' => 'st-ok', 'pendente' => 'st-warn', 'suspensa' => 'st-bad'][$c['status']] ?? 'st-muted' ?>"><?= e(ucfirst($c['status'])) ?></span><?= (int)$c['inadimplente'] ? ' <span class="st st-bad">Inadimplente</span>' : '' ?><?= $gw ? '' : '<br><span class="small muted">sem recebimento</span>' ?></td>
      <td class="small"><?php foreach ([['ofertas', 'procedimento'], ['promocoes', 'promoção', 'promoções'], ['pacotes', 'pacote'], ['campanhas', 'campanha']] as $x): $q1 = (int)$c[$x[0]]; ?><?= $q1 ?> <?= $q1 === 1 ? $x[1] : ($x[2] ?? $x[1] . 's') ?><br><?php endforeach; ?></td>
      <td class="num"><?= (int)$c['vendas'] ?><?php if (Auth::adminPode('financeiro')): ?><br><span class="small muted"><?= money($c['vendido']) ?></span><?php endif; ?></td>
      <td><form method="post" action="<?= url('admin/gerenciar/' . $c['id']) ?>"><?= csrf_field() ?><button class="btn btn-sm">Gerenciar</button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="6" class="vazio">Nenhuma clínica.</td></tr><?php endif; ?>
  </tbody></table></div>
