<div class="cab-pag"><div><h1>Comissões</h1><p>Vendas já feitas mantêm a comissão da compra.</p></div></div>
<div class="caixa"><h2>Qual comissão vale?</h2><p>A primeira que existir, nesta ordem:</p><ol class="ordem-com"><li><strong>Campanha específica</strong>, só quando você configura uma para ela.</li><li><strong>Procedimento</strong> naquela clínica ou filial.</li><li><strong>Categoria</strong> naquela clínica ou filial.</li><li><strong>Geral negociada</strong> com a clínica ou filial.</li><li><strong>Padrão da categoria</strong>.</li><li><strong>Padrão da plataforma</strong>.</li></ol><p class="small muted" style="margin:0">Nos quatro primeiros níveis, a regra da filial vem antes da regra da matriz. Campo vazio herda; 0 é comissão zero. As regras de cada clínica ficam na ficha dela, com simulação da venda.</p></div>
<div class="grid-2" style="gap:16px;align-items:start">
  <form class="caixa" method="post" action="<?= url('admin/comissoes') ?>">
    <?= csrf_field() ?>
    <h2>Comissão padrão</h2>
    <p>Hoje: <strong style="font-size:1.4rem"><?= pct($padrao) ?></strong></p>
    <div class="grid-2">
      <div class="campo"><label for="cp">Nova comissão (%)</label><input id="cp" name="comissao_padrao" inputmode="decimal" required value="<?= e(number_format($padrao, 2, ',', '')) ?>"></div>
      <div class="campo"><label for="vg">Vale a partir de</label><input id="vg" type="date" name="vigencia" value="<?= date('Y-m-d', strtotime('+15 days')) ?>" min="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="campo"><label for="mt">Mensagem para as clínicas</label><input id="mt" name="motivo" placeholder="Ex.: reajuste para incluir campanhas de divulgação"></div>
    <p class="small muted">Todas as clínicas sem comissão negociada recebem o aviso no painel na hora. A nova taxa passa a valer na data escolhida.</p>
    <button class="btn">Agendar mudança e avisar clínicas</button>
  </form>
  <div class="caixa">
    <h2>Clínicas com comissão negociada</h2>
    <?php if (!$negociadas): ?><p class="muted">Nenhuma.</p><?php endif; ?>
    <?php foreach ($negociadas as $n): ?><div class="resumo-linha"><a href="<?= url('admin/clinicas/' . $n['id']) ?>"><?= e($n['nome']) ?></a><span><strong><?= $n['commission_pct'] !== null ? pct($n['commission_pct']) : 'herda' ?></strong><?= (int)$n['regras'] ? ' <span class="small muted">e ' . (int)$n['regras'] . ' regra(s)</span>' : '' ?></span></div><?php endforeach; ?>
    <p class="small" style="margin-top:10px">Comissão por serviço: <a href="<?= url('admin/categorias') ?>">Serviços e Categorias</a></p>
    <form action="<?= url('admin/comissoes') ?>" class="linha-form" style="margin-top:10px"><div style="flex:1"><label for="fcl">Histórico de uma clínica</label><select id="fcl" name="clinica" data-autosubmit><option value="">Todas</option><?php foreach ($clinicas as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $fcli === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nome']) ?></option><?php endforeach; ?></select></div><?php if ($fcli): ?><a class="btn btn-sm" href="<?= url('admin/clinicas/' . $fcli) ?>#regras">Regras desta clínica</a><?php endif; ?></form>
  </div>
</div>
<form class="caixa" id="tarifas" method="post" action="<?= url('admin/comissoes') ?>" style="margin-top:16px"><?= csrf_field() ?><h2>Tarifas do Asaas</h2><p class="small muted">O Asaas desconta a tarifa da conta da Facilit Saúde. Se a comissão for menor que a tarifa, o repasse não cabe e a cobrança seria recusada. Copie aqui os valores do seu contrato.</p>
  <div class="grid-3"><?php foreach (['tarifa_pix' => ['Pix (R$)', 1.99], 'tarifa_boleto' => ['Boleto (R$)', 1.99], 'tarifa_cartao_pct' => ['Cartão (%)', 2.99], 'tarifa_cartao_fixa' => ['Cartão, parte fixa (R$)', 0.49]] as $k => [$n, $d]): ?><div class="campo"><label for="<?= $k ?>"><?= $n ?></label><input id="<?= $k ?>" name="<?= $k ?>" required inputmode="decimal" value="<?= e(number_format((float)setting($k, $d), 2, ',', '')) ?>"></div><?php endforeach; ?></div>
  <fieldset class="tipo-of"><legend>Quando a comissão não cobre nem a tarifa do Pix</legend><label class="check"><input type="radio" name="tarifa_politica" value="impedir" <?= Tarifas::politica() === 'impedir' ? 'checked' : '' ?>> <span>Não vender pelo site e explicar ao cliente</span></label><label class="check"><input type="radio" name="tarifa_politica" value="clinica" <?= Tarifas::politica() === 'clinica' ? 'checked' : '' ?>> <span>Descontar a diferença do repasse da clínica (combine em contrato)</span></label></fieldset><p class="small muted">Se a comissão cobre o Pix e não cobre o cartão, a cobrança sai só por Pix.</p><button class="btn btn-linha" name="acao" value="tarifas">Salvar tarifas</button></form>
<h2 style="margin-top:24px" id="historico">Histórico de mudanças</h2>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Registrado</th><th>O quê</th><th class="num">De</th><th class="num">Para</th><th>Vigência</th><th>Situação</th><th>Por</th></tr></thead><tbody>
  <?php foreach ($hist as $h): ?><tr><td><?= date_br($h['created_at']) ?></td><td><?= e($h['descricao']) ?><?= $h['motivo'] ? '<br><span class="small muted">' . e($h['motivo']) . '</span>' : '' ?></td>
    <td class="num"><?= $h['pct_anterior'] !== null ? pct($h['pct_anterior']) : 'herdada' ?></td><td class="num"><strong><?= $h['pct_novo'] !== null ? pct($h['pct_novo']) : 'herdada' ?></strong></td>
    <td><?= date_br($h['vigencia'], false) ?></td><td><?php [$t, $x] = [0 => ['Agendada', 'warn'], 1 => ['Em vigor', 'ok'], 2 => ['Cancelada', 'muted']][(int)$h['aplicada']]; ?><span class="st st-<?= $x ?>"><?= $t ?></span><?php if (!(int)$h['aplicada']): ?><form method="post" action="<?= url('admin/comissoes') ?>" style="margin-top:4px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><button class="btn btn-linha btn-sm" name="acao" value="cancelar">Cancelar</button></form><?php endif; ?></td><td class="small"><?= e($h['admin'] ?? '—') ?></td></tr><?php endforeach; ?>
  <?php if (!$hist): ?><tr><td colspan="7" class="vazio">Nenhuma mudança registrada.</td></tr><?php endif; ?>
  </tbody></table></div>
