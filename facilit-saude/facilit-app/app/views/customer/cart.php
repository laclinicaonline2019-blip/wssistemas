<div class="wrap">
  <div class="sacola-layout">
    <div class="caixa">
      <h1 style="font-size:1.5rem">Sacola</h1>
      <?php if (!$lines): ?>
        <div class="vazio"><?= icon('bag') ?><p><strong>Sua sacola está vazia.</strong></p><a class="btn" href="<?= url('buscar') ?>">Ver ofertas</a></div>
      <?php else: ?>
        <p class="muted" style="margin-top:-4px">Pedido na <a href="<?= url('clinica/' . $clinic['slug']) ?>"><strong><?= e($clinic['nome']) ?></strong></a>, <?= e($clinic['bairro']) ?></p>
        <?php if (!empty($_SESSION['pendente_sacola'])): ?>
          <form method="post" action="<?= url('sacola/atualizar') ?>" class="flash flash-warn" style="justify-content:space-between;align-items:center;flex-wrap:wrap">
            <?= csrf_field() ?><span>Quer trocar? Esvaziamos a sacola e colocamos o novo procedimento.</span>
            <button class="btn btn-sm" name="esvaziar" value="1">Esvaziar e trocar</button>
          </form>
        <?php endif; ?>
        <?php foreach ($lines as $l): ?>
          <div class="item-sacola">
            <span class="oferta-ic"><?= icon('tag') ?></span>
            <div style="flex:1;min-width:0">
              <a href="<?= url('oferta/' . $l['id'] . '-' . $l['slug']) ?>"><strong><?= e($l['titulo']) ?></strong></a>
              <div class="small muted"><?= e($l['categoria']) ?><?= $l['estoque'] !== null ? ' — ' . (int)$l['estoque'] . ' vagas' : '' ?><?= (int)$l['sessoes'] > 1 ? ' — ' . (int)$l['sessoes'] . ' sessões' : '' ?></div>
              <?php if (!empty($l['campanha'])): ?><div class="small" style="color:var(--verde-esc)"><?= icon('tag', 'ic') ?> Campanha <?= e($l['campanha']) ?></div><?php elseif (!empty($l['campanha_fim'])): ?><div class="small" style="color:#7a5600">A condição da campanha acabou. Este é o preço normal.</div><?php endif; ?>
              <?php if (Auth::check()): ?><div class="small"><?php if ($l['preco_cheio'] > $l['preco']): ?><s class="muted"><?= money($l['preco_cheio']) ?></s> <?php endif; ?><strong><?= money($l['preco']) ?></strong></div><?php endif; ?>
            </div>
            <form method="post" action="<?= url('sacola/atualizar') ?>" class="qtd">
              <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= $l['id'] ?>">
              <button name="quantidade" value="<?= $l['quantidade'] - 1 ?>" aria-label="Diminuir"><?= $l['quantidade'] > 1 ? '−' : icon('trash', 'ic') ?></button>
              <span><?= (int)$l['quantidade'] ?></span>
              <button name="quantidade" value="<?= $l['quantidade'] + 1 ?>" aria-label="Aumentar">+</button>
            </form>
          </div>
        <?php endforeach; ?>
        <p style="margin:14px 0 0"><a href="<?= url('clinica/' . $clinic['slug']) ?>"><?= icon('plus', 'ic') ?> Adicionar mais procedimentos desta clínica</a></p>
      <?php endif; ?>
    </div>

    <?php if ($lines): ?>
    <aside class="caixa compra">
      <h2>Resumo</h2>
      <?php if ($q): ?>
        <div class="resumo-linha"><span>Subtotal</span><span><?= money($q['subtotal']) ?></span></div>
        <?php if ($q['desconto'] > 0): ?><div class="resumo-linha" style="color:var(--verde-esc)"><span>Cupom <?= e($cart['cupom']) ?></span><span>− <?= money($q['desconto']) ?></span></div><?php endif; ?>
        <div class="resumo-total"><span>Total</span><span><?= money($q['total']) ?></span></div>
        <form method="post" action="<?= url('sacola/cupom') ?>" style="display:flex;gap:8px;margin:14px 0">
          <?= csrf_field() ?><input name="cupom" placeholder="Cupom de desconto" value="<?= e($cart['cupom'] ?? '') ?>" aria-label="Cupom">
          <button class="btn btn-linha btn-sm"><?= $cart['cupom'] ? 'Trocar' : 'Aplicar' ?></button>
        </form>
        <a class="btn btn-verde btn-bloco btn-lg" href="<?= url('finalizar') ?>">Continuar</a>
      <?php else: ?>
        <p class="muted">Entre na sua conta para ver os preços com desconto e finalizar.</p>
        <a class="btn btn-verde btn-bloco" href="<?= url('entrar') ?>">Entrar</a>
      <?php endif; ?>
    </aside>
    <?php endif; ?>
  </div>
</div>
