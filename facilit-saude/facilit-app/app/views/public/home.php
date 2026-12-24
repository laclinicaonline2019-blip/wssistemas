<section class="faixa">
  <div class="wrap">
    <div class="faixa-grid">
    <div>
    <h1>Consulta e exame com desconto, perto de você</h1>
    <p class="sub">Encontre clínicas e laboratórios parceiros, escolha o procedimento e pague online. A clínica confirma o seu atendimento.</p>
    </div>
    <div class="ticket-demo" aria-hidden="true">
      <div class="t1"><small>Voucher Facilit Saúde</small><strong>Check-up completo, 15 exames</strong><small>Laboratório no seu bairro</small></div>
      <div class="voucher-corte" style="background:#fff"></div>
      <div class="t2"><div class="small muted">Preço para quem<br>tem conta</div><span class="cod">K7Q2-MX4P</span></div>
    </div>
    </div>
    <form class="buscador" action="<?= url('buscar') ?>" role="search" data-dependentes="<?= url('buscar/opcoes.json') ?>">
      <div class="bcampo b-largo"><?= icon('search') ?><input name="q" placeholder="Exame, consulta, tratamento ou clínica" aria-label="O que você procura"></div>
      <div class="bcampo"><?= icon('list') ?><select name="categoria" data-dep="categoria" aria-label="Categoria"><option value="">Categoria</option><?php foreach ($categorias as $c): ?><option value="<?= e($c['slug']) ?>"><?= e($c['nome']) ?></option><?php endforeach; ?></select></div>
      <div class="bcampo"><?= icon('pin') ?><select name="uf" data-dep="uf" aria-label="Estado"><option value="">Estado</option><?php foreach ($ufs as $x): ?><option><?= e($x) ?></option><?php endforeach; ?></select></div>
      <div class="bcampo"><select name="cidade" data-dep="cidade" aria-label="Cidade"><option value="">Cidade</option><?php foreach (array_unique(array_column($bairros, 'cidade')) as $x): ?><option><?= e($x) ?></option><?php endforeach; ?></select></div>
      <div class="bcampo"><select name="bairro" data-dep="bairro" aria-label="Bairro"><option value="">Bairro</option><?php foreach (array_unique(array_column($bairros, 'bairro')) as $x): ?><option><?= e($x) ?></option><?php endforeach; ?></select></div>
      <button class="btn btn-verde btn-lg">Buscar</button>
    </form>
    <p class="busca-atalhos"><a href="<?= url('clinicas') ?>">Procurar por clínica</a> <a href="<?= url('buscar', ['promocao' => '1']) ?>">Promoções</a> <a href="<?= url('buscar', ['tipo' => 'pacote']) ?>">Pacotes</a></p>
  </div>
  <svg class="arco-verde" viewBox="0 0 1200 90" preserveAspectRatio="none" aria-hidden="true"><path d="M0 10 C 300 95, 900 95, 1200 10" fill="none" stroke="currentColor" stroke-width="6"/></svg>
  <svg class="arco" viewBox="0 0 1200 110" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0 C 300 120, 900 120, 1200 0 L1200 110 L0 110 Z" fill="currentColor"/></svg>
</section>

<div class="wrap home">
  <?php if (!Auth::check()): ?>
  <div class="flash flash-info aviso-preco">
    <span><strong>Cadastre-se gratuitamente para visualizar os valores.</strong> O cadastro leva um minuto.</span>
    <a class="btn btn-sm" href="<?= url('cadastro', ['volta' => '/']) ?>">Criar minha conta</a>
  </div>
  <?php endif; ?>

  <?php if ($banners): $n = count($banners); ?>
  <section class="banners" data-banners aria-roledescription="carrossel" aria-label="Avisos e novidades">
    <?php foreach ($banners as $i => $b): $tag = $b['link'] ? 'a' : 'div'; ?><<?= $tag ?> class="banner<?= $b['imagem'] ? ' com-img' : '' ?>"<?= $b['link'] ? ' href="' . url('b/' . $b['id']) . '"' : '' ?><?= $i ? ' hidden' : '' ?>>
      <?php if ($b['imagem']): ?><img src="<?= e(upload_url($b['imagem'])) ?>" alt=""<?= $i ? ' loading="lazy"' : '' ?>><?php endif; ?>
      <span class="banner-txt"><strong><?= e($b['titulo']) ?></strong><?php if ($b['descricao']): ?><span><?= e($b['descricao']) ?></span><?php endif; ?><?php if ($b['link'] && $b['botao']): ?><span class="btn btn-verde btn-sm"><?= e($b['botao']) ?></span><?php endif; ?></span></<?= $tag ?>><?php endforeach; ?>
    <?php if ($n > 1): ?><div class="banner-pts"><button type="button" class="btn-red" data-b-pausa aria-label="Pausar os avisos" aria-pressed="false">❚❚</button><?php for ($i = 0; $i < $n; $i++): ?><button type="button" data-b-ir="<?= $i ?>" aria-label="Aviso <?= $i + 1 ?> de <?= $n ?>"<?= $i ? '' : ' aria-current="true"' ?>></button><?php endfor; ?></div><?php endif; ?>
  </section>
  <?php endif; ?>

  <?php $lista = function (string $titulo, array $l, string $link, string $rot) { if (!$l) return; ?>
  <section class="secao"><div class="secao-topo"><h2><?= e($titulo) ?></h2><a href="<?= $link ?>"><?= $rot ?></a></div><div class="ofertas"><?php foreach ($l as $o) partial('offer_card', ['o' => $o]); ?></div></section>
  <?php };
  foreach ($faixas as $f => $on): if (!$on) continue; switch ($f):
    case 'categorias': ?>
  <section class="secao"><div class="secao-topo"><h2>O que você procura?</h2><a href="<?= url('buscar') ?>">Ver tudo</a></div>
    <nav class="cats-img" aria-label="Categorias"><?php foreach ($categorias as $c): $img = cat_img($c); ?><a class="cat-img" href="<?= url('categoria/' . $c['slug']) ?>"><?php if ($img): ?><img src="<?= e($img) ?>" alt="" loading="lazy" width="320" height="200"><?php else: ?><span class="cat-ic"><?= icon($c['icone'] ?: 'tag') ?></span><?php endif; ?><strong><?= e($c['nome']) ?></strong><?php if ($c['descricao']): ?><small><?= e($c['descricao']) ?></small><?php endif; ?></a><?php endforeach; ?></nav></section>
    <?php break;
    case 'campanhas': if ($campanhas['itens']) partial('campaign_carousel', ['v' => $campanhas, 'local' => $local, 'bairros' => $bairros]); break;
    case 'promocoes': $lista('Promoções com prazo', $promocoes, url('buscar', ['promocao' => '1']), 'Ver promoções'); break;
    case 'pacotes': $lista('Pacotes e check-ups', $pacotes, url('buscar', ['tipo' => 'pacote']), 'Ver pacotes'); break;
    case 'perto': if ($perto) $lista('No seu bairro, ' . Auth::user()['bairro'], $perto, url('buscar', ['bairro' => Auth::user()['bairro']]), 'Ver tudo'); break;
    case 'destaques': $lista('Em destaque', $destaques, url('buscar'), 'Ver todas as ofertas'); break;
    case 'ofertas':
      if ($ofertas) $lista(Auth::check() ? 'Maiores descontos' : 'Mais procurados', $ofertas, url('buscar', Auth::check() ? ['ordem' => 'maior_desconto'] : []), 'Ver mais');
      else { ?><section class="secao"><div class="caixa vazio"><?= icon('tag') ?>As clínicas ainda estão cadastrando os procedimentos. Volte em breve.</div></section><?php } break;
    case 'clinicas': if ($clinicas): ?>
  <section class="secao"><div class="secao-topo"><h2>Clínicas parceiras em destaque</h2><a href="<?= url('clinicas') ?>">Ver todas as clínicas</a></div><div class="clinicas"><?php foreach ($clinicas as $c) partial('clinic_card', ['c' => $c]); ?></div></section>
    <?php endif; break;
    case 'whatsapp': partial('whats_banner', ['w' => $whats]); break;
    case 'parceiros': ?>
  <section class="banda-clinica banda-uma"><div>
      <h2>Tem uma clínica ou laboratório?</h2>
      <p>Cadastre seus procedimentos, defina preço e vagas e receba o pagamento direto na sua conta. Nossa equipe apresenta as condições comerciais em particular.</p>
      <a class="btn btn-verde" href="<?= url('para-clinicas') ?>">Quero ser parceiro</a></div></section>
    <?php break; endswitch; endforeach; ?>
</div>
