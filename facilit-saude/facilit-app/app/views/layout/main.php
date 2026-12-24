<?php
$u = Auth::user();
$cartCount = Cart::count();
$notifs = $u ? (int)DB::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND lida_em IS NULL', [$u['id']]) : 0;
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(($title ?? '') ? $title . ' | Facilit Saúde' : 'Facilit Saúde — consultas e exames com desconto perto de você') ?></title>
<meta name="description" content="<?= e($metaDesc ?? 'Consultas, exames, fisioterapia, odontologia e estética em clínicas parceiras perto de você. Pague online e receba o voucher.') ?>">
<meta name="theme-color" content="#0B5CAB">
<link rel="icon" href="<?= asset('img/favicon.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible:wght@400;700&family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700;12..96,800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body>
<header class="topo">
  <div class="wrap topo-in">
    <a class="marca" href="<?= url('/') ?>" aria-label="Facilit Saúde — início">
      <img src="<?= asset('img/symbol.png') ?>" alt=""><span>Facilit <b>Saúde</b></span>
    </a>
    <?php if (empty($hideTopSearch)): ?>
    <form class="busca-topo" action="<?= url('buscar') ?>" role="search">
      <input type="search" name="q" placeholder="Busque exame, consulta, médico ou clínica" value="<?= e($_GET['q'] ?? '') ?>" aria-label="Buscar">
      <button aria-label="Buscar"><?= icon('search') ?></button>
    </form>
    <?php endif; ?>
    <nav class="topo-acoes">
      <a class="topo-link topo-parc" href="<?= url('clinicas') ?>"><?= icon('building') ?><span class="rot">Clínicas Parceiras</span></a>
      <?php if (!$u): ?>
        <?php $aqui = in_array(basename((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)), ['entrar', 'cadastro', 'esqueci-senha', 'associar-clinica'], true) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' ? [] : ['volta' => (string)($_SERVER['REQUEST_URI'] ?? '/')]; ?>
        <a class="topo-link" href="<?= url('entrar', $aqui) ?>"><?= icon('user') ?><span class="rot">Entrar</span></a>
        <a class="btn btn-verde btn-sm" href="<?= url('cadastro', $aqui) ?>">Criar conta</a>
      <?php elseif ($u['role'] === 'clinica'): ?>
        <a class="btn btn-sm" href="<?= url('painel') ?>">Painel da clínica</a>
      <?php elseif ($u['role'] === 'admin'): ?>
        <a class="btn btn-sm" href="<?= url('admin') ?>">Administração</a>
      <?php else: ?>
        <a class="topo-link" href="<?= url('meus-vouchers') ?>"><?= icon('tag') ?><span class="rot">Vouchers</span></a>
        <a class="topo-link" href="<?= url('meus-pedidos') ?>"><?= icon('doc') ?><span class="rot">Meus pedidos</span></a>
        <a class="topo-link" href="<?= url('notificacoes') ?>" aria-label="Avisos"><?= icon('bell') ?><?php if ($notifs): ?><span class="bolinha"><?= $notifs ?></span><?php endif; ?></a>
        <a class="topo-link" href="<?= url('minha-conta') ?>"><?= icon('user') ?><span class="rot"><?= e(explode(' ', $u['nome'])[0]) ?></span></a>
      <?php endif; ?>
      <?php if (!$u || $u['role'] === 'cliente'): ?>
        <a class="topo-link" href="<?= url('sacola') ?>" aria-label="Sacola"><?= icon('bag') ?><span class="rot">Sacola</span><?php if ($cartCount): ?><span class="bolinha"><?= $cartCount ?></span><?php endif; ?></a>
      <?php endif; ?>
    </nav>
  </div>
</header>

<?php if ($f = flashes()): ?><div class="wrap"><?php foreach ($f as $m): ?>
  <div class="flash flash-<?= e($m['type']) ?>" role="status"><?= e($m['msg']) ?></div>
<?php endforeach; ?></div><?php endif; ?>

<main><?= $content ?></main>

<footer class="rodape">
  <div class="wrap">
    <div class="rodape-grid">
      <div>
        <a class="marca" href="<?= url('/') ?>"><img src="<?= asset('img/symbol.png') ?>" alt="" style="background:#fff;border-radius:12px;padding:3px"><span style="color:#fff">Facilit <b style="color:#5DD39A">Saúde</b></span></a>
        <p style="margin-top:12px;max-width:38ch">Consultas, exames e tratamentos nas clínicas parceiras perto de você. Você paga online e a clínica confirma o seu atendimento.</p>
      </div>
      <div><h4>Pacientes</h4><ul>
        <li><a href="<?= url('como-funciona') ?>">Como funciona</a></li>
        <li><a href="<?= url('buscar') ?>">Ver todas as ofertas</a></li>
        <li><a href="<?= url('clinicas') ?>">Clínicas Parceiras</a></li>
        <li><a href="<?= url('campanhas') ?>">Campanhas</a></li>
        <li><a href="<?= url('clube') ?>">Clube de Benefícios</a></li>
        <li><a href="<?= url('pedir-orcamento') ?>">Pedir orçamento</a></li>
        <li><a href="<?= url('meus-orcamentos') ?>">Meus orçamentos</a></li>
        <li><a href="<?= url('meus-pedidos') ?>">Meus pedidos</a></li>
        <li><a href="<?= url('meus-vouchers') ?>">Meus vouchers</a></li></ul></div>
      <div><h4>Clínicas</h4><ul>
        <li><a href="<?= url('para-clinicas') ?>">Seja um parceiro</a></li>
        <li><a href="<?= url('associar-clinica') ?>">Associar minha clínica</a></li>
        <li><a href="<?= url('painel') ?>">Painel da clínica</a></li></ul></div>
      <div><h4>Ajuda</h4><ul>
        <li><a href="<?= url('ajuda') ?>">Fale com a gente</a></li>
        <li><a href="<?= url('ajuda', ['tipo' => 'reclamacao']) ?>">Reclamações</a></li>
        <?php if (setting('contato_whatsapp')): ?><li><a href="<?= e(wa_link(setting('contato_whatsapp'))) ?>" target="_blank" rel="noopener">WhatsApp</a></li><?php endif; ?>
        <?php if (setting('contato_email')): ?><li><a href="mailto:<?= e(setting('contato_email')) ?>"><?= e(setting('contato_email')) ?></a></li><?php endif; ?>
        <li><a href="<?= url('termos') ?>">Termos de uso</a></li>
        <li><a href="<?= url('privacidade') ?>">Privacidade</a></li></ul></div>
    </div>
    <div class="fim">© <?= date('Y') ?> Facilit Saúde. A Facilit Saúde intermedeia a contratação; o atendimento é prestado pelas clínicas associadas, responsáveis técnicas pelos serviços. Em caso de emergência, ligue 192.</div>
  </div>
</footer>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
