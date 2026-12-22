<?php $aberto = in_array($r['status'], ['novo', 'enviado', 'respondido', 'recusado'], true); ?>
<p><a href="<?= url('admin/encaminhamentos') ?>"><?= icon('back', 'ic') ?> Clientes nas clínicas</a></p>
<div class="cab-pag"><div><h1><?= e($r['servico']) ?></h1><p><?= e($r['codigo']) ?>, pedido por <a href="<?= url('admin/whatsapp/' . $r['contact_id']) ?>"><?= e($r['cliente']) ?></a> em <?= date_br($r['created_at']) ?></p></div><span class="st st-<?= Referrals::statusTone($r['status']) ?>"><?= Referrals::statusLabel($r['status']) ?></span></div>
<div class="grid-2" style="gap:16px;align-items:start">
  <div>
    <div class="caixa"><h3>Pedido</h3><dl class="dl"><dt>Telefone</dt><dd><?= e($r['cliente_telefone']) ?></dd><dt>Bairro</dt><dd><?= e($r['cliente_bairro'] ?: '—') ?></dd><dt>Tipo</dt><dd><?= e($r['categoria'] ?: '—') ?></dd><dt>Detalhes</dt><dd><?= nl2br(e($r['detalhes'] ?: '—')) ?></dd>
      <?php if ($r['clinica']): ?><dt>Clínica</dt><dd><?= e($r['clinica']) ?></dd><dt>Orçamento</dt><dd><?= $r['valor'] !== null ? money($r['valor']) . ', vale até ' . date_br($r['valido_ate'], false) : 'aguardando' ?></dd><?php if ($r['resposta'] || $r['motivo']): ?><dt>Resposta</dt><dd><?= e($r['resposta'] ?: $r['motivo']) ?></dd><?php endif; ?><dt>Pagamento</dt><dd><?= Referrals::formaLabel($r['forma']) ?></dd><?php endif; ?>
      <?php if ($r['status'] === 'atendido'): ?><dt>Valor pago</dt><dd><?= money($r['valor_pago']) ?> em <?= date_br($r['done_at']) ?></dd><dt>Comissão</dt><dd><?= money($r['commission_value']) ?> (<?= pct($r['commission_pct']) ?>)</dd><?php endif; ?></dl>
      <?php if ($pedido): ?><p style="margin:12px 0 0"><a href="<?= url('admin/pedidos/' . $pedido['id']) ?>">Pedido <?= e($pedido['codigo']) ?></a>: <?= e(order_status_label($pedido['status'])) ?></p><?php endif; ?>
      <?php if ($r['closing_id']): ?><p style="margin:12px 0 0">Comissão cobrada no <a href="<?= url('admin/recebimentos/' . $r['closing_id']) ?>">fechamento nº <?= (int)$r['closing_id'] ?></a></p><?php endif; ?></div>
    <?php if ($grupo): ?><div class="caixa"><h3>Clínicas consultadas</h3>
      <?php foreach ($grupo as $g): ?><div class="resumo-linha" style="align-items:center"><span><a href="<?= url('admin/encaminhamentos/' . $g['id']) ?>"><?= e($g['clinica']) ?></a><br><span class="st st-<?= Referrals::statusTone($g['status']) ?>"><?= Referrals::statusLabel($g['status']) ?></span> <?= $g['valor'] !== null ? money($g['valor']) : '' ?></span>
        <?php if ($g['status'] === 'enviado' && ($w = wa_link(WhatsApp::clinicPhone($g), WhatsApp::requestText($g)))): ?><a class="btn btn-linha btn-sm" target="_blank" rel="noopener" href="<?= e($w) ?>"><?= icon('whatsapp') ?>Avisar clínica</a>
        <?php elseif ($g['status'] === 'respondido'): ?><a class="btn btn-linha btn-sm" target="_blank" rel="noopener" href="<?= e(wa_link($g['cliente_telefone'], WhatsApp::answerText($g))) ?>"><?= icon('whatsapp') ?>Avisar cliente</a><?php endif; ?></div><?php endforeach; ?>
      <p class="small" style="margin:12px 0 0"><a href="<?= url('orcamento/' . $r['grupo']) ?>" target="_blank">Ver a página do cliente</a></p></div><?php endif; ?>
  </div>
  <div>
    <?php if ($aberto): ?><form class="caixa" method="post" action="<?= url('admin/encaminhamentos/' . $r['id']) ?>"><?= csrf_field() ?>
      <h3>Enviar para clínicas</h3><p class="small muted">Escolha uma ou mais para comparar preços. As que oferecem o serviço vêm primeiro.</p>
      <?php foreach ($clinicas as $c): $inad = (int)$c['inadimplente']; ?><label class="check" style="margin-bottom:8px;<?= $inad ? 'opacity:.55' : '' ?>"><input type="checkbox" name="clinicas[]" value="<?= (int)$c['id'] ?>" <?= $inad ? 'disabled' : '' ?>> <span><?= e($c['nome']) ?> <span class="small muted"><?= e($c['bairro']) ?><?= $c['oferece'] ? ', oferece o serviço' : '' ?><?= $inad ? ', inadimplente' : '' ?></span></span></label><?php endforeach; ?>
      <?php if (!$clinicas): ?><p class="muted">Todas as clínicas ativas já receberam este pedido.</p><?php else: ?><button class="btn btn-verde" name="acao" value="encaminhar"><?= icon('arrow') ?>Enviar pedido</button><?php endif; ?></form><?php endif; ?>
    <?php if ($r['clinic_id'] && !$r['order_id'] && in_array($r['status'], ['enviado', 'respondido', 'aceito'], true)): ?><form class="caixa linha-form" method="post" action="<?= url('admin/encaminhamentos/' . $r['id']) ?>"><?= csrf_field() ?>
      <div><label for="vp">Foi atendido e pagou na clínica (R$)</label><input id="vp" name="valor_pago" inputmode="decimal" required value="<?= $r['valor'] !== null ? number_format((float)$r['valor'], 2, ',', '.') : '' ?>"></div><button class="btn" name="acao" value="atendido">Registrar</button></form><?php endif; ?>
    <?php if ($r['status'] === 'atendido' && $r['forma'] === 'clinica' && !$r['closing_id']): ?><form class="caixa linha-form" method="post" action="<?= url('admin/encaminhamentos/' . $r['id']) ?>"><?= csrf_field() ?>
      <div><label for="vp">Corrigir valor pago (R$)</label><input id="vp" name="valor_pago" inputmode="decimal" required value="<?= number_format((float)$r['valor_pago'], 2, ',', '.') ?>"></div><button class="btn btn-linha" name="acao" value="corrigir">Corrigir</button></form><?php endif; ?>
    <?php if (!$r['order_id'] && !$r['closing_id'] && $r['status'] !== 'cancelado'): ?><form class="caixa linha-form" method="post" action="<?= url('admin/encaminhamentos/' . $r['id']) ?>" data-confirm="Cancelar este encaminhamento?"><?= csrf_field() ?>
      <div><label for="mt">Cancelar encaminhamento</label><input id="mt" name="motivo" required maxlength="250" placeholder="Motivo"></div><button class="btn btn-perigo" name="acao" value="cancelar">Cancelar</button></form><?php endif; ?>
  </div>
</div>
