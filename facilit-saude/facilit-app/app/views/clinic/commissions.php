<div class="cab-pag"><div><h1>Comissões</h1><p>Quanto a Facilit Saúde retém em cada venda, por serviço. Toda mudança é avisada aqui antes de valer; pedidos já feitos mantêm a taxa da compra.</p></div></div>
<?php if ($c['commission_pct'] !== null): ?><div class="flash flash-info">Sua clínica tem comissão negociada de <strong>&nbsp;<?= pct($c['commission_pct']) ?>&nbsp;</strong> em todos os serviços.</div><?php endif; ?>
<div class="grid-2" style="gap:16px;align-items:start">
  <div class="tabela-wrap"><table class="tabela">
    <thead><tr><th>Serviço</th><th class="num">Comissão</th><th>Origem</th></tr></thead>
    <tbody><?php foreach ($tabela as $t): ?><tr><td><?= e($t['categoria']) ?></td><td class="num"><strong><?= pct($t['pct']) ?></strong></td><td class="small muted"><?= e($t['origem']) ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <div class="caixa">
    <h3>Mudanças avisadas</h3>
    <?php if (!$mudancas): ?><p class="muted">Nenhuma mudança de comissão até agora.</p><?php endif; ?>
    <?php foreach ($mudancas as $m): ?>
      <div style="padding:10px 0;border-bottom:1px solid var(--linha)">
        <strong><?= e($m['descricao']) ?></strong>: <?= $m['pct_anterior'] !== null ? pct($m['pct_anterior']) : 'padrão' ?> → <strong><?= $m['pct_novo'] !== null ? pct($m['pct_novo']) : 'padrão' ?></strong>
        <div class="small muted"><?= $m['aplicada'] ? 'Em vigor desde ' : 'Passa a valer em ' ?><?= date_br($m['vigencia'], false) ?> — avisado em <?= date_br($m['created_at'], false) ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
