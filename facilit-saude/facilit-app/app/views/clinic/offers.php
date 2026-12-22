<div class="cab-pag">
  <div><h1>Procedimentos e preços</h1><p>O que a sua clínica vende na Facilit Saúde. Vagas vazias = sem limite.</p></div>
  <a class="btn btn-verde" href="<?= url('painel/ofertas/nova') ?>"><?= icon('plus') ?>Novo procedimento</a>
</div>
<?php if (!$list): ?>
  <div class="caixa vazio"><?= icon('tag') ?><p><strong>Nenhum procedimento cadastrado.</strong></p><p>Cadastre consultas, exames ou pacotes com o preço Facilit e as vagas disponíveis.</p><a class="btn btn-verde" href="<?= url('painel/ofertas/nova') ?>">Cadastrar o primeiro</a></div>
<?php else: ?>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Procedimento</th><th>Serviço</th><th class="num">Balcão</th><th class="num">Facilit</th><th class="num">Vagas</th><th class="num">Vendidos</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($list as $o): $off = discount_pct((float)$o['preco_cheio'], (float)$o['preco']); ?>
    <tr style="<?= $o['ativo'] ? '' : 'opacity:.6' ?>">
      <td><a href="<?= url('painel/ofertas/' . $o['id'] . '/editar') ?>"><strong><?= e($o['titulo']) ?></strong></a><?= $o['medico'] ? '<br><span class="small muted">' . e($o['medico']) . '</span>' : '' ?></td>
      <td class="small"><?= e($o['categoria']) ?></td>
      <td class="num muted"><?= money($o['preco_cheio']) ?></td>
      <td class="num"><strong><?= money($o['preco']) ?></strong><?= $off ? '<br><span class="off" style="margin:0">' . $off . '% OFF</span>' : '' ?></td>
      <td class="num"><?= $o['estoque'] === null ? '∞' : ((int)$o['estoque'] === 0 ? '<span class="vagas">esgotado</span>' : (int)$o['estoque']) ?></td>
      <td class="num"><?= (int)$o['vendidos'] ?></td>
      <td><span class="st <?= $o['ativo'] ? 'st-ok' : 'st-muted' ?>"><?= $o['ativo'] ? 'À venda' : 'Pausado' ?></span></td>
      <td style="white-space:nowrap">
        <form method="post" action="<?= url('painel/ofertas/' . $o['id'] . '/alternar') ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-linha btn-sm"><?= $o['ativo'] ? 'Pausar' : 'Ativar' ?></button></form>
        <form method="post" action="<?= url('painel/ofertas/' . $o['id'] . '/duplicar') ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-linha btn-sm" title="Duplicar"><?= icon('copy', 'ic') ?></button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
