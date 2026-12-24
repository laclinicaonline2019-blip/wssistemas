<div class="wrap">
  <div class="sacola-layout">
    <div>
      <?php if (!$grupos): ?>
        <div class="caixa"><h1 style="font-size:1.5rem">Sacola</h1><div class="vazio"><?= icon('bag') ?><p><strong>Sua sacola está vazia.</strong></p><a class="btn" href="<?= url('buscar') ?>">Ver ofertas</a></div></div>
      <?php else: ?>
        <h1 style="font-size:1.5rem">Sacola</h1>
        <?php if (count($grupos) > 1): ?><p class="flash flash-info">Sua sacola tem <?= count($grupos) ?> clínicas. Cada uma terá o próprio pagamento e o próprio voucher, na mesma compra.</p><?php endif; ?>
        <?php foreach ($grupos as $g): $clinic = $g['clinic']; ?><div class="caixa">
        <h2 style="font-size:1.15rem"><a href="<?= url('clinica/' . $clinic['slug']) ?>"><?= e($clinic['nome']) ?></a> <span class="small muted" style="font-weight:400"><?= e($clinic['bairro'] . ', ' . $clinic['cidade']) ?></span></h2>
        <?php if (!$g['gateway']): ?><p class="flash flash-erro">Esta clínica não está recebendo pedidos agora. Retire os itens dela para continuar.</p><?php endif; ?>
        <?php foreach ($g['lines'] as $l): ?>
          <div class="item-sacola">
            <span class="oferta-ic"><?= icon('tag') ?></span>
            <div style="flex:1;min-width:0">
              <a href="<?= url('oferta/' . $l['id'] . '-' . $l['slug']) ?>"><strong><?= e($l['titulo']) ?></strong></a>
              <div class="small muted"><?= e($l['categoria']) ?><?= $l['estoque'] !== null ? ', ' . (int)$l['estoque'] . ' vagas' : '' ?><?= (int)$l['sessoes'] > 1 ? ', ' . (int)$l['sessoes'] . ' sessões' : '' ?></div>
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
        <?php endforeach; ?></div><?php endforeach; ?>
        <p style="margin:14px 0 0"><a href="<?= url('buscar') ?>"><?= icon('plus', 'ic') ?> Adicionar mais procedimentos</a></p>
      <?php endif; ?>
    </div>

    <?php if ($grupos): ?>
    <aside class="caixa compra">
      <h2>Resumo</h2>
      <?php if ($u): ?>
        <div class="resumo-linha"><span>Subtotal</span><span><?= money($subtotal) ?></span></div>
        <?php if ($desconto > 0): ?><div class="resumo-linha" style="color:var(--verde-esc)"><span>Cupom <?= e($cupom) ?></span><span>− <?= money($desconto) ?></span></div><?php endif; ?>
        <div class="resumo-total"><span>Total</span><span><?= money($total) ?></span></div>
        <form method="post" action="<?= url('sacola/cupom') ?>" style="display:flex;gap:8px;margin:14px 0">
          <?= csrf_field() ?><input name="cupom" placeholder="Cupom de desconto" value="<?= e($cupom ?? '') ?>" aria-label="Cupom">
          <button class="btn btn-linha btn-sm"><?= $cupom ? 'Trocar' : 'Aplicar' ?></button>
        </form>
        <a class="btn btn-verde btn-bloco btn-lg" href="<?= url('finalizar') ?>">Continuar</a>
      <?php else: ?>
        <p class="muted">Cadastre-se gratuitamente para visualizar os valores.</p>
        <a class="btn btn-verde btn-bloco" href="<?= url('entrar', ['volta' => 'sacola']) ?>">Entrar</a>
      <?php endif; ?>
    </aside>
    <?php endif; ?>
  </div>
</div>
