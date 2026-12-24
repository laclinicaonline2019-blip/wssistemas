<?php $ativo = in_array($o['status'], ['pago', 'confirmado', 'agendado'], true); ?>
<p><a href="<?= url('painel/pedidos') ?>"><?= icon('back', 'ic') ?> Pedidos</a></p>
<div class="cab-pag">
  <div><h1>Pedido <?= e($o['codigo']) ?></h1><p>Feito em <?= date_br($o['created_at']) ?><?= $o['paid_at'] ? ', pago em ' . date_br($o['paid_at']) : '' ?></p></div>
  <span class="st st-<?= order_status_tone($o['status']) ?>" style="font-size:.95rem"><?= e(order_status_label($o['status'])) ?></span>
</div>

<div class="sacola-layout" style="padding:0">
  <div>
    <?php if ($o['status'] === 'pago'): ?>
    <form class="caixa" method="post" action="<?= url('painel/pedido/' . $o['id'] . '/aceitar') ?>" style="border-color:var(--verde)">
      <?= csrf_field() ?>
      <h2>Novo pedido: aceite para o paciente saber que vai ser atendido</h2>
      <div class="campo"><label for="mensagem">Mensagem para o paciente (opcional)</label>
        <textarea id="mensagem" name="mensagem" placeholder="Ex.: Olá! Temos horários amanhã às 8h ou às 14h. Qual prefere?"></textarea></div>
      <button class="btn btn-verde btn-lg"><?= icon('check') ?>Aceitar pedido</button>
    </form>
    <?php endif; ?>

    <?php if ($ativo): ?>
    <div class="grid-2" style="gap:16px">
      <form class="caixa" method="post" action="<?= url('painel/pedido/' . $o['id'] . '/agendar') ?>">
        <?= csrf_field() ?>
        <h3><?= icon('calendar', 'ic') ?> <?= $o['agendado_para'] ? 'Remarcar' : 'Agendar' ?></h3>
        <div class="campo"><input type="datetime-local" name="agendado_para" required value="<?= $o['agendado_para'] ? date('Y-m-d\TH:i', strtotime($o['agendado_para'])) : '' ?>" min="<?= date('Y-m-d\T00:00') ?>" aria-label="Data e hora"></div>
        <div class="campo"><input name="obs" placeholder="Orientação (ex.: chegar 15 min antes, em jejum)" aria-label="Orientação"></div>
        <button class="btn btn-bloco">Salvar e avisar o paciente</button>
      </form>
      <form class="caixa" method="post" action="<?= url('painel/pedido/' . $o['id'] . '/realizar') ?>">
        <?= csrf_field() ?>
        <h3><?= icon('check', 'ic') ?> Paciente atendido</h3>
        <p class="small muted">Digite o código que o paciente apresentou ou <a href="<?= url('painel/voucher') ?>">leia o QR Code</a>. Em pacotes, registra a próxima sessão.</p>
        <div class="campo"><input name="voucher" required maxlength="300" placeholder="K7Q2-MX4P" autocomplete="off" style="font-weight:700" aria-label="Voucher"></div>
        <button class="btn btn-verde btn-bloco">Confirmar atendimento</button>
      </form>
    </div>
    <?php endif; ?>

    <?php if ($vouchers): ?><div class="caixa"><h2>Vouchers</h2><?php foreach ($vouchers as $v): $s = Vouchers::SITUACOES[Vouchers::situacao($v)]; ?><div class="resumo-linha"><span><?= e($v['titulo']) ?><br><span class="small muted"><?= (int)$v['usadas'] ?> de <?= (int)$v['sessoes'] ?> usada<?= (int)$v['sessoes'] > 1 ? 's' : '' ?>, vale até <?= date_br($v['valido_ate'], false) ?></span></span><span class="st st-<?= $s[1] ?>"><?= $s[0] ?></span></div><?php endforeach; ?></div><?php endif; ?>

    <div class="caixa">
      <h2>Procedimentos</h2>
      <?php foreach ($items as $it): ?><div class="resumo-linha"><span><?= (int)$it['quantidade'] ?>× <?= e($it['titulo']) ?></span><span><?= money($it['total']) ?></span></div><?php endforeach; ?>
      <?php if ($o['desconto'] > 0): ?><div class="resumo-linha"><span>Cupom (<?= $o['cupom_custeado_por'] === 'plataforma' ? 'pago pela plataforma' : 'pago pela clínica' ?>)</span><span>− <?= money($o['desconto']) ?></span></div><?php endif; ?>
      <div class="resumo-total"><span><?= $o['paid_at'] ? 'Total pago' : 'Total' ?></span><span><?= money($o['total']) ?></span></div>
      <dl class="dl" style="margin-top:10px">
        <?php if (Auth::pode('financeiro')): ?><dt>Comissão Facilit (<?= pct($o['commission_pct']) ?>)</dt><dd><?= money($o['commission_value']) ?></dd>
        <dt>Valor da clínica (split)</dt><dd style="color:var(--verde-esc)"><?= money($o['clinic_value']) ?></dd><?php endif; ?>
        <dt>Recebimento</dt><dd><?= e(gateway_label($o['gateway'])) ?><?= $o['forma_pagamento'] ? ' — ' . e($o['forma_pagamento']) : '' ?></dd>
      </dl>
      <?php if ($o['observacao']): ?><div class="flash flash-info" style="margin-bottom:0"><strong>Recado do paciente:</strong>&nbsp;<?= e($o['paid_at'] ? $o['observacao'] : Contatos::limpar($o['observacao'])) ?></div><?php endif; ?>
    </div>

    <div class="caixa" id="chat">
      <h2>Conversa com o paciente</h2>
      <div class="chat">
        <?php if (!$msgs): ?><p class="small muted">Use este chat para combinar o horário e mandar orientações. Tudo fica registrado no pedido.</p><?php endif; ?>
        <?php foreach ($msgs as $m): ?>
          <div class="msg <?= $m['autor'] === 'clinica' ? 'minha' : 'outra' ?>"><?= nl2br(e($m['texto'])) ?><span class="hora"><?= $m['autor'] === 'clinica' ? 'Clínica' : e(explode(' ', $pac['nome'])[0]) ?>, <?= date_br($m['created_at']) ?></span></div>
        <?php endforeach; ?>
      </div>
      <?php if ($ativo || $o['status'] === 'realizado'): ?>
      <form class="chat-form" method="post" action="<?= url('painel/pedido/' . $o['id'] . '/mensagem') ?>">
        <?= csrf_field() ?><input name="texto" placeholder="Escreva para o paciente" required maxlength="2000" aria-label="Mensagem"><button class="btn"><?= icon('chat') ?>Enviar</button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <aside>
    <div class="caixa">
      <h3>Paciente</h3>
      <dl class="dl">
        <dt>Nome</dt><dd><?= e($pac['nome']) ?></dd>
        <?php if ($o['paid_at']): ?>
        <dt>Celular</dt><dd><?= e($pac['telefone']) ?></dd>
        <dt>CPF</dt><dd><?= e($pac['cpf']) ?></dd>
        <?php endif; ?>
        <dt>Bairro</dt><dd><?= e($pac['bairro'] ?: '—') ?></dd>
      </dl>
      <?php if ($ativo && $pac['telefone']): ?>
        <a class="btn btn-linha btn-bloco btn-sm" style="margin-top:12px" target="_blank" rel="noopener" href="<?= e(wa_link($pac['telefone'], 'Olá, ' . explode(' ', $pac['nome'])[0] . '! Aqui é da ' . $c['nome'] . ', sobre o seu pedido ' . $o['codigo'] . ' da Facilit Saúde.')) ?>"><?= icon('whatsapp') ?>Chamar no WhatsApp</a>
      <?php endif; ?>
    </div>
    <?php if ($ativo): ?>
    <form class="caixa" method="post" action="<?= url('painel/pedido/' . $o['id'] . '/cancelar') ?>" data-confirm="Recusar/cancelar este pedido? O paciente recebe o estorno.">
      <?= csrf_field() ?>
      <h3>Não pode atender?</h3>
      <p class="small muted">O pedido é cancelado e o valor estornado ao paciente.</p>
      <input name="motivo" required placeholder="Motivo para o paciente" style="margin-bottom:8px" aria-label="Motivo">
      <button class="btn btn-perigo btn-bloco btn-sm">Recusar pedido</button>
    </form>
    <?php endif; ?>
  </aside>
</div>
