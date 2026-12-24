<div class="wrap">
  <form class="sacola-layout" method="post" action="<?= url('finalizar') ?>">
    <?= csrf_field() ?><input type="hidden" name="total_visto" value="<?= number_format($q['total'], 2, '.', '') ?>">
    <div>
      <div class="caixa">
        <h1 style="font-size:1.5rem">Finalizar pedido</h1>
        <div class="info-linhas">
          <div class="info-linha"><?= icon('building') ?><div><strong><?= e($clinic['nome']) ?></strong><br><span class="muted"><?= e($clinic['endereco'] . ', ' . $clinic['numero'] . ' — ' . $clinic['bairro']) ?></span></div></div>
          <div class="info-linha"><?= icon('user') ?><div><strong><?= e($u['nome']) ?></strong><br><span class="muted"><?= e($u['email']) ?>, <?= e($u['telefone']) ?></span></div></div>
        </div>
        <?php if (!valid_cpf((string)$u['cpf'])): ?>
          <div class="campo" style="margin-top:16px"><label for="cpf">CPF do paciente</label><input id="cpf" name="cpf" required data-mask="cpf" inputmode="numeric"><div class="ajuda">Necessário para emitir a cobrança.</div></div>
        <?php endif; ?>
      </div>
      <div class="caixa">
        <h2>Procedimentos</h2>
        <?php foreach ($lines as $l): ?>
          <div class="resumo-linha"><span><?= (int)$l['quantidade'] ?>× <?= e($l['titulo']) ?><?= (int)$l['sessoes'] > 1 ? ' (' . (int)$l['sessoes'] . ' sessões)' : '' ?><?php if (!empty($l['campanha'])): ?><br><span class="small muted">Campanha <?= e($l['campanha']) ?></span><?php elseif (!empty($l['campanha_fim'])): ?><br><span class="small" style="color:#7a5600">A condição da campanha acabou. Preço normal.</span><?php endif; ?></span><span><?= money($l['preco'] * $l['quantidade']) ?></span></div>
        <?php endforeach; ?>
        <div class="campo" style="margin-top:14px"><label for="observacao">Recado para a clínica (opcional)</label>
          <textarea id="observacao" name="observacao" placeholder="Ex.: prefiro horários pela manhã; o exame é para o meu filho de 8 anos."></textarea></div>
      </div>
      <div class="caixa">
        <h2>Pagamento</h2>
        <?php if ($gateway === 'cielo'): ?>
          <p><?= icon('card', 'ic') ?> Cartão de crédito em até 12x. Você digita os dados do cartão na próxima tela.</p>
        <?php elseif ($gateway === 'demo'): ?>
          <p class="flash flash-warn">Ambiente de demonstração: o pagamento será simulado, sem cobrança real.</p>
        <?php else: ?>
          <p><?= icon('pix', 'ic') ?> Pix, cartão de crédito ou boleto. Você será levado à página segura do <?= e(gateway_label($gateway)) ?> para pagar.</p>
        <?php endif; ?>
      </div>
    </div>
    <aside class="caixa compra">
      <h2>Resumo</h2>
      <div class="resumo-linha"><span>Subtotal</span><span><?= money($q['subtotal']) ?></span></div>
      <?php if ($q['desconto'] > 0): ?><div class="resumo-linha" style="color:var(--verde-esc)"><span>Cupom</span><span>− <?= money($q['desconto']) ?></span></div><?php endif; ?>
      <div class="resumo-total"><span>Total</span><span><?= money($q['total']) ?></span></div>
      <button class="btn btn-verde btn-bloco btn-lg" style="margin-top:14px">Pagar <?= money($q['total']) ?></button>
      <div class="split-nota"><?= icon('shield', 'ic') ?> O valor é pago com segurança e repassado à clínica no momento da confirmação. Se ela não puder atender, você recebe o estorno. O voucher e os contatos da clínica são liberados quando o pagamento é confirmado.</div>
    </aside>
  </form>
</div>
