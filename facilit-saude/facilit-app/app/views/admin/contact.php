<p><a href="<?= url('admin/whatsapp') ?>"><?= icon('back', 'ic') ?> Clientes WhatsApp</a></p>
<div class="cab-pag"><div><h1><?= e($c['nome']) ?></h1><p><?= e($c['telefone']) ?>, <?= Contacts::originLabel($c['origem']) ?>, cliente desde <?= date_br($c['created_at'], false) ?></p></div>
  <a class="btn btn-verde" target="_blank" rel="noopener" href="<?= e(wa_link($c['telefone'], 'Olá, ' . explode(' ', $c['nome'])[0] . '! Aqui é da Facilit Saúde.')) ?>"><?= icon('whatsapp') ?>Abrir conversa</a> <a class="btn" href="<?= url('admin/orcamentos/novo', ['contato' => $c['id']]) ?>">Abrir orçamento na Central</a></div>
<div class="grid-2" style="gap:16px;align-items:start">
  <div>
    <form class="caixa" method="post" action="<?= url('admin/whatsapp/' . $c['id']) ?>"><?= csrf_field() ?><input type="hidden" name="acao" value="pedido">
      <h3>Novo pedido de orçamento</h3>
      <div class="campo"><label for="servico">Consulta ou exame</label><input id="servico" name="servico" required maxlength="190"></div>
      <div class="campo"><label for="category_id">Tipo</label><select id="category_id" name="category_id"><option value="">Não sei</option><?php foreach ($cats as $k): ?><option value="<?= (int)$k['id'] ?>"><?= e($k['nome']) ?></option><?php endforeach; ?></select></div>
      <div class="campo"><label for="detalhes">Detalhes para a clínica</label><textarea id="detalhes" name="detalhes" maxlength="1000"></textarea></div>
      <button class="btn">Criar e escolher clínicas</button></form>
    <div class="caixa"><h3>Pedidos</h3><?php if (!$refs): ?><p class="muted" style="margin:0">Nenhum pedido ainda.</p><?php endif; ?>
      <?php foreach ($refs as $r): ?><div class="resumo-linha"><span><a href="<?= url('admin/encaminhamentos/' . $r['id']) ?>"><?= e($r['servico']) ?></a><br><span class="small muted"><?= e($r['clinica'] ?: 'sem clínica') ?>, <?= date_br($r['created_at'], false) ?></span></span><span><span class="st st-<?= Referrals::statusTone($r['status']) ?>"><?= Referrals::statusLabel($r['status']) ?></span></span></div><?php endforeach; ?></div>
  </div>
  <div>
    <div class="caixa" id="chat"><h3>Conversa</h3><div class="chat"><?php if (!$msgs): ?><p class="small muted">Nenhuma mensagem registrada<?= WhatsApp::ready() ? '' : '. Conecte o WhatsApp para a conversa aparecer aqui' ?>.</p><?php endif; ?>
      <?php foreach ($msgs as $m): ?><div class="msg <?= $m['direcao'] === 'out' ? 'minha' : 'outra' ?>"><?= nl2br(e($m['texto'])) ?><span class="hora"><?= date_br($m['created_at']) ?><?= $m['status'] ? ', ' . e($m['status']) : '' ?></span></div><?php endforeach; ?></div>
      <?php if (WhatsApp::ready()): ?><form class="chat-form" method="post" action="<?= url('admin/whatsapp/' . $c['id']) ?>"><?= csrf_field() ?><input type="hidden" name="acao" value="mensagem"><input name="texto" required maxlength="4000" aria-label="Mensagem" placeholder="Escreva para o cliente"><button class="btn">Enviar</button></form><?php endif; ?></div>
    <form class="caixa" method="post" action="<?= url('admin/whatsapp/' . $c['id']) ?>"><?= csrf_field() ?><input type="hidden" name="acao" value="dados">
      <h3>Dados</h3>
      <div class="grid-2"><div class="campo"><label for="nome">Nome</label><input id="nome" name="nome" required value="<?= e($c['nome']) ?>"></div><div class="campo"><label for="bairro">Bairro</label><input id="bairro" name="bairro" value="<?= e($c['bairro']) ?>"></div></div>
      <div class="campo"><label for="obs">Observação interna</label><textarea id="obs" name="observacao"><?= e($c['observacao']) ?></textarea></div>
      <p class="small muted">Autorização de uso dos dados: <?= $c['consentimento_em'] ? date_br($c['consentimento_em']) : 'não registrada' ?></p>
      <button class="btn btn-linha">Salvar</button></form>
    <div class="caixa"><h3>Pagamento informado</h3>
      <?php $pg = array_filter($refs, fn($r) => $r['clinic_id'] && !$r['order_id'] && in_array($r['status'], ['enviado', 'respondido', 'aceito', 'atendido'], true)); if ($pg): ?><p class="small muted">O cliente mandou quanto pagou? Registre aqui para conferir com o valor da clínica.</p>
      <form method="post" action="<?= url('admin/whatsapp/' . $c['id']) ?>"><?= csrf_field() ?><div class="grid-2"><div class="campo"><label for="rid">Atendimento</label><select id="rid" name="referral_id"><?php foreach ($pg as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['codigo'] . ', ' . $r['clinica']) ?></option><?php endforeach; ?></select></div><div class="campo"><label for="vlp">Valor informado (R$)</label><input id="vlp" name="valor" inputmode="decimal" required></div></div><button class="btn btn-linha" name="acao" value="pagou">Registrar pagamento informado</button></form><?php endif; ?>
      <?php foreach ($cupons as $k): ?><div class="resumo-linha"><span>Sorteio de <?= e(date('m/Y', strtotime($k['mes'] . '-01'))) ?></span><strong><?= (int)$k['n'] ?> cupo<?= (int)$k['n'] === 1 ? 'm' : 'ns' ?></strong></div><?php endforeach; ?>
      <?php if (!$cupons && Premiacao::ativo()): ?><p class="muted" style="margin:10px 0 0">Nenhum cupom ainda.</p><?php endif; ?></div>
    <div class="caixa"><h3>Indicações</h3><p>Código para indicar amigos: <strong><?= e($c['codigo']) ?></strong><?= $c['padrinho'] ? '<br>Indicado por ' . e($c['padrinho']) : '' ?></p>
      <?php foreach ($indicados as $i): ?><div class="resumo-linha"><a href="<?= url('admin/whatsapp/' . $i['id']) ?>"><?= e($i['nome']) ?></a><span class="small muted"><?= date_br($i['created_at'], false) ?></span></div><?php endforeach; ?></div>
  </div>
</div>
