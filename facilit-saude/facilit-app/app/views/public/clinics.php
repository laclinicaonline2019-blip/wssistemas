<?php $limpo = array_diff_key($f, ['pagina' => 1, 'aviso' => 1, 'q' => 1, 'ordem' => 1] + ($f['cep'] !== '' ? ['lat' => 1, 'lng' => 1] : [])); $qs = fn(array $o) => url('clinicas', array_filter($o + $limpo, fn($v) => $v !== '')); ?>
<div class="wrap">
  <div class="cab-pag" style="padding-top:24px"><div><h1>Clínicas Parceiras</h1><p>Clínicas, laboratórios e consultórios conferidos pela nossa equipe.</p></div></div>
  <div class="busca-layout" style="padding-top:0">
    <details class="filtros" data-filtros open><summary>Filtrar clínicas</summary>
      <form action="<?= url('clinicas') ?>" data-dependentes="<?= url('buscar/opcoes.json') ?>">
        <div class="campo"><label for="cn">Nome da clínica</label><input id="cn" name="clinica_nome" value="<?= e($f['clinica_nome']) ?>"></div>
        <?php partial('search_fields', ['f' => $f, 'op' => $op, 'categorias' => $categorias]); ?><?php partial('near_fields', ['f' => $f]); ?>
        <button class="btn btn-bloco">Aplicar filtros</button><p style="text-align:center;margin:10px 0 0"><a href="<?= url('clinicas') ?>">Limpar filtros</a></p></form></details>
    <div>
      <?php if ($f['aviso']): ?><div class="flash flash-warn" style="margin-top:0"><?= e($f['aviso']) ?></div><?php endif; ?>
      <p class="muted"><?= $res['total'] ?> clínica<?= $res['total'] === 1 ? '' : 's' ?></p>
      <?php if ($res['items']): ?><div class="clinicas"><?php foreach ($res['items'] as $c) partial('clinic_card', ['c' => $c]); ?></div><?php partial('pages', ['res' => $res, 'qs' => $qs]); ?>
      <?php else: ?><div class="caixa vazio"><?= icon('building') ?><p><strong>Nenhuma clínica encontrada com esses filtros.</strong></p><a class="btn btn-linha" href="<?= url('clinicas') ?>">Ver todas as clínicas</a></div><?php endif; ?>
    </div></div>
</div>
