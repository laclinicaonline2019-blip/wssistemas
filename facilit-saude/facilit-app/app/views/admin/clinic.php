<p><a href="<?= url('admin/clinicas') ?>"><?= icon('back', 'ic') ?> Clínicas</a></p>
<div class="cab-pag"><div><h1><?= e($c['nome']) ?></h1><p><?= e($c['razao_social']) ?> — CNPJ <?= e($c['cnpj']) ?></p></div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><form method="post" action="<?= url('admin/gerenciar/' . $c['id']) ?>"><?= csrf_field() ?><button class="btn btn-verde">Gerenciar painel da clínica</button></form><a class="btn btn-linha" href="<?= url('admin/clinicas/' . $c['id'] . '/editar') ?>">Editar dados</a><span class="st <?= ['ativa' => 'st-ok', 'pendente' => 'st-warn', 'suspensa' => 'st-bad'][$c['status']] ?? 'st-muted' ?>" style="font-size:.95rem"><?= e(ucfirst($c['status'])) ?></span></div></div>
<div class="kpis"><div class="kpi"><div class="v"><?= (int)$vendas['n'] ?></div><div class="r">vendas pagas</div></div><?php if (Auth::adminPode('financeiro')): ?><div class="kpi"><div class="v"><?= money($vendas['total']) ?></div><div class="r">vendido</div></div><div class="kpi"><div class="v"><?= money($vendas['clinica']) ?></div><div class="r">repasse da clínica</div></div><div class="kpi"><div class="v"><?= money($vendas['comissao']) ?></div><div class="r">comissão</div></div><?php endif; ?></div>

<div class="grid-2" style="gap:16px;align-items:start">
  <div>
    <div class="caixa">
      <h3>Dados</h3>
      <dl class="dl">
        <dt>Endereço</dt><dd><?= e($c['endereco'] . ', ' . $c['numero'] . ' ' . $c['complemento'] . ' — ' . $c['bairro'] . ', ' . $c['cidade'] . '/' . $c['uf'] . ' ' . $c['cep']) ?></dd>
        <dt>Resp. técnico</dt><dd><?= e($c['responsavel_tecnico'] . ' ' . $c['registro_conselho']) ?></dd>
        <dt>Contato</dt><dd><?= e($c['telefone']) ?> / <?= e($c['whatsapp']) ?> / <?= e($c['email']) ?></dd>
        <dt>Gestor</dt><dd><?= e($owner['nome']) ?> — <?= e($owner['email']) ?>, <?= e($owner['telefone']) ?></dd>
        <dt>Cadastro</dt><dd><?= date_br($c['created_at']) ?></dd>
        <dt>Serviços</dt><dd><?= e(implode(', ', array_column($servicos, 'nome')) ?: '—') ?></dd>
        <?php if ($matriz): ?><dt>Matriz</dt><dd><a href="<?= url('admin/clinicas/' . $matriz['id']) ?>"><?= e($matriz['nome']) ?></a></dd><?php endif; ?>
        <dt>Mapa</dt><dd><?= $c['lat'] !== null ? 'Localizada' : 'Sem posição: não entra na busca por distância' ?></dd>
        <dt>Fotos</dt><dd><?= count($fotos) ?></dd>
      </dl>
      <p style="margin:12px 0 0"><a href="https://solucoes.receita.fazenda.gov.br/servicos/cnpjreva/cnpjreva_solicitacao.asp" target="_blank" rel="noopener">Conferir CNPJ na Receita</a> — <a href="<?= url('clinica/' . $c['slug']) ?>" target="_blank">Página pública</a></p>
    </div>
    <?php if (!$matriz): ?><div class="caixa"><h3>Filiais</h3><?php foreach ($filiais as $f): ?><div class="resumo-linha"><a href="<?= url('admin/clinicas/' . $f['id']) ?>"><?= e($f['nome']) ?></a><span class="small muted"><?= e($f['bairro'] . ', ' . $f['cidade']) ?></span></div><?php endforeach; ?><?= $filiais ? '' : '<p class="muted">Nenhuma.</p>' ?><a class="btn btn-linha btn-sm" style="margin-top:10px" href="<?= url('admin/clinicas/nova', ['matriz' => $c['id']]) ?>">Cadastrar filial</a></div><?php endif; ?>
    <div class="caixa" id="autorizacao"><h3>Preços e ofertas em nome da clínica</h3><p><?= (int)$c['autoriza_admin'] ? '<span class="st st-ok">Autorizado</span>' : '<span class="st st-warn">Sem autorização</span>' ?> <span class="small muted"><?= e((string)$c['autoriza_obs']) ?></span></p>
      <form method="post" action="<?= url('admin/clinicas/' . $c['id'] . '/autorizacao') ?>"><?= csrf_field() ?><?php if ((int)$c['autoriza_admin']): ?><button class="btn btn-linha btn-sm" name="acao" value="retirar">Retirar autorização</button><?php else: ?><div class="campo"><label for="ao">Como a clínica autorizou?</label><input id="ao" name="obs" required minlength="10" maxlength="200" placeholder="E-mail da responsável em 10/07"></div><button class="btn btn-linha btn-sm" name="acao" value="registrar">Registrar autorização</button><?php endif; ?></form></div>
    <form class="caixa linha-form" method="post" action="<?= url('admin/clinicas/' . $c['id'] . '/destaque') ?>"><?= csrf_field() ?><div style="flex:1"><label for="dd">Destaque na página inicial</label><select id="dd" name="dias"><option value="0">Sem destaque</option><?php foreach ([7, 15, 30, 90] as $x): ?><option value="<?= $x ?>"><?= $x ?> dias</option><?php endforeach; ?></select><?php if ($c['destaque_ate'] && $c['destaque_ate'] > now()): ?><div class="ajuda">Em destaque até <?= date_br($c['destaque_ate'], false) ?>.</div><?php endif; ?></div><button class="btn btn-linha">Aplicar</button></form>
    <div class="caixa">
      <h3>Aprovação</h3>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <?php if ($c['status'] !== 'ativa'): ?><form method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>"><?= csrf_field() ?><button class="btn btn-verde" name="acao" value="aprovar"><?= icon('check') ?>Aprovar clínica</button></form><?php endif; ?>
        <?php if ($c['status'] !== 'suspensa'): ?>
        <form method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>" style="display:flex;gap:8px;flex:1" data-confirm="Suspender esta clínica? Ela sai da vitrine."><?= csrf_field() ?>
          <input name="motivo" placeholder="Motivo da suspensão" required aria-label="Motivo"><button class="btn btn-perigo" name="acao" value="suspender">Suspender</button></form>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div>
    <?php if (Auth::adminPode('comissoes')): ?><form class="caixa" id="comissoes" method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>">
      <?= csrf_field() ?><input type="hidden" name="acao" value="comissao">
      <h3>Comissão geral negociada</h3>
      <p class="small muted">Vazio herda <?= $matriz ? 'da matriz e, sem ela, ' : '' ?>da categoria e do padrão (<?= pct(Commission::padrao()) ?>). 0 é comissão zero. A clínica recebe um aviso no painel.</p>
      <div class="grid-2">
        <div class="campo"><label for="cp">Comissão (%)</label><input id="cp" name="commission_pct" inputmode="decimal" value="<?= $c['commission_pct'] !== null ? e(number_format((float)$c['commission_pct'], 2, ',', '')) : '' ?>"></div>
        <div class="campo"><label for="vg">Vale a partir de</label><input id="vg" type="date" name="vigencia" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" min="<?= date('Y-m-d') ?>"></div>
      </div>
      <div class="campo"><input name="motivo" placeholder="Mensagem para a clínica (opcional)" aria-label="Motivo"></div>
      <button class="btn">Salvar e avisar a clínica</button>
    </form><?php endif; ?>
    <?php if (Auth::adminPode('financeiro')): ?>    <div class="caixa">
      <h3>Comissão de quem paga na clínica</h3>
      <form method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>" class="linha-form"><?= csrf_field() ?><input type="hidden" name="acao" value="ciclo">
        <div><label for="fc">Fechamento</label><select id="fc" name="fechamento_ciclo"><?php foreach (Periodo::TIPOS as $k => $v): ?><option value="<?= $k ?>" <?= $c['fechamento_ciclo'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-linha">Salvar</button></form>
      <p class="small" style="margin:14px 0 8px">Situação: <?= (int)$c['inadimplente'] ? '<span class="st st-bad">Inadimplente desde ' . date_br($c['inadimplente_desde'], false) . '</span>' : '<span class="st st-ok">Em dia</span>' ?> <a href="<?= url('admin/recebimentos', ['clinica' => $c['id']]) ?>">Ver cobranças</a></p>
      <form method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>"><?= csrf_field() ?>
        <?php if ((int)$c['inadimplente']): ?><button class="btn btn-verde btn-sm" name="acao" value="em_dia">Retirar inadimplência</button>
        <?php else: ?><button class="btn btn-perigo btn-sm" name="acao" value="inadimplente">Marcar como inadimplente</button><?php endif; ?></form>
    </div>
    <form class="caixa" method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>">
      <?= csrf_field() ?><input type="hidden" name="acao" value="recebimento">
      <h3>Recebimento</h3>
      <p class="small">Gateway escolhido: <strong><?= e(gateway_label($c['gateway'])) ?></strong><?= $c['mp_access_token'] ? ' — Mercado Pago conectado (ID ' . e($c['mp_user_id']) . ')' : '' ?></p>
      <div class="campo"><label for="aw">Asaas Wallet ID</label><input id="aw" name="asaas_wallet_id" value="<?= e($c['asaas_wallet_id']) ?>"></div>
      <div class="campo"><label for="cs">Cielo Subordinate MerchantId</label><input id="cs" name="cielo_subordinate_id" value="<?= e($c['cielo_subordinate_id']) ?>"></div>
      <button class="btn btn-linha">Salvar</button>
    </form><?php endif; ?>
  </div>
</div>
<?php if (Auth::adminPode('comissoes')): $volta = 'admin/clinicas/' . $c['id'] . '/regra'; ?>
<h2 style="margin-top:18px" id="regras">Comissões desta <?= $matriz ? 'filial' : 'clínica' ?></h2>
<p class="small muted">Vale a primeira que existir: campanha específica, procedimento, categoria, geral negociada, padrão da categoria, padrão da plataforma. Em cada nível, a regra da filial vem antes da regra da matriz.</p>
<div class="grid-2" style="gap:16px;align-items:start"><div>
  <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Regra própria</th><th class="num">Comissão</th><th></th></tr></thead><tbody><?php foreach ($regras as $r): ?><tr><td><?= e($r['alvo'] ?? 'Item excluído') ?><br><span class="small muted"><?= ['categoria' => 'Categoria', 'procedimento' => 'Procedimento', 'campanha' => 'Campanha'][$r['tipo']] ?></span></td><td class="num"><strong><?= pct($r['pct']) ?></strong></td><td><form method="post" action="<?= url($volta) ?>"><?= csrf_field() ?><input type="hidden" name="tipo" value="<?= e($r['tipo']) ?>"><input type="hidden" name="<?= e($r['tipo']) ?>_id" value="<?= (int)$r['alvo_id'] ?>"><button class="btn btn-linha btn-sm" name="acao" value="herdar">Voltar a herdar</button></form></td></tr><?php endforeach; ?><?php if (!$regras): ?><tr><td colspan="3" class="muted">Nenhuma regra própria.</td></tr><?php endif; ?></tbody></table></div>
  <form class="caixa" method="post" action="<?= url($volta) ?>" data-regra style="margin-top:14px"><?= csrf_field() ?><h3>Nova regra</h3><div class="grid-2"><div class="campo"><label for="rt">Vale para</label><select id="rt" name="tipo" data-regra-tipo><option value="categoria">Uma categoria</option><option value="procedimento">Um procedimento</option><option value="campanha">Uma campanha</option></select></div>
    <div class="campo" data-regra-de="categoria"><label for="rc">Categoria</label><select id="rc" name="categoria_id"><option value="">Escolha</option><?php foreach ($cats as $k): ?><option value="<?= (int)$k['id'] ?>"><?= e($k['rotulo']) ?></option><?php endforeach; ?></select></div>
    <div class="campo" data-regra-de="procedimento"><label for="rp">Procedimento da clínica</label><select id="rp" name="procedimento_id"><option value="">Escolha</option><?php foreach ($procs as $k): ?><option value="<?= (int)$k['id'] ?>"><?= e($k['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="campo" data-regra-de="campanha"><label for="rk">Campanha</label><select id="rk" name="campanha_id"><option value="">Escolha</option><?php foreach ($camps as $k): ?><option value="<?= (int)$k['id'] ?>"><?= e($k['titulo']) ?></option><?php endforeach; ?></select></div>
    <div class="campo"><label for="rq">Comissão (%)</label><input id="rq" name="pct" inputmode="decimal" required placeholder="0 é comissão zero"></div><div class="campo"><label for="rv">Vale a partir de</label><input id="rv" type="date" name="vigencia" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>"></div></div><div class="campo"><label for="rm">Motivo (vai no aviso)</label><input id="rm" name="motivo" maxlength="200"></div><button class="btn">Salvar regra e avisar</button></form></div>
<div><div class="tabela-wrap"><table class="tabela"><thead><tr><th>Categoria</th><th class="num">Hoje</th><th>De onde vem</th></tr></thead><tbody><?php foreach ($tabela as $t): ?><tr><td><?= e($t['categoria']) ?></td><td class="num"><strong><?= pct($t['pct']) ?></strong></td><td class="small muted"><?= e($t['origem']) ?></td></tr><?php endforeach; ?></tbody></table></div>
  <form class="caixa" method="get" action="<?= url('admin/clinicas/' . $c['id']) ?>#simular" id="simular" style="margin-top:14px"><h3>Simular uma venda</h3><div class="grid-2"><div class="campo"><label for="sp">Preço (R$)</label><input id="sp" name="sim_preco" inputmode="decimal" required value="<?= e(is_string($_GET['sim_preco'] ?? null) ? $_GET['sim_preco'] : '100,00') ?>"></div><div class="campo"><label for="sq">Comissão a testar (%)</label><input id="sq" name="sim_pct" inputmode="decimal" placeholder="a que vale hoje" value="<?= e(is_string($_GET['sim_pct'] ?? null) ? $_GET['sim_pct'] : '') ?>"></div>
    <div class="campo"><label for="sc">Categoria</label><select id="sc" name="sim_cat"><option value="">Nenhuma</option><?php foreach ($cats as $k): ?><option value="<?= (int)$k['id'] ?>" <?= ($_GET['sim_cat'] ?? '') === (string)$k['id'] ? 'selected' : '' ?>><?= e($k['rotulo']) ?></option><?php endforeach; ?></select></div><div class="campo"><label for="sr">Procedimento</label><select id="sr" name="sim_proc"><option value="">Nenhum</option><?php foreach ($procs as $k): ?><option value="<?= (int)$k['id'] ?>" <?= ($_GET['sim_proc'] ?? '') === (string)$k['id'] ? 'selected' : '' ?>><?= e($k['nome']) ?></option><?php endforeach; ?></select></div></div><button class="btn btn-linha">Calcular</button>
    <?php if ($sim): $av = $sim['avaliacao']; ?><div style="margin-top:14px"><div class="resumo-linha"><span>Cliente paga</span><span><?= money($sim['preco']) ?></span></div><div class="resumo-linha"><span>Comissão <?= pct($sim['pct']) ?> <span class="small muted"><?= e($sim['origem']) ?></span></span><span><?= money($sim['comissao']) ?></span></div><div class="resumo-linha"><strong>Clínica recebe</strong><strong><?= money($sim['clinica']) ?></strong></div><p class="small muted">Tarifas do Asaas: Pix <?= money($sim['tarifas']['pix']) ?>, boleto <?= money($sim['tarifas']['boleto']) ?>, cartão <?= money($sim['tarifas']['cartao']) ?>.</p><p class="flash flash-<?= ['ok' => 'ok', 'impedida' => 'erro'][$av['situacao']] ?? 'warn' ?>" style="margin:0"><?= e($av['texto']) ?></p></div><?php endif; ?></form></div></div>
<h3 style="margin-top:14px">Histórico de comissões</h3><div class="tabela-wrap"><table class="tabela"><thead><tr><th>Registrado</th><th>O quê</th><th class="num">De</th><th class="num">Para</th><th>Vigência</th><th>Por</th></tr></thead><tbody><?php foreach ($mudancas as $h): ?><tr><td class="small"><?= date_br($h['created_at']) ?></td><td><?= e($h['descricao']) ?><?= $h['motivo'] ? '<br><span class="small muted">' . e($h['motivo']) . '</span>' : '' ?></td><td class="num"><?= $h['pct_anterior'] !== null ? pct($h['pct_anterior']) : 'herdada' ?></td><td class="num"><?= $h['pct_novo'] !== null ? pct($h['pct_novo']) : 'herdada' ?></td><td class="small"><?= date_br($h['vigencia'], false) ?>, <?= [0 => 'agendada', 1 => 'em vigor', 2 => 'cancelada'][(int)$h['aplicada']] ?></td><td class="small"><?= e($h['admin'] ?? '') ?></td></tr><?php endforeach; ?><?php if (!$mudancas): ?><tr><td colspan="6" class="muted">Nenhuma mudança.</td></tr><?php endif; ?></tbody></table></div>
<?php endif; ?>
<h2 style="margin-top:22px" id="equipe">Pessoas com acesso</h2>
<?php partial('team_box', ['equipe' => $equipe, 'acao' => 'admin/clinicas/' . $c['id'] . '/equipe', 'unidades' => []]); ?>

<h2 style="margin-top:18px">Ofertas e destaques pagos</h2>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Procedimento</th><th>Serviço</th><th class="num">Preço</th><th class="num">Vendidos</th><th>Destaque</th></tr></thead><tbody>
  <?php foreach ($ofertas as $o): ?><tr><td><?= e($o['titulo']) ?><?= $o['ativo'] ? '' : ' <span class="st st-muted">pausado</span>' ?></td><td class="small"><?= e($o['categoria']) ?></td><td class="num"><?= money($o['preco']) ?></td><td class="num"><?= (int)$o['vendidos'] ?></td>
    <td><form method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>" style="display:flex;gap:6px;align-items:center"><?= csrf_field() ?><input type="hidden" name="acao" value="destaque"><input type="hidden" name="offer_id" value="<?= $o['id'] ?>">
      <?= $o['destaque_ate'] && strtotime($o['destaque_ate']) > time() ? '<span class="small">até ' . date_br($o['destaque_ate'], false) . '</span>' : '' ?>
      <select name="dias" style="width:auto" aria-label="Dias"><option value="0">Sem destaque</option><option value="7">7 dias</option><option value="15">15 dias</option><option value="30">30 dias</option></select><button class="btn btn-linha btn-sm">Aplicar</button></form></td></tr>
  <?php endforeach; ?></tbody></table></div>
