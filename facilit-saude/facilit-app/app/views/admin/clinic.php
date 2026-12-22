<p><a href="<?= url('admin/clinicas') ?>"><?= icon('back', 'ic') ?> Clínicas</a></p>
<div class="cab-pag"><div><h1><?= e($c['nome']) ?></h1><p><?= e($c['razao_social']) ?> — CNPJ <?= e($c['cnpj']) ?></p></div>
  <span class="st <?= ['ativa' => 'st-ok', 'pendente' => 'st-warn', 'suspensa' => 'st-bad'][$c['status']] ?? 'st-muted' ?>" style="font-size:.95rem"><?= e(ucfirst($c['status'])) ?></span></div>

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
        <dt>Fotos</dt><dd><?= count($fotos) ?></dd>
      </dl>
      <p style="margin:12px 0 0"><a href="https://solucoes.receita.fazenda.gov.br/servicos/cnpjreva/cnpjreva_solicitacao.asp" target="_blank" rel="noopener">Conferir CNPJ na Receita</a> — <a href="<?= url('clinica/' . $c['slug']) ?>" target="_blank">Página pública</a></p>
    </div>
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
    <form class="caixa" method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>">
      <?= csrf_field() ?><input type="hidden" name="acao" value="comissao">
      <h3>Comissão negociada</h3>
      <p class="small muted">Deixe em branco para usar a comissão do serviço/padrão (<?= pct(setting('comissao_padrao', 15)) ?>). A clínica recebe um aviso no painel.</p>
      <div class="grid-2">
        <div class="campo"><label for="cp">Comissão (%)</label><input id="cp" name="commission_pct" inputmode="decimal" value="<?= $c['commission_pct'] !== null ? e(number_format((float)$c['commission_pct'], 2, ',', '')) : '' ?>"></div>
        <div class="campo"><label for="vg">Vale a partir de</label><input id="vg" type="date" name="vigencia" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" min="<?= date('Y-m-d') ?>"></div>
      </div>
      <div class="campo"><input name="motivo" placeholder="Mensagem para a clínica (opcional)" aria-label="Motivo"></div>
      <button class="btn">Salvar e avisar a clínica</button>
    </form>
    <div class="caixa">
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
    </form>
  </div>
</div>

<h2 style="margin-top:18px">Ofertas e destaques pagos</h2>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Procedimento</th><th>Serviço</th><th class="num">Preço</th><th class="num">Vendidos</th><th>Destaque</th></tr></thead><tbody>
  <?php foreach ($ofertas as $o): ?><tr><td><?= e($o['titulo']) ?><?= $o['ativo'] ? '' : ' <span class="st st-muted">pausado</span>' ?></td><td class="small"><?= e($o['categoria']) ?></td><td class="num"><?= money($o['preco']) ?></td><td class="num"><?= (int)$o['vendidos'] ?></td>
    <td><form method="post" action="<?= url('admin/clinicas/' . $c['id']) ?>" style="display:flex;gap:6px;align-items:center"><?= csrf_field() ?><input type="hidden" name="acao" value="destaque"><input type="hidden" name="offer_id" value="<?= $o['id'] ?>">
      <?= $o['destaque_ate'] && strtotime($o['destaque_ate']) > time() ? '<span class="small">até ' . date_br($o['destaque_ate'], false) . '</span>' : '' ?>
      <select name="dias" style="width:auto" aria-label="Dias"><option value="0">Sem destaque</option><option value="7">7 dias</option><option value="15">15 dias</option><option value="30">30 dias</option></select><button class="btn btn-linha btn-sm">Aplicar</button></form></td></tr>
  <?php endforeach; ?></tbody></table></div>
