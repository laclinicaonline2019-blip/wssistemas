<div class="wrap" style="padding:64px 0;text-align:center;max-width:560px">
  <p class="muted" style="font-family:var(--f-titulo);font-size:3rem;font-weight:800;margin:0;color:var(--linha)"><?= (int)$code ?></p>
  <h1><?= e($title) ?></h1>
  <?php if ($msg): ?><p class="muted"><?= e($msg) ?></p><?php endif; ?>
  <a class="btn" href="<?= url('/') ?>">Voltar ao início</a>
</div>
