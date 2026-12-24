<?php /** @var array $r */ ?>
<div class="aval">
  <div><span class="estrelas"><?= stars((float)$r['nota']) ?></span> <strong><?= number_format((float)$r['nota'], 1, ',', '') ?></strong>
    — <strong><?= e(Reviews::publicName($r['nome'])) ?></strong> <span class="verificada"><?= icon('check') ?><?= e(Reviews::SELO) ?></span>
    <span class="small muted"><?= date_br($r['created_at'], false) ?></span></div>
  <?php if (!empty($r['servico'])): ?><div class="small muted">Fez: <?= e($r['servico']) ?></div><?php endif; ?>
  <div class="crit"><?php foreach (Reviews::CRITERIOS as $k => $lbl): if ($r[$k] === null) continue; ?><span><?= e($lbl) ?> <?= (int)$r[$k] ?>★</span><?php endforeach; ?></div>
  <?php if ($r['comentario']): ?><p style="margin:8px 0 0"><?= nl2br(e($r['comentario'])) ?></p><?php endif; ?>
  <?php if ($r['resposta']): ?><div class="resposta"><strong>Resposta da clínica</strong><?= $r['respondida_em'] ? ' <span class="small muted">' . date_br($r['respondida_em'], false) . '</span>' : '' ?><br><?= nl2br(e($r['resposta'])) ?></div><?php endif; ?>
</div>
