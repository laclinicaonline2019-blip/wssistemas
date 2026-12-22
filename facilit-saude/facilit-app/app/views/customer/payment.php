<div class="wrap" style="max-width:640px;padding:28px 0 56px">
  <h1 style="font-size:1.5rem">Pagamento do pedido <?= e($o['codigo']) ?></h1>
  <p class="muted"><?= e($clinic['nome']) ?> — total <strong><?= money($o['total']) ?></strong></p>

  <div class="caixa" data-poll-status="<?= url('pedido/' . $o['codigo'] . '/status') ?>" data-done="<?= url('pedido/' . $o['codigo']) ?>">
    <?php if ($o['gateway'] === 'cielo'): ?>
      <h2><?= icon('card', 'ic') ?> Cartão de crédito</h2>
      <form method="post" action="<?= url('pagamento/' . $o['codigo'] . '/cartao') ?>" autocomplete="on">
        <?= csrf_field() ?>
        <div class="campo"><label for="cn">Número do cartão</label><input id="cn" name="card_number" inputmode="numeric" autocomplete="cc-number" data-mask="card" required></div>
        <div class="campo"><label for="ch">Nome impresso no cartão</label><input id="ch" name="card_holder" autocomplete="cc-name" required></div>
        <div class="grid-3">
          <div class="campo"><label for="ce">Validade</label><input id="ce" name="card_exp" placeholder="MM/AAAA" autocomplete="cc-exp" data-mask="validade" required></div>
          <div class="campo"><label for="cv">CVV</label><input id="cv" name="card_cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc" required></div>
          <div class="campo"><label for="pa">Parcelas</label><select id="pa" name="installments">
            <?php for ($i = 1; $i <= ($o['total'] >= 100 ? 6 : 1); $i++): ?><option value="<?= $i ?>"><?= $i ?>x de <?= money($o['total'] / $i) ?></option><?php endfor; ?>
          </select></div>
        </div>
        <button class="btn btn-verde btn-bloco btn-lg">Pagar <?= money($o['total']) ?></button>
        <p class="small muted" style="margin:10px 0 0"><?= icon('lock', 'ic') ?> Os dados do cartão vão direto para a Cielo e não ficam guardados na Facilit Saúde.</p>
      </form>

    <?php elseif ($o['gateway'] === 'demo'): ?>
      <h2>Demonstração</h2>
      <p>Neste modo nenhum valor é cobrado. Escolha como quer simular o pagamento:</p>
      <?php if ($o['pix_copia_cola']): ?>
        <div class="copia" style="margin-bottom:14px"><input id="pixcc" value="<?= e($o['pix_copia_cola']) ?>" readonly aria-label="Pix copia e cola"><button type="button" class="btn btn-linha btn-sm" data-copy="pixcc"><?= icon('copy', 'ic') ?>Copiar</button></div>
      <?php endif; ?>
      <form method="post" action="<?= url('pagamento/' . $o['codigo'] . '/simular') ?>" style="display:flex;gap:8px;flex-wrap:wrap">
        <?= csrf_field() ?>
        <button class="btn btn-verde" name="forma" value="pix"><?= icon('pix') ?>Simular Pix aprovado</button>
        <button class="btn btn-linha" name="forma" value="cartao"><?= icon('card') ?>Simular cartão aprovado</button>
      </form>
      <div class="split-nota">Split simulado: <?= money($o['clinic_value']) ?> para a clínica e <?= money($o['commission_value']) ?> de comissão para a plataforma.</div>

    <?php else: ?>
      <?php if ($o['pix_qrcode'] || $o['pix_copia_cola']): ?>
        <div class="pix-box">
          <h2><?= icon('pix', 'ic') ?> Pague com Pix</h2>
          <?php if ($o['pix_qrcode']): ?><img src="data:image/png;base64,<?= e($o['pix_qrcode']) ?>" alt="QR Code Pix"><?php endif; ?>
          <?php if ($o['pix_copia_cola']): ?><div class="copia"><input id="pixcc" value="<?= e($o['pix_copia_cola']) ?>" readonly aria-label="Pix copia e cola"><button type="button" class="btn btn-linha btn-sm" data-copy="pixcc"><?= icon('copy', 'ic') ?>Copiar</button></div><?php endif; ?>
          <p class="small muted" style="margin-top:10px">Assim que o Pix cair, esta página atualiza sozinha.</p>
        </div>
        <?php if ($o['payment_url']): ?><div class="separador">ou</div><?php endif; ?>
      <?php endif; ?>
      <?php if ($o['payment_url']): ?>
        <a class="btn btn-verde btn-bloco btn-lg" href="<?= e($o['payment_url']) ?>">Pagar com cartão, Pix ou boleto no <?= e(gateway_label($o['gateway'])) ?></a>
        <p class="small muted" style="margin:10px 0 0;text-align:center">Depois de pagar, volte aqui: confirmamos automaticamente.</p>
      <?php elseif (!$o['pix_copia_cola']): ?>
        <div class="flash flash-erro">Não conseguimos gerar a cobrança. Atualize a página em alguns instantes.</div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="caixa">
    <?php foreach ($items as $it): ?><div class="resumo-linha"><span><?= (int)$it['quantidade'] ?>× <?= e($it['titulo']) ?></span><span><?= money($it['total']) ?></span></div><?php endforeach; ?>
    <?php if ($o['desconto'] > 0): ?><div class="resumo-linha" style="color:var(--verde-esc)"><span>Desconto</span><span>− <?= money($o['desconto']) ?></span></div><?php endif; ?>
    <div class="resumo-total"><span>Total</span><span><?= money($o['total']) ?></span></div>
    <p class="small muted" style="margin:6px 0 0">O pedido fica reservado por <?= (int)setting('pedido_expira_horas', 48) ?> horas. Depois disso, as vagas são liberadas.</p>
  </div>
  <form method="post" action="<?= url('pedido/' . $o['codigo'] . '/cancelar') ?>" data-confirm="Cancelar este pedido?" style="text-align:center">
    <?= csrf_field() ?><button class="btn btn-perigo btn-sm">Cancelar pedido</button>
  </form>
</div>
