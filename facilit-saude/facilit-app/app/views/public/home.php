<section class="faixa">
  <div class="wrap">
    <div class="faixa-grid">
    <div>
    <h1>Consulta e exame com desconto, perto de você</h1>
    <p class="sub">Compare preços das clínicas do seu bairro, pague online e a clínica confirma o seu atendimento.</p>
    </div>
    <div class="ticket-demo" aria-hidden="true">
      <div class="t1"><small>Voucher Facilit Saúde</small><strong>Check-up completo, 15 exames</strong><small>Laboratório no seu bairro</small></div>
      <div class="voucher-corte" style="background:#fff"></div>
      <div class="t2"><div class="small muted">Preço para quem<br>tem conta</div><span class="cod">K7Q2-MX4P</span></div>
    </div>
    </div>
    <form class="buscador" action="<?= url('buscar') ?>" role="search">
      <div class="bcampo"><?= icon('search') ?><input name="q" placeholder="Exame, consulta ou médico" aria-label="O que você procura"></div>
      <div class="bcampo"><?= icon('stethoscope') ?>
        <select name="especialidade" aria-label="Especialidade">
          <option value="">Especialidade</option>
          <?php foreach ($especialidades as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['nome']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="bcampo"><?= icon('pin') ?>
        <select name="bairro" aria-label="Bairro">
          <option value="">Todos os bairros</option>
          <?php foreach ($bairros as $b): ?><option value="<?= e($b['bairro']) ?>" <?= (Auth::user()['bairro'] ?? '') === $b['bairro'] ? 'selected' : '' ?>><?= e($b['bairro']) ?></option><?php endforeach; ?>
        </select></div>
      <button class="btn btn-verde btn-lg">Buscar</button>
    </form>
  </div>
  <svg class="arco-verde" viewBox="0 0 1200 90" preserveAspectRatio="none" aria-hidden="true"><path d="M0 10 C 300 95, 900 95, 1200 10" fill="none" stroke="currentColor" stroke-width="6"/></svg>
  <svg class="arco" viewBox="0 0 1200 110" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0 C 300 120, 900 120, 1200 0 L1200 110 L0 110 Z" fill="currentColor"/></svg>
</section>

<div class="wrap">
  <nav class="cats" aria-label="Categorias">
    <?php foreach ($categorias as $c): ?>
      <a class="cat" href="<?= url('categoria/' . $c['slug']) ?>"><?= icon($c['icone'] ?: 'tag') ?><?= e($c['nome']) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if (!Auth::check()): ?>
  <div class="flash flash-info" style="margin-top:24px;justify-content:space-between;align-items:center;flex-wrap:wrap">
    <span><strong>Os preços com desconto aparecem para quem tem conta.</strong> O cadastro é gratuito e leva um minuto.</span>
    <a class="btn btn-sm" href="<?= url('cadastro') ?>">Criar minha conta</a>
  </div>
  <?php endif; ?>

  <?php if ($campanhas['itens']) partial('campaign_carousel', ['v' => $campanhas, 'local' => $local, 'bairros' => $bairros]); ?>

  <?php if ($perto): ?>
  <section class="secao">
    <div class="secao-topo"><h2>No seu bairro, <?= e(Auth::user()['bairro']) ?></h2><a href="<?= url('buscar', ['bairro' => Auth::user()['bairro']]) ?>">Ver tudo</a></div>
    <div class="ofertas"><?php foreach ($perto as $o) partial('offer_card', ['o' => $o]); ?></div>
  </section>
  <?php endif; ?>

  <?php if ($destaques): ?>
  <section class="secao">
    <div class="secao-topo"><h2>Em destaque</h2><a href="<?= url('buscar') ?>">Ver todas as ofertas</a></div>
    <div class="ofertas"><?php foreach ($destaques as $o) partial('offer_card', ['o' => $o]); ?></div>
  </section>
  <?php endif; ?>

  <section class="secao">
    <div class="secao-topo"><h2>Maiores descontos</h2><a href="<?= url('buscar', Auth::check() ? ['ordem' => 'maior_desconto'] : []) ?>">Ver mais</a></div>
    <?php if ($ofertas): ?>
      <div class="ofertas"><?php foreach ($ofertas as $o) partial('offer_card', ['o' => $o]); ?></div>
    <?php else: ?>
      <div class="caixa vazio"><?= icon('tag') ?>As clínicas ainda estão cadastrando os procedimentos. Volte em breve.</div>
    <?php endif; ?>
  </section>

  <?php if ($clinicas): ?>
  <section class="secao">
    <div class="secao-topo"><h2>Clínicas mais bem avaliadas</h2></div>
    <div class="clinicas"><?php foreach ($clinicas as $c) partial('clinic_card', ['c' => $c]); ?></div>
  </section>
  <?php endif; ?>

  <section class="banda-clinica">
    <div>
      <h2>Tem uma clínica ou laboratório?</h2>
      <p>Cadastre seus procedimentos, defina preço e vagas e receba o pagamento direto na sua conta, já separado da nossa comissão. Sem mensalidade.</p>
      <a class="btn btn-verde" href="<?= url('para-clinicas') ?>">Quero vender na Facilit Saúde</a>
    </div>
    <div>
      <div class="num"><?= pct(setting('comissao_padrao', 12)) ?></div>
      <p style="margin-top:6px">de comissão só quando você vende. O restante vai direto para a sua conta no momento do pagamento.</p>
    </div>
  </section>
</div>
