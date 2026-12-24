<div class="cab-pag">
  <div><h1>Procedimentos e preços</h1><p>O que a sua clínica vende na Facilit Saúde. Vagas vazias = sem limite.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn-verde" href="<?= url('painel/ofertas/nova') ?>"><?= icon('plus') ?>Novo procedimento</a><a class="btn btn-linha" href="<?= url('painel/ofertas/nova', ['tipo' => 'pacote']) ?>">Novo pacote</a><a class="btn btn-linha" href="<?= url('painel/ofertas/nova', ['tipo' => 'sessoes']) ?>">Pacote de sessões</a><a class="btn btn-linha" href="<?= url('painel/importar') ?>">Importar planilha</a></div>
</div>
<div class="abas"><a class="aba" href="<?= url('painel/ofertas') ?>"<?= $tipo ? '' : ' aria-current="page"' ?>>Tudo</a><?php foreach (Ofertas::TIPOS as $k => $n): ?><a class="aba" href="<?= url('painel/ofertas', ['tipo' => $k]) ?>"<?= $tipo === $k ? ' aria-current="page"' : '' ?>><?= $n ?></a><?php endforeach; ?></div>
<?php if (!$list): ?>
  <div class="caixa vazio"><?= icon('tag') ?><p><strong>Nenhum procedimento cadastrado.</strong></p><p>Cadastre consultas, exames ou pacotes com o preço Facilit e as vagas disponíveis.</p><a class="btn btn-verde" href="<?= url('painel/ofertas/nova') ?>">Cadastrar o primeiro</a></div>
<?php else: ?>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Procedimento</th><th>Serviço</th><th class="num">Balcão</th><th class="num">Facilit</th><th class="num">Vagas</th><th class="num">Vendidos</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($list as $o): $off = discount_pct((float)$o['preco_cheio'], (float)$o['preco']); ?>
    <tr style="<?= $o['ativo'] ? '' : 'opacity:.6' ?>">
      <td><a href="<?= url('painel/ofertas/' . $o['id'] . '/editar') ?>"><strong><?= e($o['titulo']) ?></strong></a><?= $o['medico'] ? '<br><span class="small muted">' . e($o['medico']) . '</span>' : '' ?><?php if ($o['preco_normal'] !== null): ?><br><span class="st st-ok">Promoção até <?= date_br($o['promo_fim'], false) ?></span><?php elseif ($o['promo_preco'] !== null && $o['promo_inicio'] > now()): ?><br><span class="st st-info">Promoção começa em <?= date_br($o['promo_inicio'], false) ?></span><?php endif; ?></td>
      <td class="small"><?= e($o['categoria']) ?></td>
      <td class="num muted"><?= money($o['preco_cheio']) ?></td>
      <td class="num"><strong><?= money($o['preco']) ?></strong><?= $off ? '<br><span class="off" style="margin:0">' . $off . '% OFF</span>' : '' ?></td>
      <td class="num"><?= $o['estoque'] === null ? '∞' : ((int)$o['estoque'] === 0 ? '<span class="vagas">esgotado</span>' : (int)$o['estoque']) ?></td>
      <td class="num"><?= (int)$o['vendidos'] ?></td>
      <td><?php [$t, $s] = !$o['ativo'] ? ['Pausado', 'muted'] : (!(int)$o['cat_ativo'] || $o['proc_status'] === 'pendente' ? ['Em aprovação no catálogo', 'warn'] : ($o['proc_status'] === 'recusado' ? ['Não aprovado no catálogo', 'bad'] : ($o['proc_ativo'] !== null && !(int)$o['proc_ativo'] ? ['Desativado no catálogo', 'muted'] : ($o['habilitacao'] === 'pendente' ? ['Conferindo habilitação', 'warn'] : ($o['habilitacao'] === 'recusada' ? ['Habilitação não aceita', 'bad'] : ['À venda', 'ok']))))); ?><span class="st st-<?= $s ?>"><?= $t ?></span></td>
      <td style="white-space:nowrap">
        <form method="post" action="<?= url('painel/ofertas/' . $o['id'] . '/alternar') ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-linha btn-sm"><?= $o['ativo'] ? 'Pausar' : 'Ativar' ?></button></form>
        <form method="post" action="<?= url('painel/ofertas/' . $o['id'] . '/duplicar') ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-linha btn-sm" title="Duplicar"><?= icon('copy', 'ic') ?></button></form>
        <?php if (!(int)$o['hist']): ?><form method="post" action="<?= url('painel/ofertas/' . $o['id'] . '/excluir') ?>" style="display:inline" data-confirm="Excluir este procedimento? Ele nunca foi vendido."><?= csrf_field() ?><button class="btn btn-perigo btn-sm" title="Excluir" aria-label="Excluir"><?= icon('trash', 'ic') ?></button></form><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
