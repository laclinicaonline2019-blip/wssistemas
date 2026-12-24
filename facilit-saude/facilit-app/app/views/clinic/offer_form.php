<?php
$v = fn(string $k) => old($k, $o[$k] ?? '');
$money = fn($x) => $x === '' || $x === null ? '' : number_format((float)$x, 2, ',', '.');
$padrao = (float)setting('comissao_padrao', 15);
$comOf = fn(array $cat) => Orders::commissionPct($c, $cat['commission_pct'] !== null ? (float)$cat['commission_pct'] : null);
?>
<p><a href="<?= url('painel/ofertas') ?>"><?= icon('back', 'ic') ?> Procedimentos</a></p>
<div class="cab-pag"><div><h1><?= $o['id'] ? 'Editar procedimento' : 'Novo procedimento' ?></h1></div></div>

<form method="post" action="<?= url('painel/ofertas/salvar') ?>" data-offer-form data-comissao="<?= e(Orders::commissionPct($c, null)) ?>" style="max-width:860px">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($o['id']) ?>">
  <div class="caixa">
    <div class="grid-2">
      <div class="campo"><label for="category_id">Serviço</label>
        <select id="category_id" name="category_id" required data-novo-servico>
          <option value="">Escolha</option>
          <?php foreach ($cats as $k): ?><option value="<?= $k['id'] ?>" data-comissao="<?= e($comOf($k)) ?>" <?= (string)$v('category_id') === (string)$k['id'] ? 'selected' : '' ?>><?= e($k['nome']) ?></option><?php endforeach; ?>
          <option value="novo" data-comissao="<?= e(Orders::commissionPct($c, null)) ?>" <?= $v('category_id') === 'novo' ? 'selected' : '' ?>>+ Serviço que não está na lista</option>
        </select></div>
      <div class="campo" id="novo-servico" <?= $v('category_id') === 'novo' ? '' : 'hidden' ?>><label for="novo_servico">Nome do serviço novo</label>
        <input id="novo_servico" name="novo_servico" value="<?= e(old('novo_servico')) ?>" placeholder="Ex.: Fisioterapia">
        <div class="ajuda">Criado na hora com a comissão padrão de <?= pct($padrao) ?>.</div></div>
      <div class="campo" style="grid-column:1/-1"><label for="titulo">Nome do procedimento (como o paciente procura)</label><input id="titulo" name="titulo" value="<?= e($v('titulo')) ?>" required placeholder="Ex.: Hemograma completo, Consulta com cardiologista, Ultrassom de abdome total"></div>
      <div class="campo"><label for="specialty_id">Especialidade (consultas)</label>
        <select id="specialty_id" name="specialty_id"><option value="">Não se aplica</option>
          <?php foreach ($esps as $s): ?><option value="<?= $s['id'] ?>" <?= (string)$v('specialty_id') === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?></select></div>
      <div class="campo"><label for="doctor_id">Médico responsável</label>
        <select id="doctor_id" name="doctor_id"><option value="">Qualquer profissional da clínica</option>
          <?php foreach ($docs as $d): ?><option value="<?= $d['id'] ?>" <?= (string)$v('doctor_id') === (string)$d['id'] ? 'selected' : '' ?>><?= e($d['nome']) ?></option><?php endforeach; ?></select>
        <div class="ajuda"><a href="<?= url('painel/medicos') ?>">Cadastrar médicos</a></div></div>
    </div>
  </div>

  <div class="caixa">
    <h3>Preço e vagas</h3>
    <div class="grid-3">
      <div class="campo"><label for="preco_cheio">Preço de balcão (R$)</label><input id="preco_cheio" name="preco_cheio" inputmode="decimal" value="<?= e($money($v('preco_cheio'))) ?>" placeholder="250,00"><div class="ajuda">Aparece riscado.</div></div>
      <div class="campo"><label for="preco">Preço Facilit (R$)</label><input id="preco" name="preco" inputmode="decimal" value="<?= e($money($v('preco'))) ?>" required placeholder="120,00"><div class="ajuda">O que o paciente paga.</div></div>
      <div class="campo"><label for="estoque">Vagas disponíveis</label><input id="estoque" name="estoque" type="number" min="0" value="<?= e($v('estoque') ?? '') ?>" placeholder="Sem limite"><div class="ajuda">Diminui a cada venda.</div></div>
    </div>
    <p class="split-nota" id="calc-oferta" style="margin-top:0"></p>
  </div>

  <div class="caixa">
    <h3>Informações para o paciente</h3>
    <p class="small muted">Não escreva telefone, WhatsApp, e-mail, links ou redes sociais: seus contatos são liberados para o cliente depois do pagamento.</p>
    <div class="campo"><label for="descricao">Descrição</label><textarea id="descricao" name="descricao"><?= e($v('descricao')) ?></textarea></div>
    <div class="campo"><label for="itens_pacote">Itens do pacote (um por linha)</label><textarea id="itens_pacote" name="itens_pacote" placeholder="Hemograma&#10;Glicemia&#10;Colesterol"><?= e($v('itens_pacote')) ?></textarea></div>
    <div class="grid-2">
      <div class="campo"><label for="preparo">Preparo</label><textarea id="preparo" name="preparo" placeholder="Ex.: Jejum de 8 horas"><?= e($v('preparo')) ?></textarea></div>
      <div>
        <div class="campo"><label for="prazo_resultado">Prazo do resultado</label><input id="prazo_resultado" name="prazo_resultado" value="<?= e($v('prazo_resultado')) ?>" placeholder="Ex.: 2 dias úteis"></div>
        <div class="campo"><label for="sessoes">Sessões incluídas</label><input id="sessoes" name="sessoes" type="number" min="1" max="200" value="<?= e($v('sessoes') ?: 1) ?>"><div class="ajuda">Ex.: 10 sessões de fisioterapia. Cada uso é registrado no voucher.</div></div>
        <div class="campo"><label for="validade_dias">Validade do voucher (dias)</label><input id="validade_dias" name="validade_dias" type="number" min="7" max="365" value="<?= e($v('validade_dias') ?: 60) ?>"></div>
      </div>
    </div>
    <label class="check campo"><input type="checkbox" name="requer_agendamento" value="1" <?= $v('requer_agendamento') ? 'checked' : '' ?>> <span>Precisa de agendamento</span></label>
    <label class="check campo"><input type="checkbox" name="ativo" value="1" <?= $v('ativo') ? 'checked' : '' ?>> <span>À venda</span></label>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn btn-verde btn-lg">Salvar</button>
    <?php if (!$o['id']): ?><button class="btn btn-linha btn-lg" name="mais" value="1">Salvar e cadastrar outro</button><?php endif; ?>
  </div>
</form>
