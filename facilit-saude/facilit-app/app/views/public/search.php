<?php
$qs = fn(array $over) => url('buscar', array_filter(array_merge(array_diff_key($f, ['pagina' => 1]), $over), fn($v) => $v !== '' && $v !== null));
$ativos = [];
if ($f['q']) $ativos['q'] = '“' . $f['q'] . '”';
if ($cat) $ativos['categoria'] = $cat['nome'];
if ($f['especialidade']) foreach ($especialidades as $s) if ((string)$s['id'] === (string)$f['especialidade']) $ativos['especialidade'] = $s['nome'];
if ($f['bairro']) $ativos['bairro'] = $f['bairro'];
if ($f['medico']) $ativos['medico'] = 'Médico: ' . $f['medico'];
?>
<div class="wrap">
  <div class="busca-layout">
    <details class="filtros" data-filtros open><summary>Filtrar resultados</summary>
    <form action="<?= url('buscar') ?>">
      <div class="campo"><label for="fq">Procurar</label><input id="fq" name="q" value="<?= e($f['q']) ?>" placeholder="Ex.: hemograma"></div>
      <div class="campo"><label for="fc">Categoria</label>
        <select id="fc" name="categoria"><option value="">Todas</option>
          <?php foreach ($categorias as $c): ?><option value="<?= e($c['slug']) ?>" <?= $f['categoria'] === $c['slug'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="campo"><label for="fe">Especialidade</label>
        <select id="fe" name="especialidade"><option value="">Todas</option>
          <?php foreach ($especialidades as $s): ?><option value="<?= $s['id'] ?>" <?= (string)$f['especialidade'] === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="campo"><label for="fb">Bairro</label>
        <select id="fb" name="bairro"><option value="">Todos</option>
          <?php foreach ($bairros as $b): ?><option value="<?= e($b['bairro']) ?>" <?= $f['bairro'] === $b['bairro'] ? 'selected' : '' ?>><?= e($b['bairro']) ?> (<?= (int)$b['total'] ?>)</option><?php endforeach; ?>
        </select></div>
      <div class="campo"><label for="fm">Médico</label><input id="fm" name="medico" value="<?= e($f['medico']) ?>" placeholder="Nome do médico"></div>
      <?php if (Auth::check()): ?>
      <div class="campo"><label for="fp">Preço até (R$)</label><input id="fp" name="preco_max" inputmode="decimal" value="<?= e($f['preco_max']) ?>"></div>
      <?php endif; ?>
      <input type="hidden" name="ordem" value="<?= e($f['ordem']) ?>">
      <button class="btn btn-bloco">Aplicar filtros</button>
      <?php if ($ativos): ?><p style="text-align:center;margin:10px 0 0"><a href="<?= url('buscar') ?>">Limpar filtros</a></p><?php endif; ?>
    </form>
    </details>

    <div>
      <?php if ($ativos): ?>
      <div class="chips"><?php foreach ($ativos as $k => $label): ?>
        <span class="chip"><?= e($label) ?> <a href="<?= $qs([$k => '']) ?>" aria-label="Remover filtro"><?= icon('x', 'ic') ?></a></span>
      <?php endforeach; ?></div>
      <?php endif; ?>

      <?php if ($sugeridas): ?>
        <h2 style="font-size:1.15rem">Clínicas sugeridas para você</h2>
        <div class="clinicas" style="margin-bottom:24px"><?php foreach ($sugeridas as $c) partial('clinic_card', ['c' => $c]); ?></div>
      <?php endif; ?>

      <div class="resultado-topo">
        <h1 style="font-size:1.35rem;margin:0"><?= e($cat['nome'] ?? 'Ofertas') ?> <span class="muted" style="font-weight:400;font-size:1rem"><?= $res['total'] ?> resultado<?= $res['total'] === 1 ? '' : 's' ?></span></h1>
        <form action="<?= url('buscar') ?>" style="display:flex;gap:8px;align-items:center">
          <?php foreach (array_diff_key($f, ['ordem' => 1, 'pagina' => 1]) as $k => $v): if ($v !== '') : ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
          <label for="ord" style="margin:0;white-space:nowrap">Ordenar por</label>
          <select id="ord" name="ordem" data-autosubmit style="width:auto">
            <?php foreach (['relevancia' => 'Mais indicados', 'menor_preco' => 'Menor preço', 'maior_desconto' => 'Maior desconto', 'avaliacao' => 'Melhor avaliação', 'mais_vendidos' => 'Mais vendidos'] as $k => $v): if (!Auth::check() && in_array($k, ['menor_preco', 'maior_desconto'], true)) continue; ?>
              <option value="<?= $k ?>" <?= $f['ordem'] === $k ? 'selected' : '' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>

      <?php if ($res['items']): ?>
        <div class="ofertas"><?php foreach ($res['items'] as $o) partial('offer_card', ['o' => $o]); ?></div>
        <?php if ($res['pages'] > 1): ?>
        <nav class="paginacao" aria-label="Páginas">
          <?php for ($i = 1; $i <= $res['pages']; $i++): ?>
            <?php if ($i === $res['page']): ?><span class="atual"><?= $i ?></span><?php else: ?><a href="<?= $qs(['pagina' => $i]) ?>"><?= $i ?></a><?php endif; ?>
          <?php endfor; ?>
        </nav>
        <?php endif; ?>
      <?php else: ?>
        <div class="caixa vazio"><?= icon('search') ?><p><strong>Nenhuma oferta encontrada com esses filtros.</strong></p><p>Tente outro bairro ou remova algum filtro.</p><a class="btn btn-linha" href="<?= url('buscar') ?>">Ver todas as ofertas</a></div>
      <?php endif; ?>
    </div>
  </div>
</div>
