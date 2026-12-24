<?php /** @var array $c */ ?>
<a class="clinica-card" href="<?= url('clinica/' . $c['slug']) ?>">
  <span class="avatar"><?php if (!empty($c['logo'])): ?><img src="<?= e(upload_url($c['logo'])) ?>" alt=""><?php else: ?><?= e(mb_substr($c['nome'], 0, 1)) ?><?php endif; ?></span>
  <span>
    <h3><?= e($c['nome']) ?></h3>
    <span class="meta"><?php if ((int)$c['rating_count'] > 0): ?><span class="estrelas">★</span> <?= number_format((float)$c['rating_avg'], 1, ',', '') ?> (<?= (int)$c['rating_count'] ?>) — <?php endif; ?><?= e($c['bairro']) ?><?= !empty($c['cidade']) ? ', ' . e($c['cidade'] . (!empty($c['uf']) ? '/' . $c['uf'] : '')) : '' ?><?= isset($c['distancia']) ? ', a ' . number_format((float)$c['distancia'], 1, ',', '') . ' km' : '' ?></span>
    <?php if (!empty($c['perto'])): ?><span class="perto">No seu bairro</span><?php endif; ?>
    <?php if (!empty($c['em_destaque'])): ?><span class="perto">Em destaque</span><?php endif; ?>
    <br><span class="meta"><?= (int)$c['ofertas'] ?> procedimento<?= (int)$c['ofertas'] === 1 ? '' : 's' ?><?php if (Auth::check() && !empty($c['menor_preco'])): ?>, a partir de <?= money($c['menor_preco']) ?><?php endif; ?></span>
  </span>
</a>
