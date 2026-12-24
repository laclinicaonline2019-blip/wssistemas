<?php /** Lista ligada: Categoria → Procedimento → Estado → Cidade → Bairro. @var array $f ; $op ; $categorias ; $pre */
$sel = function (string $id, string $n, string $vazio, array $l, string $atual) { ?><select id="<?= $id ?>" name="<?= $n ?>" data-dep="<?= $n ?>"><option value=""><?= $vazio ?></option><?php foreach ($l as $v => $t): ?><option value="<?= e((string)$v) ?>" <?= $atual !== '' && $atual === (string)$v ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select><?php };
$l = fn(array $x) => array_combine($x, $x); $p = $pre ?? 'f'; ?>
<div class="campo"><label for="<?= $p ?>c">Categoria</label><?php $sel($p . 'c', 'categoria', 'Todas', array_column($categorias, 'rotulo', 'slug'), $f['categoria']); ?></div>
<div class="campo"><label for="<?= $p ?>pr">Procedimento</label><?php $sel($p . 'pr', 'procedimento', 'Todos', array_column($op['procedimentos'], 'nome', 'slug'), $f['procedimento']); ?></div>
<div class="campo"><label for="<?= $p ?>uf">Estado</label><?php $sel($p . 'uf', 'uf', 'Todos', $l($op['ufs']), $f['uf']); ?></div>
<div class="campo"><label for="<?= $p ?>ci">Cidade</label><?php $sel($p . 'ci', 'cidade', 'Todas', $l($op['cidades']), $f['cidade']); ?></div>
<div class="campo"><label for="<?= $p ?>b">Bairro</label><?php $sel($p . 'b', 'bairro', 'Todos', $l($op['bairros']), $f['bairro']); ?></div>
