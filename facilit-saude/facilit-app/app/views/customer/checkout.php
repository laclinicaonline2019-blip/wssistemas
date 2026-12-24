<?php $av = []; $gws = []; foreach ($grupos as $g) { $gws[$g['gateway']] = 1; foreach ($g['lines'] as $l) if ((int)($l['requer_avaliacao'] ?? 0)) $av[] = $l['titulo']; } $n = count($grupos); ?>
<div class="wrap">
  <form class="sacola-layout" method="post" action="<?= url('finalizar') ?>">
    <?= csrf_field() ?><input type="hidden" name="total_visto" value="<?= number_format($total, 2, '.', '') ?>">
    <div>
      <div class="caixa">
        <h1 style="font-size:1.5rem">Finalizar pedido</h1>
        <div class="info-linhas">
          <div class="info-linha"><?= icon('user') ?><div><strong><?= e($u['nome']) ?></strong><br><span class="muted"><?= e($u['email']) ?>, <?= e($u['telefone']) ?></span></div></div>
        </div>
        <?php if (!valid_cpf((string)$u['cpf'])): ?>
          <div class="campo" style="margin-top:16px"><label for="cpf">CPF do paciente</label><input id="cpf" name="cpf" required data-mask="cpf" inputmode="numeric"><div class="ajuda">Necessário para emitir a cobrança.</div></div>
        <?php endif; ?>
      </div>
      <?php foreach ($grupos as $g): $c = $g['clinic']; ?><div class="caixa">
        <h2><?= e($c['nome']) ?></h2><p class="small muted" style="margin-top:-6px"><?= e($c['endereco'] . ', ' . $c['numero'] . ', ' . $c['bairro'] . ', ' . $c['cidade'] . '/' . $c['uf']) ?></p>
        <?php foreach ($g['lines'] as $l): ?>
          <div class="resumo-linha"><span><?= (int)$l['quantidade'] ?>× <?= e($l['titulo']) ?><?= (int)$l['sessoes'] > 1 && !str_contains($l['titulo'], 'sessões') ? ' (' . (int)$l['sessoes'] . ' sessões)' : '' ?><?php if (!empty($l['campanha'])): ?><br><span class="small muted">Campanha <?= e($l['campanha']) ?></span><?php elseif (!empty($l['campanha_fim'])): ?><br><span class="small" style="color:#7a5600">A condição da campanha acabou. Preço normal.</span><?php endif; ?></span><span><?= money($l['preco'] * $l['quantidade']) ?></span></div>
        <?php endforeach; ?>
        <?php if ($n > 1): ?><div class="resumo-linha"><strong>Pagamento para esta clínica</strong><strong><?= money($g['q']['total']) ?></strong></div><?php endif; ?></div><?php endforeach; ?>
      <div class="caixa">
        <div class="campo"><label for="observacao">Recado para a clínica (opcional)</label>
          <textarea id="observacao" name="observacao" placeholder="Ex.: prefiro horários pela manhã; o exame é para o meu filho de 8 anos."></textarea></div>
        <?php if ($av): ?><label class="check campo"><input type="checkbox" name="ciente" value="1" required> <span>Entendi que <?= count($av) === 1 ? '"' . e($av[0]) . '" depende' : 'estes procedimentos dependem' ?> de avaliação profissional. Se o profissional não indicar, recebo o valor de volta.</span></label><?php endif; ?>
      </div>
      <div class="caixa">
        <h2>Pagamento</h2>
        <?php if (isset($gws['cielo'])): ?>
          <p><?= icon('card', 'ic') ?> Cartão de crédito em até 12x. Você digita os dados do cartão na próxima tela.</p>
        <?php endif; if (isset($gws['demo'])): ?>
          <p class="flash flash-warn">Ambiente de demonstração: o pagamento será simulado, sem cobrança real.</p>
        <?php endif; foreach (['asaas', 'mercadopago'] as $x) if (isset($gws[$x])): ?>
          <p><?= icon('pix', 'ic') ?> Pix, cartão de crédito ou boleto, conforme o valor do pedido. Você será levado à página segura do <?= e(gateway_label($x)) ?> para pagar.</p>
        <?php endif; ?>
        <?php if ($n > 1): ?><p class="small muted" style="margin:0">São <?= $n ?> pagamentos, um para cada clínica. Na próxima tela você paga um de cada vez.</p><?php endif; ?>
      </div>
    </div>
    <aside class="caixa compra">
      <h2>Resumo</h2>
      <div class="resumo-linha"><span>Subtotal</span><span><?= money($subtotal) ?></span></div>
      <?php if ($desconto > 0): ?><div class="resumo-linha" style="color:var(--verde-esc)"><span>Cupom</span><span>− <?= money($desconto) ?></span></div><?php endif; ?>
      <div class="resumo-total"><span>Total</span><span><?= money($total) ?></span></div>
      <button class="btn btn-verde btn-bloco btn-lg" style="margin-top:14px"><?= $n > 1 ? 'Ir para os pagamentos' : 'Pagar ' . money($total) ?></button>
      <div class="split-nota"><?= icon('shield', 'ic') ?> O valor é pago com segurança e repassado à clínica no momento da confirmação. Se ela não puder atender, você recebe o estorno. O voucher e os contatos da clínica são liberados quando o pagamento é confirmado.</div>
    </aside>
  </form>
</div>
