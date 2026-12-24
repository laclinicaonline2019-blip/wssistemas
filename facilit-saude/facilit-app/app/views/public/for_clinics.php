<section class="faixa" style="padding-bottom:100px">
  <div class="wrap">
    <h1>Mais pacientes para a sua clínica, sem mensalidade</h1>
    <p class="sub">Publique consultas, exames e pacotes com o seu preço. Quando o paciente paga, a sua parte vai direto para a sua conta.</p>
    <a class="btn btn-verde btn-lg" href="<?= url('associar-clinica') ?>">Associar minha clínica</a>
  </div>
  <svg class="arco" viewBox="0 0 1200 110" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0 C 300 120, 900 120, 1200 0 L1200 110 L0 110 Z" fill="currentColor"/></svg>
</section>
<div class="wrap">
  <section class="secao">
    <h2>Como começar</h2>
    <div class="etapas">
      <div class="etapa"><h3>Cadastre a clínica</h3><p class="muted">CNPJ, endereço, bairro e responsável técnico. Nossa equipe confere e aprova.</p></div>
      <div class="etapa"><h3>Escolha onde receber</h3><p class="muted">Asaas, Mercado Pago ou Cielo. O split envia a sua parte para a sua conta automaticamente.</p></div>
      <div class="etapa"><h3>Publique os procedimentos</h3><p class="muted">Preço cheio, preço Facilit, vagas disponíveis, médico, preparo e prazo do resultado.</p></div>
      <div class="etapa"><h3>Atenda os pedidos</h3><p class="muted">O gestor de pedidos avisa cada venda. Aceite, combine o horário pelo chat e valide o voucher na recepção.</p></div>
    </div>
  </section>

  <section class="banda-clinica banda-uma">
    <div>
      <h2>Você só paga quando vende</h2>
      <p>Sem taxa de adesão e sem mensalidade. As condições comerciais são apresentadas em particular pela nossa equipe, antes de a sua clínica entrar no ar, e ficam sempre visíveis no seu painel.</p>
      <?php if (setting('contato_whatsapp')): ?><a class="btn btn-linha" style="background:#fff" target="_blank" rel="noopener" href="<?= e(wa_link(setting('contato_whatsapp'), 'Olá! Tenho uma clínica e quero conhecer as condições para ser parceiro da Facilit Saúde.')) ?>"><?= icon('whatsapp') ?>Conhecer as condições</a><?php endif; ?>
    </div>
  </section>

  <section class="secao">
    <h2>O que você pode vender</h2>
    <div class="cats" style="margin-top:12px">
      <?php foreach (Catalog::categories() as $c): ?><span class="cat"><?= icon($c['icone'] ?: 'tag') ?><?= e($c['nome']) ?></span><?php endforeach; ?>
    </div>
  </section>
  <p style="text-align:center;margin:32px 0"><a class="btn btn-lg" href="<?= url('associar-clinica') ?>">Associar minha clínica</a></p>
</div>
