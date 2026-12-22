<?php
$pago = !in_array($o['status'], ['aguardando_pagamento', 'expirado', 'cancelado'], true) || $o['paid_at'];
$etapas = [
    ['Pedido feito', $o['created_at'], true],
    ['Pagamento aprovado', $o['paid_at'], (bool)$o['paid_at']],
    ['Clínica aceitou', $o['confirmed_at'], (bool)$o['confirmed_at']],
    ['Atendimento agendado', $o['agendado_para'], (bool)$o['agendado_para']],
    ['Atendimento realizado', $o['done_at'], (bool)$o['done_at']],
];
$ativo = in_array($o['status'], ['pago', 'confirmado', 'agendado'], true);
?>
<div class="wrap" style="padding:24px 0 56px">
  <p><a href="<?= url('meus-pedidos') ?>"><?= icon('back', 'ic') ?> Meus pedidos</a></p>
  <div class="sacola-layout" style="padding-top:0">
    <div>
      <div class="caixa">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
          <h1 style="font-size:1.5rem;margin:0">Pedido <?= e($o['codigo']) ?></h1>
          <span class="st st-<?= order_status_tone($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span>
        </div>
        <?php if ($o['status'] === 'aguardando_pagamento'): ?>
          <div class="flash flash-warn" style="justify-content:space-between;align-items:center;flex-wrap:wrap">Seu pedido está reservado. Falta só o pagamento.<a class="btn btn-sm" href="<?= url('pagamento/' . $o['codigo']) ?>">Pagar agora</a></div>
        <?php elseif (in_array($o['status'], ['cancelado', 'estornado', 'expirado'], true) && $o['motivo_cancelamento']): ?>
          <p class="muted" style="margin:10px 0 0"><?= e(preg_replace('/^\[\w+\]\s*/', '', $o['motivo_cancelamento'])) ?></p>
        <?php endif; ?>
      </div>

      <?php if ($pago && !in_array($o['status'], ['cancelado', 'estornado'], true)): ?>
      <div class="voucher" style="margin-top:16px">
        <div class="voucher-topo">
          <div class="small" style="opacity:.8">Voucher Facilit Saúde</div>
          <h2><?= e($clinic['nome']) ?></h2>
          <div class="small" style="opacity:.85"><?= e($clinic['endereco'] . ', ' . $clinic['numero'] . ' — ' . $clinic['bairro']) ?></div>
        </div>
        <div class="voucher-corte"></div>
        <div class="voucher-corpo">
          <div class="small muted">Apresente este código na recepção</div>
          <div class="codigo-voucher" id="voucher"><?= e($o['voucher']) ?></div>
          <?php if ($o['agendado_para']): ?><p style="margin:6px 0 0"><?= icon('calendar', 'ic') ?> <strong><?= date('d/m/Y \à\s H:i', strtotime($o['agendado_para'])) ?></strong></p><?php endif; ?>
          <p class="small muted" style="margin:6px 0 0">Válido até <?= date_br($o['valido_ate'], false) ?>. Leve documento com foto.</p>
        </div>
      </div>
      <?php endif; ?>

      <div class="caixa" style="margin-top:16px">
        <h2>Procedimentos</h2>
        <?php foreach ($items as $it): ?><div class="resumo-linha"><span><?= (int)$it['quantidade'] ?>× <?= e($it['titulo']) ?></span><span><?= money($it['total']) ?></span></div><?php endforeach; ?>
        <?php if ($o['desconto'] > 0): ?><div class="resumo-linha" style="color:var(--verde-esc)"><span>Desconto</span><span>− <?= money($o['desconto']) ?></span></div><?php endif; ?>
        <div class="resumo-total"><span>Total pago</span><span><?= money($o['total']) ?></span></div>
        <?php if ($o['forma_pagamento']): ?><p class="small muted" style="margin:4px 0 0">Pagamento: <?= e(ucfirst($o['forma_pagamento'])) ?> via <?= e(gateway_label($o['gateway'])) ?></p><?php endif; ?>
      </div>

      <div class="caixa" id="chat">
        <h2>Conversa com a clínica</h2>
        <?php if (!$pago): ?>
          <p class="muted">O chat abre depois que o pagamento for aprovado.</p>
        <?php else: ?>
          <div class="chat">
            <?php if (!$msgs): ?><p class="muted small">A clínica vai entrar em contato por aqui para combinar o horário. Você também pode mandar uma mensagem.</p><?php endif; ?>
            <?php foreach ($msgs as $m): ?>
              <div class="msg <?= $m['autor'] === 'paciente' ? 'minha' : 'outra' ?>"><?= nl2br(e($m['texto'])) ?><span class="hora"><?= $m['autor'] === 'paciente' ? 'Você' : 'Clínica' ?>, <?= date_br($m['created_at']) ?></span></div>
            <?php endforeach; ?>
          </div>
          <?php if ($ativo || $o['status'] === 'realizado'): ?>
          <form class="chat-form" method="post" action="<?= url('pedido/' . $o['codigo'] . '/mensagem') ?>">
            <?= csrf_field() ?><input name="texto" placeholder="Escreva para a clínica" required maxlength="2000" aria-label="Mensagem"><button class="btn"><?= icon('chat') ?>Enviar</button>
          </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <?php if ($o['status'] === 'realizado'): ?>
      <div class="caixa" id="avaliar">
        <?php if ($review): ?>
          <h2>Sua avaliação</h2>
          <p style="margin:0"><span class="estrelas"><?= stars((float)$review['nota']) ?></span> <strong><?= number_format((float)$review['nota'], 1, ',', '') ?></strong></p>
          <div class="crit small muted" style="display:flex;gap:12px;flex-wrap:wrap;margin:4px 0 8px"><?php foreach (Reviews::CRITERIOS as $k => $lbl): ?><span><?= e($lbl) ?>: <?= (int)$review[$k] ?>★</span><?php endforeach; ?></div>
          <?php if ($review['comentario']): ?><p><?= e($review['comentario']) ?></p><?php endif; ?>
          <?php if ($review['resposta']): ?><div class="resposta"><strong>Resposta da clínica:</strong> <?= e($review['resposta']) ?></div><?php endif; ?>
          <p class="small muted" style="margin:10px 0 0">Sua avaliação aparece na página da clínica com o seu primeiro nome.</p>
        <?php else: ?>
          <h2>Como foi o atendimento?</h2>
          <p class="muted small">Sua avaliação é pública e ajuda outros pacientes a escolher. Só quem foi atendido pode avaliar.</p>
          <form method="post" action="<?= url('pedido/' . $o['codigo'] . '/avaliar') ?>">
            <?= csrf_field() ?>
            <div class="crit-form">
            <?php foreach (Reviews::CRITERIOS as $k => $lbl): ?>
              <span><?= e($lbl) ?></span>
              <div class="estrelas-input" role="radiogroup" aria-label="<?= e($lbl) ?>">
                <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="<?= $k . $i ?>" name="<?= $k ?>" value="<?= $i ?>" required><label for="<?= $k . $i ?>" title="<?= $i ?> estrela<?= $i > 1 ? 's' : '' ?>">★</label><?php endfor; ?>
              </div>
            <?php endforeach; ?>
            </div>
            <div class="campo"><label>Você recomendaria esta clínica?</label>
              <label class="check" style="display:inline-flex;margin-right:18px"><input type="radio" name="recomenda" value="1" checked> Sim</label>
              <label class="check" style="display:inline-flex"><input type="radio" name="recomenda" value="0"> Não</label></div>
            <div class="campo"><label for="comentario">Conte como foi (opcional)</label><textarea id="comentario" name="comentario" maxlength="1000"></textarea></div>
            <button class="btn btn-verde">Publicar avaliação</button>
          </form>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <aside>
      <div class="caixa">
        <h3>Andamento</h3>
        <ol class="linha-tempo">
          <?php foreach ($etapas as [$nome, $quando, $feito]): ?>
            <li class="<?= $feito ? 'feito' : '' ?>"><span class="pt"><?= $feito ? icon('check') : '' ?></span><div><strong><?= e($nome) ?></strong><?php if ($feito && $quando): ?><br><span class="small muted"><?= date_br($quando) ?></span><?php endif; ?></div></li>
          <?php endforeach; ?>
        </ol>
      </div>
      <div class="caixa">
        <h3><?= e($clinic['nome']) ?></h3>
        <p class="small muted"><?= e($clinic['endereco'] . ', ' . $clinic['numero'] . ' — ' . $clinic['bairro'] . ', ' . $clinic['cidade']) ?></p>
        <?php if ($ativo && $clinic['whatsapp']): ?>
          <a class="btn btn-linha btn-bloco btn-sm" target="_blank" rel="noopener" href="<?= e(wa_link($clinic['whatsapp'], 'Olá! Sou paciente da Facilit Saúde, pedido ' . $o['codigo'] . '.')) ?>"><?= icon('whatsapp') ?>WhatsApp da clínica</a>
        <?php endif; ?>
        <a class="btn btn-linha btn-bloco btn-sm" style="margin-top:8px" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= rawurlencode($clinic['endereco'] . ', ' . $clinic['numero'] . ', ' . $clinic['bairro'] . ', ' . $clinic['cidade']) ?>"><?= icon('pin') ?>Como chegar</a>
      </div>
      <?php if (in_array($o['status'], ['aguardando_pagamento', 'pago', 'confirmado'], true)): ?>
      <form class="caixa" method="post" action="<?= url('pedido/' . $o['codigo'] . '/cancelar') ?>" data-confirm="Cancelar o pedido? Se já foi pago, o valor será estornado.">
        <?= csrf_field() ?>
        <h3>Cancelar pedido</h3>
        <p class="small muted">Você pode cancelar enquanto o atendimento não for agendado.<?= $o['paid_at'] ? ' O valor volta pelo mesmo meio de pagamento.' : '' ?></p>
        <input name="motivo" placeholder="Motivo (opcional)" style="margin-bottom:8px">
        <button class="btn btn-perigo btn-sm btn-bloco">Cancelar pedido</button>
      </form>
      <?php endif; ?>
    </aside>
  </div>
</div>
