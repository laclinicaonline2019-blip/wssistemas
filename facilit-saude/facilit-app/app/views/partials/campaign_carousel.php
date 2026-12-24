<?php /** @var array $v vitrine ; $local ; $bairros */ ?>
<section class="secao carrossel" data-carrossel data-segundos="<?= (int)setting('carrossel_segundos', 5) ?>" data-mais="<?= url('campanhas/mais.json') ?>" data-vistas="<?= url('campanhas/vistas') ?>" data-csrf="<?= e(csrf_token()) ?>" data-proximo="<?= count($v['itens']) ?>" data-total="<?= (int)$v['total'] ?>" aria-roledescription="carrossel" aria-label="Campanhas das clínicas">
  <div class="secao-topo"><h2>Campanhas perto de você</h2>
    <div class="camp-ctrl"><button type="button" class="btn-red" data-pausa aria-pressed="false" aria-label="Pausar a rolagem automática"><span aria-hidden="true">❚❚</span></button><button type="button" class="btn-red" data-ant aria-label="Campanhas anteriores"><span aria-hidden="true">‹</span></button><button type="button" class="btn-red" data-prox aria-label="Próximas campanhas"><span aria-hidden="true">›</span></button><a href="<?= url('campanhas') ?>">Ver todas</a></div></div>
  <?php partial('local_form', ['local' => $local, 'bairros' => $bairros, 'acao' => '/']); ?>
  <div class="camp-trilho" data-trilho tabindex="0" role="group" aria-label="Lista de campanhas, deslize para o lado"><?php foreach ($v['itens'] as $k) partial('campaign_card', ['k' => $k]); ?></div>
</section>
