<div class="clinica-capa"><?php if ($c['capa']): ?><img src="<?= e(upload_url($c['capa'])) ?>" alt=""><?php endif; ?></div>
<div class="wrap">
  <div class="clinica-cab">
    <span class="avatar"><?php if ($c['logo']): ?><img src="<?= e(upload_url($c['logo'])) ?>" alt=""><?php else: ?><?= e(mb_substr($c['nome'], 0, 1)) ?><?php endif; ?></span>
    <div style="padding-bottom:6px;flex:1">
      <h1 style="margin:0"><?= e($c['nome']) ?></h1>
      <p class="muted" style="margin:0"><?php if ((int)$c['rating_count']): ?><a href="#avaliacoes" style="color:inherit"><span class="estrelas"><?= stars((float)$c['rating_avg']) ?></span> <strong><?= number_format((float)$c['rating_avg'], 1, ',', '') ?></strong> (<?= (int)$c['rating_count'] ?> avaliações)</a> — <?php endif; ?><?= e($c['bairro'] . ', ' . $c['cidade']) ?></p>
    </div>
    <?php if (Auth::role() === 'cliente'): ?>
    <form method="post" action="<?= url('favoritar/' . $c['id']) ?>"><?= csrf_field() ?><button class="btn btn-linha btn-sm"><?= icon('heart') ?><?= $fav ? 'Favorita' : 'Favoritar' ?></button></form>
    <?php endif; ?>
  </div>

  <?php if ($fotos): $n = count($fotos); ?>
  <div class="galeria<?= $n === 1 ? ' uma' : ($n === 2 ? ' duas' : '') ?>" data-galeria>
    <?php foreach (array_slice($fotos, 0, 5) as $i => $f): ?>
      <a href="<?= e(upload_url($f['arquivo'])) ?>" data-legenda="<?= e($f['legenda']) ?>"><img src="<?= e(upload_url($f['arquivo'])) ?>" alt="<?= e($f['legenda'] ?: 'Foto da clínica') ?>" loading="lazy">
        <?php if ($i === 4 && $n > 5): ?><span class="mais">+<?= $n - 5 ?> fotos</span><?php endif; ?></a>
    <?php endforeach; ?>
    <?php foreach (array_slice($fotos, 5) as $f): ?><a href="<?= e(upload_url($f['arquivo'])) ?>" data-legenda="<?= e($f['legenda']) ?>" hidden></a><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="oferta-pag lado-320">
    <div>
      <?php if ($campanhas): ?><h2>Campanhas</h2><div class="camp-lista" data-camp-lista data-vistas="<?= url('campanhas/vistas') ?>" data-csrf="<?= e(csrf_token()) ?>" data-proximo="<?= count($campanhas) ?>" data-total="<?= count($campanhas) ?>"><?php foreach ($campanhas as $k) partial('campaign_card', ['k' => $k]); ?></div><?php endif; ?>
      <h2 style="margin-top:20px">Procedimentos, promoções e pacotes</h2>
      <div class="abas">
        <a class="aba<?= $catSel === '' ? ' ativo' : '' ?>" href="<?= url('clinica/' . $c['slug']) ?>">Tudo</a>
        <?php foreach ($catsDaClinica as $k): ?><a class="aba<?= $catSel === $k['slug'] ? ' ativo' : '' ?>" href="<?= url('clinica/' . $c['slug'], ['categoria' => $k['slug']]) ?>"><?= e($k['nome']) ?></a><?php endforeach; ?>
      </div>
      <?php if ($ofertas): ?>
        <div class="ofertas"><?php foreach ($ofertas as $o) partial('offer_card', ['o' => $o]); ?></div>
      <?php else: ?><div class="caixa vazio">Nenhum procedimento nesta categoria.</div><?php endif; ?>

      <section id="avaliacoes" style="margin-top:28px">
        <div class="secao-topo"><h2>Avaliações dos pacientes</h2>
          <?php if ($reviews): ?><span class="small">Ordenar:
            <?php foreach (['recentes' => 'Recentes', 'melhores' => 'Melhores', 'piores' => 'Piores'] as $k => $lbl): ?>
              <?= $ordemAval === $k ? '<strong>' . $lbl . '</strong>' : '<a href="' . url('clinica/' . $c['slug'], ['avaliacoes' => $k]) . '#avaliacoes">' . $lbl . '</a>' ?>
            <?php endforeach; ?></span><?php endif; ?></div>
        <?php partial('review_summary', ['s' => $resumo]); ?>
        <?php if ($reviews): ?>
          <div class="caixa"><?php foreach ($reviews as $r) partial('review_item', ['r' => $r]); ?></div>
          <p class="small muted">Só pacientes que compraram pela Facilit Saúde e foram atendidos podem avaliar. A clínica pode responder em público.</p>
        <?php endif; ?>
      </section>
    </div>
    <aside>
      <div class="caixa">
        <?php if ($c['descricao']): ?><p><?= e($c['descricao']) ?></p><?php endif; ?>
        <div class="info-linhas">
          <div class="info-linha"><?= icon('pin') ?><span><?= e($c['endereco'] . ', ' . $c['numero'] . ($c['complemento'] ? ' — ' . $c['complemento'] : '')) ?><br><?= e($c['bairro'] . ', ' . $c['cidade'] . '/' . $c['uf']) ?><?= $c['cep'] ? '<br>CEP ' . e($c['cep']) : '' ?></span></div>
          <?php if ($h = json_decode((string)$c['horarios'], true)): ?><div class="info-linha"><?= icon('clock') ?><div><?php if ($aberta !== null): ?><span class="st <?= $aberta ? 'st-ok' : 'st-muted' ?>"><?= $aberta ? 'Aberta agora' : 'Fechada agora' ?></span><?php endif; ?><dl class="horas"><?php foreach (Geo::DIAS as $d => $n): ?><dt><?= $n ?></dt><dd><?= isset($h[$d]) ? e($h[$d][0] . ' às ' . $h[$d][1]) : 'fechada' ?></dd><?php endforeach; ?></dl></div></div><?php endif; ?>
          <?php if ($c['horario']): ?><div class="info-linha"><?= icon('clock') ?><span style="white-space:pre-line"><?= e($c['horario']) ?></span></div><?php endif; ?>
          <?php if ($c['responsavel_tecnico']): ?><div class="info-linha"><?= icon('shield') ?><span>Responsável técnico: <?= e($c['responsavel_tecnico']) ?> <?= e($c['registro_conselho']) ?></span></div><?php endif; ?>
          <div class="info-linha"><?= icon('building') ?><span class="small muted">CNPJ <?= e($c['cnpj']) ?></span></div>
        </div>
        <a class="btn btn-verde btn-bloco" style="margin-top:14px" href="<?= url('pedir-orcamento', ['clinica' => $c['slug']]) ?>"><?= icon('chat') ?>Pedir orçamento</a>
        <a class="btn btn-linha btn-bloco btn-sm" style="margin-top:8px" href="<?= e(Contatos::facilit('Olá! Tenho uma dúvida sobre a clínica ' . $c['nome'] . '.')) ?>"><?= icon('chat') ?>Falar com o Facilit Saúde</a>
        <p class="small muted" style="margin:10px 0">Telefone e WhatsApp da clínica aparecem no seu pedido depois do pagamento. <a href="<?= url('ajuda', ['tipo' => 'reclamacao', 'clinica' => $c['slug']]) ?>">Reclamação ou segurança do paciente</a></p>
        <a class="btn btn-linha btn-bloco btn-sm" style="margin-top:8px" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?= $c['lat'] !== null ? rawurlencode($c['lat'] . ',' . $c['lng']) : rawurlencode($c['endereco'] . ', ' . $c['numero'] . ', ' . $c['bairro'] . ', ' . $c['cidade']) ?>"><?= icon('pin') ?>Ver no mapa</a>
      </div>
      <?php if ($unidades): ?><div class="caixa"><h3>Outras unidades</h3><?php foreach ($unidades as $x): ?><p style="margin:0 0 8px"><a href="<?= url('clinica/' . $x['slug']) ?>"><strong><?= e($x['nome']) ?></strong></a><br><span class="small muted"><?= e($x['bairro'] . ', ' . $x['cidade']) ?></span></p><?php endforeach; ?></div><?php endif; ?>
      <?php if ($servicos): ?>
      <div class="caixa"><h3>Serviços</h3>
        <div class="chips" style="margin:0"><?php foreach ($servicos as $s): ?><a class="chip" href="<?= url('clinica/' . $c['slug'], ['categoria' => $s['slug']]) ?>"><?= e($s['nome']) ?></a><?php endforeach; ?></div>
      </div>
      <?php endif; ?>
      <?php if ($medicos): ?>
      <div class="caixa"><h3>Corpo clínico</h3>
        <?php foreach ($medicos as $d): ?><div style="padding:8px 0;border-bottom:1px solid var(--linha)"><a href="<?= url('buscar', ['medico' => $d['nome']]) ?>"><strong><?= e($d['nome']) ?></strong></a><br><span class="small muted"><?= e(trim(($d['especialidade'] ?? '') . ' — ' . ($d['conselho'] ?? ''), ' —')) ?></span></div><?php endforeach; ?>
      </div>
      <?php endif; ?>
    </aside>
  </div>
</div>
<div class="visor" id="visor" role="dialog" aria-modal="true" aria-label="Fotos da clínica">
  <button class="fechar" type="button" aria-label="Fechar">×</button><button class="ant" type="button" aria-label="Anterior">‹</button>
  <img alt=""><p></p><button class="prox" type="button" aria-label="Próxima">›</button>
</div>
