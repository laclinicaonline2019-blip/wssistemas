<?php
$limpo = array_diff_key($f, ['pagina' => 1, 'aviso' => 1] + ($f['cep'] !== '' ? ['lat' => 1, 'lng' => 1] : []));
$qs = fn(array $over) => url('buscar', array_filter(array_merge($limpo, $over), fn($v) => $v !== '' && $v !== null));
$ativos = [];
if ($f['q']) $ativos['q'] = '“' . $f['q'] . '”';
if ($cat) $ativos['categoria'] = $cat['nome'];
if ($proc) $ativos['procedimento'] = $proc['nome'];
if ($f['especialidade']) foreach ($especialidades as $s) if ((string)$s['id'] === (string)$f['especialidade']) $ativos['especialidade'] = $s['nome'];
foreach (['uf', 'cidade', 'bairro'] as $k) if ($f[$k]) $ativos[$k] = $f[$k];
if ($f['cep']) $ativos['cep'] = 'CEP ' . $f['cep']; elseif ($f['lat'] !== '') $ativos['lat'] = 'Perto de mim';
if ($f['raio']) $ativos['raio'] = 'Até ' . $f['raio'] . ' km';
if ($f['nota']) $ativos['nota'] = 'Nota ' . str_replace('.', ',', $f['nota']) . ' ou mais';
if ($f['horario']) $ativos['horario'] = ['agora' => 'Aberta agora', 'cedo' => 'Abre cedo', 'noite' => 'Atende à noite', 'sab' => 'Sábado', 'dom' => 'Domingo'][$f['horario']];
if ($f['promocao']) $ativos['promocao'] = 'Promoções'; if ($f['tipo'] === 'pacote') $ativos['tipo'] = 'Pacotes';
if ($f['medico']) $ativos['medico'] = 'Profissional: ' . $f['medico'];
if ($f['clinica_nome']) $ativos['clinica_nome'] = 'Clínica: ' . $f['clinica_nome'];
$ordens = ['relevancia' => 'Mais indicados', 'distancia' => 'Mais perto', 'menor_preco' => 'Menor preço', 'maior_desconto' => 'Maior desconto', 'avaliacao' => 'Melhor avaliação', 'mais_vendidos' => 'Mais vendidos'];
if (!Auth::check()) unset($ordens['menor_preco'], $ordens['maior_desconto']); if ($f['lat'] === '') unset($ordens['distancia']); ?>
<div class="wrap">
  <?php if ($cat): $img = cat_img($cat); ?><div class="cat-topo"><?php if ($img): ?><img src="<?= e($img) ?>" alt="" width="160" height="100"><?php endif; ?><div><h1><?= e($proc['nome'] ?? $cat['nome']) ?></h1><p><?= e($proc['descricao'] ?? '') ?: e($cat['descricao']) ?></p><?php if ($av = $proc['aviso'] ?? $cat['aviso']): ?><p class="small"><?= icon('shield', 'ic') ?> <?= e($av) ?></p><?php endif; ?>
    <?php if ($subs): ?><div class="chips" style="margin:8px 0 0"><?php foreach ($subs as $s): ?><a class="chip" href="<?= $qs(['categoria' => $s['slug'], 'procedimento' => '']) ?>"><?= e($s['nome']) ?></a><?php endforeach; ?></div><?php endif; ?></div></div><?php endif; ?>
  <div class="busca-layout">
    <details class="filtros" data-filtros open><summary>Filtrar resultados</summary>
    <form action="<?= url('buscar') ?>" data-dependentes="<?= url('buscar/opcoes.json') ?>">
      <div class="campo"><label for="fq">Procurar</label><input id="fq" name="q" value="<?= e($f['q']) ?>" placeholder="Ex.: hemograma"></div>
      <?php partial('search_fields', ['f' => $f, 'op' => $op, 'categorias' => $categorias]); ?>
      <?php partial('near_fields', ['f' => $f]); ?>
      <div class="campo"><label for="fe">Especialidade</label>
        <select id="fe" name="especialidade"><option value="">Todas</option>
          <?php foreach ($especialidades as $s): ?><option value="<?= $s['id'] ?>" <?= (string)$f['especialidade'] === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="campo"><label for="fcl">Clínica</label><input id="fcl" name="clinica_nome" value="<?= e($f['clinica_nome']) ?>" placeholder="Nome da clínica"></div>
      <div class="campo"><label for="fm">Profissional</label><input id="fm" name="medico" value="<?= e($f['medico']) ?>" placeholder="Nome do profissional"></div>
      <?php if (Auth::check()): ?>
      <div class="campo"><label for="fp">Preço até (R$)</label><input id="fp" name="preco_max" inputmode="decimal" value="<?= e($f['preco_max']) ?>"></div>
      <?php endif; ?>
      <button class="btn btn-bloco">Aplicar filtros</button>
      <?php if ($ativos): ?><p style="text-align:center;margin:10px 0 0"><a href="<?= url('buscar') ?>">Limpar filtros</a></p><?php endif; ?>
    </form>
    </details>

    <div>
      <?php if ($f['aviso']): ?><div class="flash flash-warn" style="margin-top:0"><?= e($f['aviso']) ?></div><?php endif; ?>
      <?php if ($ativos): ?>
      <div class="chips"><?php foreach ($ativos as $k => $label): ?>
        <span class="chip"><?= e($label) ?> <a href="<?= $qs($k === 'lat' ? ['lat' => '', 'lng' => '', 'raio' => ''] : [$k => '']) ?>" aria-label="Remover filtro <?= e($label) ?>"><?= icon('x', 'ic') ?></a></span>
      <?php endforeach; ?></div>
      <?php endif; ?>

      <?php if ($sugeridas): ?>
        <h2 style="font-size:1.15rem">Clínicas sugeridas para você</h2>
        <div class="clinicas" style="margin-bottom:24px"><?php foreach ($sugeridas as $c) partial('clinic_card', ['c' => $c]); ?></div>
      <?php endif; ?>

      <div class="resultado-topo">
        <h<?= $cat ? 2 : 1 ?> style="font-size:1.35rem;margin:0">Ofertas <span class="muted" style="font-weight:400;font-size:1rem"><?= $res['total'] ?> resultado<?= $res['total'] === 1 ? '' : 's' ?></span></h<?= $cat ? 2 : 1 ?>>
        <form action="<?= url('buscar') ?>" style="display:flex;gap:8px;align-items:center">
          <?php foreach (array_diff_key($limpo, ['ordem' => 1]) as $k => $v): if ($v !== '') : ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
          <label for="ord" style="margin:0;white-space:nowrap">Ordenar por</label>
          <select id="ord" name="ordem" data-autosubmit style="width:auto">
            <?php foreach ($ordens as $k => $v): ?><option value="<?= $k ?>" <?= $f['ordem'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
          </select>
        </form>
      </div>

      <?php if ($res['items']): ?>
        <div class="ofertas"><?php foreach ($res['items'] as $o) partial('offer_card', ['o' => $o]); ?></div>
        <?php partial('pages', ['res' => $res, 'qs' => $qs]); ?>
      <?php else: ?>
        <div class="caixa vazio"><?= icon('search') ?><p><strong>Nenhuma clínica parceira faz este procedimento nesta região ainda.</strong></p><p>Tente outra cidade ou bairro, ou peça para a nossa equipe procurar.</p><a class="btn btn-linha" href="<?= url('buscar') ?>">Ver todas as ofertas</a></div>
        <?php partial('whats_banner', ['w' => $whats]); ?>
      <?php endif; ?>
    </div>
  </div>
</div>
