<?php
$v = fn(string $k) => old($k, $o[$k] ?? '');
$money = fn($x) => $x === '' || $x === null ? '' : number_format((float)$x, 2, ',', '.');
$promoP = old('promo_preco') !== '' ? old('promo_preco') : $money($o['promo_preco']); $precoBase = $o['preco_normal'] ?? $o['preco']; $tp = $v('tipo') ?: 'procedimento'; $dia = fn($k) => old($k, $o[$k] ? substr($o[$k], 0, 10) : '');
?>
<p><a href="<?= url('painel/ofertas') ?>"><?= icon('back', 'ic') ?> Procedimentos</a></p>
<div class="cab-pag"><div><h1><?= $o['id'] ? 'Editar procedimento' : 'Novo procedimento' ?></h1></div></div>

<form method="post" action="<?= url('painel/ofertas/salvar') ?>" data-offer-form data-comissao="<?= e(Commission::pct($c, null)) ?>" style="max-width:860px">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($o['id']) ?>">
  <div class="caixa">
    <fieldset class="tipo-of"><legend>O que você vai oferecer?</legend><?php foreach (Ofertas::TIPOS as $k => $n): ?><label class="check"><input type="radio" name="tipo" value="<?= $k ?>" data-tipo-oferta <?= $tp === $k ? 'checked' : '' ?>> <span><?= $n ?></span></label><?php endforeach; ?></fieldset>
    <div class="grid-2">
      <div class="campo" style="grid-column:1/-1" data-so="procedimento sessoes"><label for="procedimento">Procedimento do catálogo</label><input id="procedimento" name="procedimento" list="lprocs" autocomplete="off" value="<?= e(old('procedimento', $procNome)) ?>" placeholder="Comece a digitar: hemograma, ultrassom, canal"><datalist id="lprocs"><?php foreach ($procs as $p): ?><option value="<?= e($p['nome']) ?>"><?php endforeach; ?></datalist>
        <div class="ajuda">O nome é o mesmo para todas as clínicas, para o paciente comparar. Não achou? Escreva o nome, escolha a categoria e salve: vai como sugestão para a Facilit Saúde aprovar.</div></div>
      <div class="campo" style="grid-column:1/-1" data-so="pacote"><label for="titulo">Nome do pacote</label><input id="titulo" name="titulo" maxlength="190" value="<?= e($v('titulo')) ?>" placeholder="Ex.: Check-up básico, 10 exames"></div>
      <div class="campo"><label for="category_id">Categoria</label>
        <select id="category_id" name="category_id" data-novo-servico>
          <option value="">Usar a do procedimento</option>
          <?php foreach ($cats as $k): ?><option value="<?= $k['id'] ?>" data-comissao="<?= e($com[$k['id']]) ?>" <?= (string)$v('category_id') === (string)$k['id'] ? 'selected' : '' ?>><?= e($k['rotulo']) ?></option><?php endforeach; ?>
          <option value="novo" <?= $v('category_id') === 'novo' ? 'selected' : '' ?>>+ Categoria que não está na lista</option>
        </select></div>
      <div class="campo" id="novo-servico" <?= $v('category_id') === 'novo' ? '' : 'hidden' ?>><label for="novo_servico">Nome da categoria nova</label>
        <input id="novo_servico" name="novo_servico" value="<?= e(old('novo_servico')) ?>"><div class="ajuda">Vai para aprovação da Facilit Saúde.</div></div>
      <div class="campo" data-so="sessoes"><label for="sessoes">Quantas sessões</label><input id="sessoes" name="sessoes" type="number" min="1" max="200" value="<?= e($v('sessoes') ?: 1) ?>"><div class="ajuda">Cada uso é registrado no voucher.</div></div>
      <div class="campo"><label for="specialty_id">Especialidade (consultas)</label>
        <select id="specialty_id" name="specialty_id"><option value="">Não se aplica</option>
          <?php foreach ($esps as $s): ?><option value="<?= $s['id'] ?>" <?= (string)$v('specialty_id') === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?></select></div>
      <div class="campo"><label for="doctor_id">Profissional responsável</label>
        <select id="doctor_id" name="doctor_id"><option value="">Qualquer profissional da clínica</option>
          <?php foreach ($docs as $d): ?><option value="<?= $d['id'] ?>" <?= (string)$v('doctor_id') === (string)$d['id'] ? 'selected' : '' ?>><?= e($d['nome']) ?></option><?php endforeach; ?></select>
        <div class="ajuda"><a href="<?= url('painel/medicos') ?>">Cadastrar profissionais</a>. Obrigatório, com registro no conselho, em odontologia, estética e fisioterapia.</div></div>
    </div>
  </div>

  <div class="caixa">
    <h3>Preço e vagas</h3>
    <div class="grid-3">
      <div class="campo"><label for="preco_cheio">Preço de balcão (R$)</label><input id="preco_cheio" name="preco_cheio" inputmode="decimal" value="<?= e(old('preco_cheio') !== '' ? old('preco_cheio') : $money($o['preco_cheio'])) ?>" placeholder="250,00"><div class="ajuda">Aparece riscado.</div></div>
      <div class="campo"><label for="preco">Preço Facilit (R$)</label><input id="preco" name="preco" inputmode="decimal" value="<?= e(old('preco') !== '' ? old('preco') : $money($precoBase)) ?>" required placeholder="120,00"><div class="ajuda">O que o paciente paga.</div></div>
      <div class="campo"><label for="estoque">Vagas disponíveis</label><input id="estoque" name="estoque" type="number" min="0" value="<?= e($v('estoque') ?? '') ?>" placeholder="Sem limite"><div class="ajuda">Diminui a cada venda.</div></div>
    </div>
    <details<?= $promoP !== '' ? ' open' : '' ?>><summary>Promoção com prazo (opcional)</summary><div class="grid-3" style="margin-top:10px"><div class="campo"><label for="promo_preco">Preço promocional (R$)</label><input id="promo_preco" name="promo_preco" inputmode="decimal" value="<?= e($promoP) ?>"></div><div class="campo"><label for="promo_inicio">Começa em</label><input id="promo_inicio" type="date" name="promo_inicio" value="<?= e($dia('promo_inicio')) ?>"></div><div class="campo"><label for="promo_fim">Vale até</label><input id="promo_fim" type="date" name="promo_fim" value="<?= e($dia('promo_fim')) ?>"></div></div><p class="ajuda">Precisa ser menor que o preço Facilit de verdade. No fim do prazo, o preço volta sozinho. Não conta no limite de campanhas do dia.</p></details>
    <p class="split-nota" id="calc-oferta" style="margin-top:0"></p>
  </div>

  <div class="caixa">
    <h3>Informações para o paciente</h3>
    <p class="small muted">Não escreva telefone, WhatsApp, e-mail, links ou redes sociais: seus contatos são liberados para o cliente depois do pagamento.</p>
    <div class="campo"><label for="descricao">Descrição</label><textarea id="descricao" name="descricao"><?= e($v('descricao')) ?></textarea></div>
    <div class="campo"><label for="disponibilidade">Dias e horários deste procedimento</label><input id="disponibilidade" name="disponibilidade" maxlength="250" value="<?= e($v('disponibilidade')) ?>" placeholder="Ex.: terças e quintas, das 14h às 18h"></div>
    <div class="campo" data-so="pacote"><label for="itens_pacote">Itens do pacote (um por linha)</label><textarea id="itens_pacote" name="itens_pacote" placeholder="Hemograma&#10;Glicemia&#10;Colesterol"><?= e($v('itens_pacote')) ?></textarea></div>
    <div class="grid-2">
      <div class="campo"><label for="preparo">Preparo</label><textarea id="preparo" name="preparo" placeholder="Ex.: Jejum de 8 horas"><?= e($v('preparo')) ?></textarea></div>
      <div>
        <div class="campo"><label for="prazo_resultado">Prazo do resultado</label><input id="prazo_resultado" name="prazo_resultado" value="<?= e($v('prazo_resultado')) ?>" placeholder="Ex.: 2 dias úteis"></div>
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
