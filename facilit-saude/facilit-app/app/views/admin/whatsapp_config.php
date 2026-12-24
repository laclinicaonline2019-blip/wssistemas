<?php $tem = fn($k) => setting($k) ? '<span class="st st-ok">salvo</span>' : '<span class="st st-muted">vazio</span>'; ?>
<p><a href="<?= url('admin/whatsapp') ?>"><?= icon('back', 'ic') ?> Clientes WhatsApp</a></p>
<div class="cab-pag"><div><h1>Conectar WhatsApp</h1><p>Usa a API oficial da Meta. Sem ela, tudo funciona pelos botões que abrem a conversa.</p></div><span class="st <?= WhatsApp::ready() ? 'st-ok">Conectado' : 'st-warn">Não conectado' ?></span></div>
<form method="post" action="<?= url('admin/whatsapp/configurar') ?>" style="max-width:860px"><?= csrf_field() ?>
  <div class="caixa"><h2>1. Chaves da Meta</h2><p class="small">Em developers.facebook.com, crie um aplicativo do tipo Empresa e adicione o WhatsApp.</p>
    <div class="grid-2">
      <div class="campo"><label for="pid">ID do número de telefone</label><input id="pid" name="wa_phone_id" inputmode="numeric" value="<?= e(setting('wa_phone_id')) ?>"></div>
      <div class="campo"><label for="ver">Versão da API</label><input id="ver" name="wa_versao" required value="<?= e(setting('wa_versao', 'v23.0')) ?>"></div>
      <div class="campo"><label for="tok">Token permanente <?= $tem('wa_token') ?></label><input id="tok" type="password" name="wa_token" autocomplete="off"></div>
      <div class="campo"><label for="sec">Chave secreta do aplicativo <?= $tem('wa_app_secret') ?></label><input id="sec" type="password" name="wa_app_secret" autocomplete="off"></div></div></div>
  <div class="caixa"><h2>2. Webhook</h2>
    <?php if (setting('wa_verify_token')): ?><p>Na Meta, em WhatsApp › Configuração, cadastre estes dados e assine o campo <strong>messages</strong>.</p><dl class="dl"><dt>URL</dt><dd><code><?= e(url('webhook/whatsapp')) ?></code></dd><dt>Token de verificação</dt><dd><code><?= e(setting('wa_verify_token')) ?></code></dd></dl>
    <?php else: ?><p style="margin:0">Salve esta página uma vez para ver o endereço e o token.</p><?php endif; ?></div>
  <div class="caixa"><h2>3. Modelos de mensagem</h2><p class="small">Fora da janela de 24 horas, a Meta só entrega modelos aprovados. Crie todos em português (Brasil), categoria Utilidade, com as variáveis nesta ordem.</p>
    <div class="campo"><label for="m1">Modelo para a clínica</label><input id="m1" name="wa_modelo_orcamento" value="<?= e(setting('wa_modelo_orcamento')) ?>" placeholder="novo_orcamento"><div class="ajuda">Novo orçamento {{1}} da Facilit Saúde. Cliente: {{2}}. Procedimento: {{3}}. Responda em {{4}} ou aqui, com o código e o valor.</div></div>
    <div class="campo"><label for="m2">Modelo para o cliente</label><input id="m2" name="wa_modelo_resposta" value="<?= e(setting('wa_modelo_resposta')) ?>" placeholder="orcamento_respondido"><div class="ajuda">Olá, {{1}}! {{2}} respondeu seu orçamento de {{3}}: {{4}}. Veja em {{5}} e escolha como pagar.</div></div>
    <div class="campo"><label for="m3">Modelo do voucher</label><input id="m3" name="wa_modelo_voucher" value="<?= e(setting('wa_modelo_voucher')) ?>" placeholder="voucher_emitido"><div class="ajuda">Olá, {{1}}! Seu pagamento foi confirmado e o voucher para {{2}} está pronto: {{3}}. Só vai para quem autorizou.</div></div>
    <div class="campo"><label for="m4">Modelo do pedido de avaliação</label><input id="m4" name="wa_modelo_avaliacao" value="<?= e(setting('wa_modelo_avaliacao')) ?>" placeholder="avaliar_atendimento"><div class="ajuda">Olá, {{1}}! Como foi seu atendimento em {{2}}? Avalie em {{3}}. É voluntário e nenhum benefício depende da nota.</div></div>
    <div class="campo"><label for="bv">Boas-vindas para cliente novo</label><textarea id="bv" name="wa_boas_vindas" maxlength="600" placeholder="Olá! Conte qual consulta ou exame você procura, ou peça pelo link:"><?= e(setting('wa_boas_vindas')) ?></textarea><div class="ajuda">Em branco, nada é enviado. O link do pedido entra no final.</div></div></div>
  <button class="btn btn-lg">Salvar</button></form>
