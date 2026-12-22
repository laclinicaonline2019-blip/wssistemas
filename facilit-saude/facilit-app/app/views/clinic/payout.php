<div class="cab-pag"><div><h1>Recebimento (split de pagamento)</h1>
  <p>Escolha onde a clínica recebe. Em cada venda o pagamento é dividido automaticamente: a comissão fica com a Facilit Saúde e o restante vai direto para a sua conta.</p></div></div>

<?php if ($resolved && $resolved !== 'demo'): ?>
  <div class="flash flash-ok"><?= icon('check') ?> Pronto para vender. Recebimento ativo pelo <strong>&nbsp;<?= e(gateway_label($resolved)) ?></strong>.</div>
<?php elseif ($resolved === 'demo'): ?>
  <div class="flash flash-warn">A plataforma está em modo demonstração: as vendas são simuladas. Configure o recebimento real abaixo.</div>
<?php else: ?>
  <div class="flash flash-erro">Recebimento não configurado: seus procedimentos não aparecem na vitrine até concluir esta etapa.</div>
<?php endif; ?>

<form method="post" action="<?= url('painel/recebimento') ?>" class="caixa">
  <?= csrf_field() ?>
  <div class="gateways">
    <?php if (in_array('asaas', $ativos, true)): ?>
    <label class="gw"><input type="radio" name="gateway" value="asaas" <?= $c['gateway'] === 'asaas' ? 'checked' : '' ?>><strong>Asaas</strong>
      <span class="small muted">Pix, boleto e cartão. Pix cai em minutos.</span>
      <div class="estado"><?= $c['asaas_wallet_id'] ? '<span class="st st-ok">Carteira vinculada</span>' : '<span class="st st-muted">Não vinculada</span>' ?></div></label>
    <?php endif; ?>
    <?php if (in_array('mercadopago', $ativos, true)): ?>
    <label class="gw"><input type="radio" name="gateway" value="mercadopago" <?= $c['gateway'] === 'mercadopago' ? 'checked' : '' ?>><strong>Mercado Pago</strong>
      <span class="small muted">Conecte sua conta com um clique.</span>
      <div class="estado"><?= $c['mp_access_token'] ? '<span class="st st-ok">Conta conectada</span>' : '<span class="st st-muted">Não conectada</span>' ?></div></label>
    <?php endif; ?>
    <?php if (in_array('cielo', $ativos, true)): ?>
    <label class="gw"><input type="radio" name="gateway" value="cielo" <?= $c['gateway'] === 'cielo' ? 'checked' : '' ?>><strong>Cielo</strong>
      <span class="small muted">Cartão de crédito com split Cielo.</span>
      <div class="estado"><?= $c['cielo_subordinate_id'] ? '<span class="st st-ok">Seller vinculado</span>' : '<span class="st st-muted">Não vinculado</span>' ?></div></label>
    <?php endif; ?>
  </div>

  <?php if (in_array('asaas', $ativos, true)): ?>
  <div class="caixa" style="background:var(--nevoa)">
    <h3>Asaas</h3>
    <?php if (!$asaasPronto): ?><p class="small muted">A plataforma ainda não ativou o Asaas.</p><?php else: ?>
    <ol class="passos small">
      <li>Já tem conta no Asaas? Abra o app do Asaas em <em>Integrações → Chaves de API</em> e copie o <strong>Wallet ID</strong>.</li>
      <li>Não tem? Use o botão “Criar conta Asaas para a clínica” logo abaixo: criamos uma subconta no CNPJ da clínica.</li>
    </ol>
    <div class="campo"><label for="asaas_wallet_id">Wallet ID do Asaas</label><input id="asaas_wallet_id" name="asaas_wallet_id" value="<?= e($c['asaas_wallet_id']) ?>" placeholder="00000000-0000-0000-0000-000000000000"></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if (in_array('cielo', $ativos, true)): ?>
  <div class="caixa" style="background:var(--nevoa)">
    <h3>Cielo</h3>
    <?php if (!$cieloPronto): ?><p class="small muted">A plataforma ainda não ativou a Cielo.</p><?php else: ?>
    <p class="small muted">A Facilit Saúde cadastra a clínica como seller no Split Cielo e envia o código. Cole aqui o <strong>Subordinate MerchantId</strong> recebido.</p>
    <div class="campo"><label for="cielo_subordinate_id">Código do seller (Subordinate MerchantId)</label><input id="cielo_subordinate_id" name="cielo_subordinate_id" value="<?= e($c['cielo_subordinate_id']) ?>"></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <button class="btn btn-lg">Salvar forma de recebimento</button>
</form>

<div class="grid-2" style="gap:16px">
  <?php if (in_array('mercadopago', $ativos, true)): ?>
  <div class="caixa">
    <h3>Mercado Pago</h3>
    <?php if (!$mpPronto): ?><p class="small muted">A plataforma ainda não ativou o Mercado Pago.</p>
    <?php elseif ($c['mp_access_token']): ?>
      <p>Conta conectada (ID <?= e($c['mp_user_id']) ?>). As vendas caem na sua conta Mercado Pago, já sem a comissão.</p>
      <form method="post" action="<?= url('painel/recebimento/mercadopago/desconectar') ?>" data-confirm="Desconectar a conta Mercado Pago?"><?= csrf_field() ?><button class="btn btn-perigo btn-sm">Desconectar</button></form>
    <?php else: ?>
      <p class="small muted">Você entra na sua conta do Mercado Pago e autoriza a Facilit Saúde a criar cobranças em seu nome. Não temos acesso ao seu saldo.</p>
      <a class="btn" href="<?= url('painel/recebimento/mercadopago/conectar') ?>">Conectar Mercado Pago</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if (in_array('asaas', $ativos, true) && $asaasPronto && !$c['asaas_wallet_id']): ?>
  <form class="caixa" method="post" action="<?= url('painel/recebimento/asaas/subconta') ?>" data-confirm="Criar uma conta Asaas no CNPJ da clínica?">
    <?= csrf_field() ?>
    <h3>Criar conta Asaas para a clínica</h3>
    <p class="small muted">Usamos o CNPJ, endereço e e-mail do perfil. O Asaas envia um e-mail para definir a senha e enviar os documentos.</p>
    <div class="campo"><label for="faturamento">Faturamento mensal aproximado (R$)</label><input id="faturamento" name="faturamento" inputmode="decimal" placeholder="50.000,00" required></div>
    <button class="btn">Criar e vincular</button>
  </form>
  <?php endif; ?>
</div>
<div class="caixa">
  <h3>Comissão sobre as suas vendas</h3>
  <p>Hoje a comissão aplicada à sua clínica parte de <strong><?= pct(Orders::commissionPct($c, null)) ?></strong>. <a href="<?= url('painel/comissoes') ?>">Ver a tabela por serviço e as mudanças avisadas</a>.</p>
</div>
