<div class="cab-pag"><div><h1>Clientes WhatsApp</h1><p>Todos os clientes que pediram atendimento e para onde foram.</p></div>
  <a class="btn btn-linha" href="<?= url('admin/whatsapp/configurar') ?>"><?= icon('settings') ?><?= WhatsApp::ready() ? 'WhatsApp conectado' : 'Conectar WhatsApp' ?></a></div>
<?php if (!WhatsApp::ready()): ?><div class="flash flash-info"><span>As mensagens ainda não entram sozinhas. Cadastre o cliente abaixo ou mande este link na conversa: <strong id="lk"><?= e(url('pedir-orcamento')) ?></strong> <button class="btn btn-linha btn-sm" type="button" data-copy="lk">Copiar</button></span></div><?php endif; ?>
<div class="kpis">
  <div class="kpi"><div class="v"><?= $kpi['novos'] ?></div><div class="r">clientes novos no mês</div></div>
  <div class="kpi"><div class="v"><?= $kpi['pedidos'] ?></div><div class="r">pedidos de orçamento no mês</div></div>
  <div class="kpi destaque"><div class="v"><?= $kpi['atendidos'] ?></div><div class="r">atendidos nas clínicas no mês</div></div>
</div>
<form class="caixa" method="post" action="<?= url('admin/whatsapp') ?>" style="margin-bottom:18px"><?= csrf_field() ?>
  <h3>Cadastrar cliente</h3>
  <div class="grid-3">
    <div class="campo"><label for="nome">Nome</label><input id="nome" name="nome" required maxlength="150" value="<?= e(old('nome')) ?>"></div>
    <div class="campo"><label for="telefone">WhatsApp</label><input id="telefone" name="telefone" type="tel" required data-mask="tel" value="<?= e(old('telefone')) ?>"></div>
    <div class="campo"><label for="bairro">Bairro</label><input id="bairro" name="bairro" maxlength="100" value="<?= e(old('bairro')) ?>"></div>
    <div class="campo"><label for="servico">Consulta ou exame</label><input id="servico" name="servico" maxlength="190" value="<?= e(old('servico')) ?>"></div>
    <div class="campo"><label for="category_id">Tipo</label><select id="category_id" name="category_id"><option value="">Não sei</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="campo"><label for="indicacao">Código de quem indicou</label><input id="indicacao" name="indicacao" maxlength="10" placeholder="Opcional" value="<?= e(old('indicacao')) ?>"></div>
  </div>
  <label class="check campo"><input type="checkbox" name="aceite" value="1"> <span>O cliente autorizou enviar os dados dele às clínicas.</span></label>
  <button class="btn btn-verde"><?= icon('plus') ?>Cadastrar</button>
</form>
<form class="periodo"><input name="q" value="<?= e($q) ?>" placeholder="Nome, telefone ou código" aria-label="Buscar" style="width:240px">
  <select name="origem" style="width:auto" aria-label="Origem"><option value="">Todas as origens</option><?php foreach (['whatsapp', 'site'] as $o): ?><option value="<?= $o ?>" <?= $origem === $o ? 'selected' : '' ?>><?= Contacts::originLabel($o) ?></option><?php endforeach; ?></select>
  <button class="btn btn-sm">Filtrar</button><a class="btn btn-linha btn-sm" href="<?= url('admin/whatsapp', ['q' => $q, 'origem' => $origem, 'exportar' => 'csv']) ?>"><?= icon('doc') ?>Baixar planilha</a></form>
<div class="tabela-wrap"><table class="tabela"><thead><tr><th>Cliente</th><th>WhatsApp</th><th>Bairro</th><th>Origem</th><th class="num">Pedidos</th><th class="num">Atendidos</th><th>Desde</th></tr></thead><tbody>
  <?php foreach ($list as $c): ?><tr><td><a href="<?= url('admin/whatsapp/' . $c['id']) ?>"><strong><?= e($c['nome']) ?></strong></a><?php if ((int)$c['nao_lidas']): ?> <span class="st st-ok"><?= (int)$c['nao_lidas'] ?> nova<?= (int)$c['nao_lidas'] > 1 ? 's' : '' ?></span><?php endif; ?></td><td><?= e($c['telefone']) ?></td><td><?= e($c['bairro'] ?: '—') ?></td><td><?= Contacts::originLabel($c['origem']) ?></td><td class="num"><?= (int)$c['pedidos'] ?></td><td class="num"><?= (int)$c['atendidos'] ?></td><td><?= date_br($c['created_at'], false) ?></td></tr><?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="7" class="vazio">Nenhum cliente encontrado.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($soltas): ?><h2 style="margin-top:22px">Mensagens de clínicas sem orçamento identificado</h2>
<div class="caixa"><?php foreach ($soltas as $m): ?><div class="resumo-linha"><span><strong><?= e($m['nome']) ?></strong>: <?= e($m['texto']) ?></span><span class="small muted"><?= date_br($m['created_at']) ?></span></div><?php endforeach; ?></div><?php endif; ?>
