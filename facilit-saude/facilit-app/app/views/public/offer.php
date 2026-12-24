<?php $off = discount_pct((float)$o['preco_cheio'], (float)$o['preco']); ?>
<div class="wrap">
  <nav class="migalha"><a href="<?= url('/') ?>">Início</a> › <a href="<?= url('categoria/' . $o['categoria_slug']) ?>"><?= e($o['categoria']) ?></a> › <?= e($o['titulo']) ?></nav>
  <div class="oferta-pag">
    <div>
      <div class="caixa">
        <div class="oferta-topo" style="padding:0;margin-bottom:12px">
          <span class="oferta-ic"><?= icon($o['categoria_icone'] ?: 'tag') ?></span>
          <span class="oferta-cat"><?= e($o['categoria']) ?><?= $o['especialidade'] ? ' — ' . e($o['especialidade']) : '' ?></span>
        </div>
        <?php if ($img = oferta_img($o)): ?><img class="oferta-capa" src="<?= e($img) ?>" alt="" width="640" height="300"><?php endif; ?>
        <h1><?= e($o['titulo']) ?></h1>
        <p class="muted" style="margin:0"><?= (int)$o['vendidos'] ?> vendido<?= (int)$o['vendidos'] === 1 ? '' : 's' ?><?php if ((int)$o['rating_count'] > 0): ?>, clínica com <span class="estrelas"><?= stars((float)$o['rating_avg']) ?></span> <?= number_format((float)$o['rating_avg'], 1, ',', '') ?> (<?= (int)$o['rating_count'] ?> avaliações)<?php endif; ?></p>
      </div>

      <div class="caixa">
        <div class="info-linhas">
          <?php if ($doctor): ?><div class="info-linha"><?= icon('stethoscope') ?><div><strong><?= e($doctor['nome']) ?></strong><br><span class="muted"><?= e(trim(($doctor['especialidade'] ?? '') . ' ' . ($doctor['conselho'] ?? ''))) ?></span></div></div><?php endif; ?>
          <div class="info-linha"><?= icon('pin') ?><div><strong><?= e($clinic['nome']) ?></strong><br><span class="muted"><?= e($clinic['endereco'] . ', ' . $clinic['numero'] . ' — ' . $clinic['bairro'] . ', ' . $clinic['cidade'] . '/' . $clinic['uf']) ?></span></div></div>
          <?php if ($o['prazo_resultado']): ?><div class="info-linha"><?= icon('clock') ?><div><strong>Resultado</strong><br><span class="muted"><?= e($o['prazo_resultado']) ?></span></div></div><?php endif; ?>
          <?php if ($o['disponibilidade']): ?><div class="info-linha"><?= icon('calendar') ?><div><strong>Dias e horários</strong><br><span class="muted"><?= e(Contatos::publico($o['disponibilidade'])) ?></span></div></div><?php endif; ?>
          <div class="info-linha"><?= icon('calendar') ?><div><strong>Como agendar</strong><br><span class="muted">Depois do pagamento, a clínica confirma e combina o dia e horário com você pelo chat do pedido. O voucher vale <?= (int)$o['validade_dias'] ?> dias.<?= (int)$o['sessoes'] > 1 ? ' São ' . (int)$o['sessoes'] . ' sessões, usadas uma de cada vez.' : '' ?></span></div></div>
        </div>
      </div>

      <?php if ($o['aviso'] || (int)$o['requer_avaliacao']): ?><div class="caixa aviso-saude"><h2><?= icon('shield', 'ic') ?> Antes de contratar</h2><p style="margin:0"><?= e($o['aviso'] ?: 'Procedimento sujeito a avaliação profissional prévia.') ?></p></div><?php endif; ?>
      <?php if ($o['itens_pacote']): ?>
      <div class="caixa"><h2>O que está incluso</h2>
        <ul class="lista-itens"><?php foreach (preg_split('/\R/', trim($o['itens_pacote'])) as $it): if (trim($it) === '') continue; ?><li><?= e($it) ?></li><?php endforeach; ?></ul>
      </div>
      <?php endif; ?>

      <?php if ($o['descricao']): ?><div class="caixa"><h2>Descrição</h2><p style="white-space:pre-line;margin:0"><?= e($o['descricao']) ?></p></div><?php endif; ?>
      <?php if ($o['preparo']): ?><div class="caixa" style="background:var(--ambar-claro);border-color:#f3dc9c"><h2>Preparo</h2><p style="white-space:pre-line;margin:0"><?= e($o['preparo']) ?></p></div><?php endif; ?>

      <?php if ($reviews): ?>
      <div class="caixa"><h2>Avaliações da clínica</h2>
        <?php foreach ($reviews as $r) partial('review_item', ['r' => $r]); ?>
        <p style="margin:12px 0 0"><a href="<?= url('clinica/' . $clinic['slug']) ?>#avaliacoes">Ver todas as <?= (int)$clinic['rating_count'] ?> avaliações</a></p>
      </div>
      <?php endif; ?>
    </div>

    <aside class="caixa compra">
      <?php partial('price', ['o' => $o]); ?>
      <?php if ($o['preco_normal'] !== null && $o['promo_fim']): ?><p class="small" style="margin:8px 0 0"><span class="st st-ok">Promoção até <?= date_br($o['promo_fim'], false) ?></span><?php if (Auth::check()): ?> Depois, <?= money($o['preco_normal']) ?>.<?php endif; ?></p><?php endif; ?>
      <?php if (Auth::check() && $off > 0): ?><p class="small" style="color:var(--verde-esc);margin:6px 0 0">Você economiza <?= money((float)$o['preco_cheio'] - (float)$o['preco']) ?></p><?php endif; ?>
      <?php if ($o['estoque'] !== null): ?><p class="small" style="margin:10px 0 0"><?= (int)$o['estoque'] <= 5 ? '<span class="vagas">Restam só ' . (int)$o['estoque'] . ' vagas</span>' : (int)$o['estoque'] . ' vagas disponíveis' ?></p><?php endif; ?>
      <div style="margin-top:18px">
      <?php if (!Auth::check()): ?>
        <a class="btn btn-verde btn-bloco btn-lg" href="<?= url('cadastro', ['volta' => 'oferta/' . $o['id'] . '-' . $o['slug']]) ?>">Criar conta grátis e ver o valor</a>
        <p class="small muted" style="text-align:center;margin:10px 0 0">Já tem conta? <a href="<?= url('entrar', ['volta' => 'oferta/' . $o['id'] . '-' . $o['slug']]) ?>">Entrar</a></p>
      <?php elseif (Auth::role() === 'cliente'): ?>
        <form method="post" action="<?= url('sacola/adicionar') ?>">
          <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= $o['id'] ?>">
          <button class="btn btn-verde btn-bloco btn-lg" name="comprar" value="1"><?= icon('bag') ?>Comprar agora</button>
          <button class="btn btn-linha btn-bloco" style="margin-top:8px">Adicionar à sacola</button>
        </form>
      <?php else: ?>
        <p class="small muted">Entre com uma conta de paciente para comprar.</p>
      <?php endif; ?>
      </div>
      <a class="btn btn-linha btn-bloco" style="margin-top:8px" href="<?= url('pedir-orcamento', ['clinica' => $clinic['slug'], 'servico' => $o['titulo']]) ?>"><?= icon('chat') ?>Pedir orçamento</a>
      <div class="split-nota"><?= icon('shield', 'ic') ?> Pagamento seguro por Pix ou cartão. Se a clínica não puder atender, você recebe o dinheiro de volta.</div>
      <p class="small muted" style="margin:10px 0 0"><a href="<?= e(Contatos::facilit('Olá! Tenho uma dúvida sobre "' . $o['titulo'] . '" (' . $clinic['nome'] . ').')) ?>">Tirar dúvida com o Facilit Saúde</a>. Os contatos da clínica aparecem depois do pagamento.</p>
      <hr style="border:0;border-top:1px solid var(--linha);margin:18px 0">
      <?php partial('clinic_card', ['c' => $clinic + ['ofertas' => (int)DB::value('SELECT COUNT(*) FROM offers o WHERE o.clinic_id = ? AND ' . Catalog::visivelSql(), [$clinic['id']])]]); ?>
    </aside>
  </div>

  <?php if ($similares): ?>
  <section class="secao" style="padding-top:0">
    <div class="secao-topo"><h2>Compare em outras clínicas</h2></div>
    <div class="ofertas"><?php foreach ($similares as $s) partial('offer_card', ['o' => $s]); ?></div>
  </section>
  <?php endif; ?>
</div>
