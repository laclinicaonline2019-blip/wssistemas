<?php $g = explode(',', (string)setting('gateways_ativos', '')); $tem = fn($k) => setting($k) ? '<span class="st st-ok">salvo</span>' : '<span class="st st-muted">vazio</span>'; ?>
<div class="cab-pag"><div><h1>Pagamentos e ajustes</h1><p>Chaves secretas ficam criptografadas no banco e nunca aparecem de novo na tela. Para trocar, digite a nova.</p></div></div>
<form method="post" action="<?= url('admin/configuracoes') ?>" style="max-width:900px">
  <?= csrf_field() ?>
  <div class="caixa">
    <h2>Modo de operação</h2>
    <label class="check campo"><input type="checkbox" name="modo_demo" value="1" <?= setting('modo_demo', '0') === '1' ? 'checked' : '' ?>> <span><strong>Modo demonstração</strong>: pagamentos simulados, sem dinheiro real. Desligue antes de abrir ao público.</span></label>
    <div class="grid-2">
      <div class="campo"><label for="amb">Ambiente dos gateways</label><select id="amb" name="ambiente_pagamento">
        <option value="sandbox" <?= setting('ambiente_pagamento') !== 'producao' ? 'selected' : '' ?>>Teste (sandbox)</option>
        <option value="producao" <?= setting('ambiente_pagamento') === 'producao' ? 'selected' : '' ?>>Produção (dinheiro real)</option></select></div>
      <div class="campo"><label for="exp">Reserva do pedido sem pagamento (horas)</label><input id="exp" type="number" min="1" max="168" name="pedido_expira_horas" value="<?= e(setting('pedido_expira_horas', 48)) ?>"></div>
    </div>
    <div class="campo"><label>Gateways oferecidos às clínicas</label>
      <?php foreach (['asaas' => 'Asaas', 'mercadopago' => 'Mercado Pago', 'cielo' => 'Cielo'] as $k => $v): ?><label class="check" style="display:inline-flex;margin-right:18px"><input type="checkbox" name="gateways[]" value="<?= $k ?>" <?= in_array($k, $g, true) ? 'checked' : '' ?>> <?= $v ?></label><?php endforeach; ?></div>
    <p class="small muted" style="margin:0">A verificação em duas etapas é obrigatória para administradores, funcionários e clínicas. Clientes não precisam.</p>
  </div>

  <div class="caixa">
    <h2>Asaas</h2>
    <div class="campo"><label for="ak">Chave de API (conta da Facilit Saúde) <?= $tem('asaas_api_key') ?></label><input id="ak" name="asaas_api_key" type="password" autocomplete="off" placeholder="$aact_..."></div>
    <p class="small">No Asaas, cadastre o webhook: <code><?= e(url('webhook/asaas')) ?></code> com o token de autenticação:<br>
      <code><?= e(setting('asaas_webhook_token')) ?></code> <label class="check" style="display:inline-flex;margin-left:10px"><input type="checkbox" name="novo_token_asaas" value="1"> gerar novo token</label><br>
      Eventos: PAYMENT_RECEIVED, PAYMENT_CONFIRMED, PAYMENT_REFUNDED, PAYMENT_OVERDUE, PAYMENT_DELETED.</p>
  </div>

  <div class="caixa">
    <h2>Mercado Pago (Marketplace)</h2>
    <div class="grid-2">
      <div class="campo"><label for="mci">Client ID (App ID)</label><input id="mci" name="mp_client_id" value="<?= e(setting('mp_client_id')) ?>"></div>
      <div class="campo"><label for="mcs">Client Secret <?= $tem('mp_client_secret') ?></label><input id="mcs" name="mp_client_secret" type="password" autocomplete="off"></div>
      <div class="campo"><label for="mpk">Public Key</label><input id="mpk" name="mp_public_key" value="<?= e(setting('mp_public_key')) ?>"></div>
      <div class="campo"><label for="mws">Assinatura secreta do webhook <?= $tem('mp_webhook_secret') ?></label><input id="mws" name="mp_webhook_secret" type="password" autocomplete="off"></div>
    </div>
    <p class="small">No painel de desenvolvedor do Mercado Pago, em OAuth, cadastre a URL de redirecionamento: <code><?= e(MercadoPagoGateway::redirectUri()) ?></code>. O endereço de notificação é enviado automaticamente em cada cobrança.</p>
  </div>

  <div class="caixa">
    <h2>Cielo (Split)</h2>
    <div class="grid-2">
      <div class="campo"><label for="cmi">MerchantId (Master)</label><input id="cmi" name="cielo_merchant_id" value="<?= e(setting('cielo_merchant_id')) ?>"></div>
      <div class="campo"><label for="ccs">ClientSecret <?= $tem('cielo_client_secret') ?></label><input id="ccs" name="cielo_client_secret" type="password" autocomplete="off"></div>
    </div>
    <p class="small">Post de notificação na Cielo: <code><?= e(url('webhook/cielo')) ?></code>. O Split Cielo exige contrato de marketplace e o cadastro de cada clínica como seller.</p>
  </div>

  <div class="caixa">
    <h2>Contato e região</h2>
    <div class="grid-2">
      <div class="campo"><label for="cw">WhatsApp de suporte</label><input id="cw" name="contato_whatsapp" value="<?= e(setting('contato_whatsapp')) ?>" data-mask="tel"></div>
      <div class="campo"><label for="ce">E-mail de suporte</label><input id="ce" type="email" name="contato_email" value="<?= e(setting('contato_email')) ?>"></div>
      <div class="campo"><label for="cc">Cidade padrão</label><input id="cc" name="cidade_padrao" value="<?= e(setting('cidade_padrao')) ?>"></div>
      <div class="campo"><label for="cu">UF padrão</label><input id="cu" name="uf_padrao" maxlength="2" value="<?= e(setting('uf_padrao')) ?>"></div>
    </div>
  </div>
  <div class="caixa">
    <h2>Cadastro, catálogo e documentos</h2>
    <?php foreach (['exigir_email_confirmado' => ['0', 'Exigir e-mail confirmado antes de comprar (confira antes se o e-mail do site está saindo)'], 'catalogo_aprovacao' => ['1', 'Procedimentos e categorias sugeridos pelas clínicas passam pela sua aprovação'], 'habilitacao_aprovacao' => ['1', 'Conferir a habilitação do profissional em odontologia, estética e fisioterapia antes de publicar']] as $k => [$d, $n]): ?><label class="check"><input type="checkbox" name="<?= $k ?>" value="1" <?= setting($k, $d) === '1' ? 'checked' : '' ?>> <span><?= $n ?></span></label><?php endforeach; ?>
    <div class="campo" style="max-width:320px;margin-top:12px"><label for="rd">Apagar documentos médicos depois de (dias)</label><input id="rd" type="number" name="retencao_docs_dias" min="7" max="365" value="<?= Documentos::dias() ?>"><div class="ajuda">Contados do fim do orçamento.</div></div>
  </div>
  <button class="btn btn-lg">Salvar configurações</button>
</form>
