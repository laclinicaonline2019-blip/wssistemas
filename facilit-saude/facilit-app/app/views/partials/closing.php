<?php $s = Fechamento::situacao($f); $saldo = Fechamento::saldo($f); $lista = $admin ? 'admin/recebimentos' : 'painel/fechamentos'; ?>
<p class="nao-imprimir"><a href="<?= url($lista) ?>"><?= icon('back', 'ic') ?> <?= $admin ? 'Receber das clínicas' : 'Comissões a pagar' ?></a></p>
<div class="cab-pag"><div><h1>Fechamento nº <?= (int)$f['id'] ?></h1><p><?= e($f['clinica']) ?>, CNPJ <?= e($f['cnpj']) ?>. Atendimentos até <?= date_br($f['ate'], false) ?>.</p></div>
  <div style="display:flex;gap:8px;align-items:center"><span class="st st-<?= Fechamento::tone($s) ?>"><?= Fechamento::label($s) ?></span><button class="btn btn-linha btn-sm nao-imprimir" type="button" data-print>Imprimir</button></div></div>
<div class="kpis">
  <div class="kpi"><div class="v"><?= (int)$f['qtd'] ?></div><div class="r">atendimentos pagos na clínica</div></div>
  <div class="kpi"><div class="v"><?= money($f['total_comissao']) ?></div><div class="r">comissão sobre <?= money($f['total_vendas']) ?></div></div>
  <div class="kpi"><div class="v"><?= money($f['recebido']) ?></div><div class="r">já baixado</div></div>
  <div class="kpi destaque"><div class="v"><?= money($saldo) ?></div><div class="r"><?= $saldo > 0 ? 'vence em ' . date_br($f['vencimento'], false) : 'nada a pagar' ?></div></div>
</div>
<div class="grid-2" style="gap:16px;align-items:start">
  <div>
    <h2>Atendimentos</h2>
    <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Data</th><th>Cliente</th><th class="num">Pago</th><th class="num">Comissão</th></tr></thead><tbody>
      <?php foreach ($itens as $r): ?><tr><td><?= date_br($r['done_at'], false) ?><br><a class="small" href="<?= url(($admin ? 'admin/encaminhamentos/' : 'painel/orcamentos/') . $r['id']) ?>"><?= e($r['codigo']) ?></a></td><td><?= e($r['cliente']) ?><br><span class="small muted"><?= e($r['servico']) ?></span></td><td class="num"><?= money($r['valor_pago']) ?></td><td class="num"><?= money($r['commission_value']) ?><br><span class="small muted"><?= pct($r['commission_pct']) ?></span></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </div>
  <div>
    <?php if (!$admin && $saldo > 0): ?><div class="caixa"><h3>Como pagar</h3><p style="white-space:pre-line;margin:0"><?= e(setting('cobranca_instrucoes', 'Fale com a Facilit Saúde para combinar o pagamento.')) ?></p></div><?php endif; ?>
    <?php if ($admin && $saldo > 0): ?>
    <form class="caixa nao-imprimir" method="post" action="<?= url('admin/recebimentos/' . $f['id']) ?>">
      <?= csrf_field() ?><input type="hidden" name="acao" value="baixa">
      <h3>Dar baixa</h3>
      <div class="grid-2">
        <div class="campo"><label for="valor">Valor recebido (R$)</label><input id="valor" name="valor" inputmode="decimal" required value="<?= number_format($saldo, 2, ',', '.') ?>"></div>
        <div class="campo"><label for="pago_em">Recebido em</label><input id="pago_em" type="date" name="pago_em" required value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
        <div class="campo"><label for="forma">Forma</label><select id="forma" name="forma"><?php foreach (Fechamento::FORMAS as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="obs">Observação</label><input id="obs" name="observacao" maxlength="250"></div>
      </div>
      <button class="btn btn-verde btn-bloco"><?= icon('check') ?>Dar baixa</button>
      <p class="small muted" style="margin:8px 0 0">Para baixa parcial, informe um valor menor.</p>
    </form>
    <div class="caixa nao-imprimir"><h3>Cobrar</h3>
      <?php if ($w = wa_link($f['whatsapp'] ?: $f['telefone'], 'Olá! A comissão da Facilit Saúde (fechamento nº ' . $f['id'] . ') é de ' . money($saldo) . ', com vencimento em ' . date_br($f['vencimento'], false) . ".\n\n" . setting('cobranca_instrucoes', '') . "\n\nDetalhes: " . url('painel/fechamentos/' . $f['id']))): ?>
      <a class="btn btn-linha btn-bloco" target="_blank" rel="noopener" href="<?= e($w) ?>"><?= icon('whatsapp') ?>Cobrar pelo WhatsApp</a><?php endif; ?>
      <form class="linha-form" style="margin-top:12px" method="post" action="<?= url('admin/recebimentos/' . $f['id']) ?>"><?= csrf_field() ?><input type="hidden" name="acao" value="vencimento">
        <div><label for="venc">Novo vencimento</label><input id="venc" type="date" name="vencimento" min="<?= date('Y-m-d') ?>" value="<?= e(max($f['vencimento'], date('Y-m-d'))) ?>"></div><button class="btn btn-linha">Mudar</button></form>
    </div>
    <?php endif; ?>
    <div class="caixa"><h3>Baixas</h3>
      <?php if (!$baixas): ?><p class="muted" style="margin:0">Nenhum recebimento registrado.</p><?php endif; ?>
      <?php foreach ($baixas as $b): $x = (bool)$b['desfeita_em']; ?>
      <div class="resumo-linha" style="align-items:center;<?= $x ? 'opacity:.55' : '' ?>"><span><strong><?= money($b['valor']) ?></strong> <?= e(Fechamento::FORMAS[$b['forma']] ?? $b['forma']) ?>, <?= date_br($b['pago_em'], false) ?><?= $x ? ' (desfeita)' : '' ?><?php if ($b['observacao']): ?><br><span class="small muted"><?= e($b['observacao']) ?></span><?php endif; ?></span>
        <?php if ($admin && !$x): ?><form class="nao-imprimir" method="post" action="<?= url('admin/recebimentos/' . $f['id']) ?>" data-confirm="Desfazer esta baixa? O valor volta a ficar em aberto."><?= csrf_field() ?><input type="hidden" name="baixa" value="<?= (int)$b['id'] ?>"><button class="btn btn-linha btn-sm" name="acao" value="desfazer">Desfazer</button></form><?php endif; ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
