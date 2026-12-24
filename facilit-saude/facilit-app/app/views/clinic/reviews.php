<div class="cab-pag"><div><h1>Avaliações</h1><p>Só pacientes atendidos podem avaliar. Suas respostas aparecem em público, logo abaixo de cada avaliação.</p></div>
  <div class="abas" style="margin:0">
    <a class="aba<?= $filtro === '' ? ' ativo' : '' ?>" href="<?= url('painel/avaliacoes') ?>">Todas</a>
    <a class="aba<?= $filtro === 'sem_resposta' ? ' ativo' : '' ?>" href="<?= url('painel/avaliacoes', ['filtro' => 'sem_resposta']) ?>">Sem resposta</a>
    <a class="aba<?= $filtro === 'baixas' ? ' ativo' : '' ?>" href="<?= url('painel/avaliacoes', ['filtro' => 'baixas']) ?>">Notas baixas</a>
  </div></div>
<?php partial('review_summary', ['s' => $resumo]); ?>
<div class="caixa">
  <?php if (!$list): ?><div class="vazio"><?= icon('star') ?>Nenhuma avaliação aqui.</div><?php endif; ?>
  <?php foreach ($list as $r): ?>
    <div class="aval">
      <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div><span class="estrelas"><?= stars((float)$r['nota']) ?></span> <strong><?= number_format((float)$r['nota'], 1, ',', '') ?></strong> — <?= e(Reviews::publicName($r['nome'])) ?> <span class="small muted">pedido <?= e($r['codigo']) ?>, <?= date_br($r['created_at'], false) ?></span></div>
        <?php if ($r['oculta']): ?><span class="st st-muted">Oculta pela moderação<?= $r['motivo_oculta'] ? ': ' . e($r['motivo_oculta']) : '' ?></span><?php endif; ?>
      </div>
      <div class="crit"><?php foreach (Reviews::CRITERIOS as $k => $lbl): if ($r[$k] === null) continue; ?><span><?= e($lbl) ?>: <?= (int)$r[$k] ?>★</span><?php endforeach; ?><span><?= $r['recomenda'] ? 'Recomenda' : 'Não recomenda' ?></span></div>
      <?php if ($r['comentario']): ?><p style="margin:8px 0 0"><?= e($r['comentario']) ?></p><?php endif; ?>
      <form method="post" action="<?= url('painel/avaliacoes/' . $r['id'] . '/responder') ?>" style="margin-top:10px">
        <?= csrf_field() ?>
        <textarea name="resposta" maxlength="1000" placeholder="Responda com educação: agradeça, explique e diga o que vai melhorar." style="min-height:70px" aria-label="Resposta pública"><?= e($r['resposta']) ?></textarea>
        <button class="btn btn-sm" style="margin-top:6px"><?= $r['resposta'] ? 'Atualizar resposta' : 'Publicar resposta' ?></button>
        <?php if ($r['respondida_em']): ?><span class="small muted">respondida em <?= date_br($r['respondida_em'], false) ?></span><?php endif; ?>
      </form>
    </div>
  <?php endforeach; ?>
</div>
