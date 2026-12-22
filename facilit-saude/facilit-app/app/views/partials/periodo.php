<?php /** @var array $p @var string $rota */ $extra ??= []; $u = fn($q) => url($rota, $q + $extra); ?>
<div class="periodo nao-imprimir">
  <?php foreach (Periodo::TIPOS as $k => $v): ?><a class="aba<?= $p['tipo'] === $k ? ' ativo' : '' ?>" href="<?= $u(['tipo' => $k, 'data' => $p['data']]) ?>"><?= $v ?></a><?php endforeach; ?>
  <a class="btn btn-linha btn-sm" href="<?= $u(['tipo' => $p['tipo'], 'data' => $p['anterior']]) ?>" aria-label="Período anterior">‹</a>
  <span class="faixa-data"><?= date_br($p['de'], false) ?> a <?= date_br($p['ate'], false) ?></span>
  <a class="btn btn-linha btn-sm" href="<?= $u(['tipo' => $p['tipo'], 'data' => $p['proximo']]) ?>" aria-label="Próximo período">›</a>
  <a class="btn btn-linha btn-sm" href="<?= $u(['tipo' => $p['tipo'], 'data' => $p['data'], 'exportar' => 'csv']) ?>"><?= icon('doc') ?>Baixar planilha</a>
  <button class="btn btn-linha btn-sm" type="button" data-print>Imprimir</button>
</div>
<p class="so-impressao"><strong>Período:</strong> <?= date_br($p['de'], false) ?> a <?= date_br($p['ate'], false) ?></p>
