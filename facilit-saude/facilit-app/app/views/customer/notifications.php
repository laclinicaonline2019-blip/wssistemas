<div class="wrap" style="padding:28px 0 56px;max-width:760px">
  <h1>Avisos</h1>
  <div class="caixa">
    <?php if (!$list): ?><div class="vazio"><?= icon('bell') ?>Nenhum aviso por enquanto.</div><?php endif; ?>
    <?php foreach ($list as $n): ?>
      <div class="notif<?= $n['lida_em'] ? '' : ' nova' ?>">
        <?= icon($n['tipo'] === 'mensagem' ? 'chat' : ($n['tipo'] === 'agenda' ? 'calendar' : 'bell')) ?>
        <div style="flex:1"><?php if ($n['link']): ?><a href="<?= url($n['link']) ?>"><?= e($n['texto']) ?></a><?php else: ?><?= e($n['texto']) ?><?php endif; ?>
          <div class="small muted" style="font-weight:400"><?= date_br($n['created_at']) ?></div></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
