<?php /** @var array $local ; $bairros ; $acao ; $f */ $cidades = array_unique(array_filter(array_column($bairros, 'cidade'))); sort($cidades); ?>
<form class="camp-local" method="get" action="<?= url($acao) ?>"><?php foreach ($f ?? [] as $n => $x): ?><input type="hidden" name="<?= e($n) ?>" value="<?= e($x) ?>"><?php endforeach; ?>
  <?= icon('pin', 'ic') ?>
  <select name="cidade" aria-label="Cidade" data-autosubmit><option value="">Todas as cidades</option><?php foreach ($cidades as $x): ?><option <?= $local['cidade'] === $x ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select>
  <select name="bairro" aria-label="Bairro" data-autosubmit><option value="">Todos os bairros</option><?php foreach ($bairros as $b): if ($local['cidade'] !== '' && $b['cidade'] !== $local['cidade']) continue; ?><option value="<?= e($b['bairro']) ?>" <?= $local['bairro'] === $b['bairro'] ? 'selected' : '' ?>><?= e($b['bairro']) ?></option><?php endforeach; ?></select>
  <noscript><button class="btn btn-sm">Aplicar</button></noscript></form>
