<div class="cab-pag"><div><h1>Comissões</h1><p>Prioridade: negociada com a clínica &gt; taxa do serviço &gt; padrão. Pedidos já feitos mantêm a comissão da compra.</p></div></div>
<div class="grid-2" style="gap:16px;align-items:start">
  <form class="caixa" method="post" action="<?= url('admin/comissoes') ?>">
    <?= csrf_field() ?>
    <h2>Comissão padrão</h2>
    <p>Hoje: <strong style="font-size:1.4rem"><?= pct($padrao) ?></strong></p>
    <div class="grid-2">
      <div class="campo"><label for="cp">Nova comissão (%)</label><input id="cp" name="comissao_padrao" inputmode="decimal" required value="<?= e(number_format($padrao, 2, ',', '')) ?>"></div>
      <div class="campo"><label for="vg">Vale a partir de</label><input id="vg" type="date" name="vigencia" value="<?= date('Y-m-d', strtotime('+15 days')) ?>" min="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="campo"><label for="mt">Mensagem para as clínicas</label><input id="mt" name="motivo" placeholder="Ex.: reajuste para incluir campanhas de divulgação"></div>
    <p class="small muted">Todas as clínicas sem comissão negociada recebem o aviso no painel na hora. A nova taxa passa a valer na data escolhida.</p>
    <button class="btn">Agendar mudança e avisar clínicas</button>
  </form>
  <div class="caixa">
    <h2>Clínicas com comissão negociada</h2>
    <?php if (!$negociadas): ?><p class="muted">Nenhuma.</p><?php endif; ?>
    <?php foreach ($negociadas as $n): ?><div class="resumo-linha"><a href="<?= url('admin/clinicas/' . $n['id']) ?>"><?= e($n['nome']) ?></a><strong><?= pct($n['commission_pct']) ?></strong></div><?php endforeach; ?>
    <p class="small" style="margin-top:10px">Comissão por serviço: <a href="<?= url('admin/categorias') ?>">Serviços (categorias)</a></p>
  </div>
</div>
<h2 style="margin-top:24px">Histórico de mudanças</h2>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Registrado</th><th>O quê</th><th class="num">De</th><th class="num">Para</th><th>Vigência</th><th>Situação</th><th>Por</th></tr></thead><tbody>
  <?php foreach ($hist as $h): ?><tr><td><?= date_br($h['created_at']) ?></td><td><?= e($h['descricao']) ?></td>
    <td class="num"><?= $h['pct_anterior'] !== null ? pct($h['pct_anterior']) : 'padrão' ?></td><td class="num"><strong><?= $h['pct_novo'] !== null ? pct($h['pct_novo']) : 'padrão' ?></strong></td>
    <td><?= date_br($h['vigencia'], false) ?></td><td><span class="st <?= $h['aplicada'] ? 'st-ok' : 'st-warn' ?>"><?= $h['aplicada'] ? 'Em vigor' : 'Agendada' ?></span></td><td class="small"><?= e($h['admin'] ?? '—') ?></td></tr><?php endforeach; ?>
  <?php if (!$hist): ?><tr><td colspan="7" class="vazio">Nenhuma mudança registrada.</td></tr><?php endif; ?>
  </tbody></table></div>
