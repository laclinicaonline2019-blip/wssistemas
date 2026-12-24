<?php /** @var array $s resumo de Reviews::summary() */ if ((int)$s['n'] === 0): ?>
  <div class="caixa"><p class="muted" style="margin:0">Ainda sem avaliações. As avaliações aparecem depois que os pacientes são atendidos.</p></div>
<?php else: $max = max($s['dist']) ?: 1; ?>
  <div class="caixa aval-resumo">
    <div class="aval-geral">
      <div class="n"><?= number_format((float)$s['geral'], 1, ',', '') ?></div>
      <div class="estrelas" style="font-size:1.2rem"><?= stars((float)$s['geral']) ?></div>
      <div class="small muted"><?= (int)$s['n'] ?> <?= (int)$s['n'] === 1 ? 'avaliação verificada' : 'avaliações verificadas' ?></div>
      <div class="small" style="color:var(--verde-esc);font-weight:700;margin-top:6px"><?= (int)round((float)$s['recomenda'] * 100) ?>% recomendam</div>
    </div>
    <div>
      <?php for ($i = 5; $i >= 1; $i--): ?>
        <div class="barra-linha"><span><?= $i ?> estrela<?= $i > 1 ? 's' : '' ?></span><span class="barra"><i style="width:<?= round($s['dist'][$i] / $max * 100) ?>%"></i></span><span class="muted"><?= $s['dist'][$i] ?></span></div>
      <?php endfor; ?>
    </div>
    <div>
      <?php foreach (Reviews::CRITERIOS as $k => $lbl): if ($s[$k] === null) continue; ?>
        <div class="barra-linha" style="grid-template-columns:1fr 70px 30px"><span class="small"><?= e($lbl) ?></span><span class="barra verde"><i style="width:<?= round((float)$s[$k] / 5 * 100) ?>%"></i></span><strong class="small"><?= number_format((float)$s[$k], 1, ',', '') ?></strong></div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
