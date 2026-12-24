<?php
$u = Auth::user();
$isAdmin = $u['role'] === 'admin';
$path = '/' . trim(substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(rtrim((string)parse_url(base_url(), PHP_URL_PATH), '/'))), '/');
$active = fn(string $p, bool $exact = false) => ($exact ? $path === $p : str_starts_with($path, $p)) ? ' ativo' : '';
if ($isAdmin) {
    $menu = [
        ['/admin', 'chart', 'Visão geral', true, null],
        ['/admin/clinicas', 'building', 'Clínicas', false, (int)DB::value("SELECT COUNT(*) FROM clinics WHERE status = 'pendente'")],
        ['/admin/pedidos', 'doc', 'Pedidos', false, null],
        ['/admin/indicadores', 'chart', 'Indicadores', false, null],
        ['/admin/campanhas', 'tag', 'Campanhas', false, (int)DB::value("SELECT COUNT(*) FROM campaigns WHERE status = 'pendente'") ?: null],
        ['/admin/moderacao', 'eye', 'Moderação', false, (int)DB::value("SELECT COUNT(*) FROM moderation WHERE status = 'pendente'") ?: null],
        ['/admin/atendimento', 'chat', 'Atendimento', false, (int)DB::value("SELECT COUNT(*) FROM support_requests WHERE status = 'aberto'") ?: null],
        ['/admin/clube', 'heart', 'Clube de Benefícios', false, null],
        ['/admin/whatsapp', 'whatsapp', 'Clientes WhatsApp', false, (int)DB::value("SELECT COUNT(DISTINCT contact_id) FROM wa_messages WHERE direcao = 'in' AND lida_em IS NULL AND contact_id IS NOT NULL") ?: null],
        ['/admin/encaminhamentos', 'arrow', 'Clientes nas clínicas', false, (int)DB::value("SELECT (SELECT COUNT(*) FROM referrals WHERE status = 'novo') + (SELECT COUNT(*) FROM payment_claims pc JOIN referrals r ON r.id = pc.referral_id WHERE pc.status = 'divergente' AND r.status <> 'cancelado')") ?: null],
        ['/admin/recebimentos', 'card', 'Receber das clínicas', false, (int)DB::value("SELECT COUNT(*) FROM closings WHERE status IN ('aberto','parcial') AND vencimento < ?", [date('Y-m-d')]) ?: null],
        ['/admin/conciliacao', 'check', 'Conciliação', false, Conciliacao::abertas() ?: null],
        ['/admin/premiacao', 'star', Premiacao::ativo() ? 'Sorteio mensal' : 'Sorteio (desligado)', false, null],
        ['/admin/categorias', 'list', 'Serviços (categorias)', false, (int)DB::value('SELECT COUNT(*) FROM categories WHERE criada_por_clinic_id IS NOT NULL AND created_at > ?', [date('Y-m-d H:i:s', strtotime('-14 days'))]) ?: null],
        ['/admin/comissoes', 'wallet', 'Taxas de comissão', false, null],
        ['/admin/avaliacoes', 'star', 'Avaliações', false, null],
        ['/admin/cupons', 'tag', 'Cupons de desconto', false, null],
        ['/admin/usuarios', 'users', 'Usuários', false, null],
        ['/admin/configuracoes', 'settings', 'Pagamentos e ajustes', false, null],
        ['/admin/eventos', 'link', 'Avisos dos gateways', false, null],
    ];
} else {
    $cl = Auth::clinic();
    $novos = (int)DB::value("SELECT COUNT(*) FROM orders WHERE clinic_id = ? AND status = 'pago'", [$cl['id']]);
    $semResp = (int)DB::value('SELECT COUNT(*) FROM reviews WHERE clinic_id = ? AND resposta IS NULL AND oculta = 0', [$cl['id']]);
    $avisoCom = (int)DB::value("SELECT COUNT(*) FROM notifications WHERE clinic_id = ? AND tipo = 'comissao' AND lida_em IS NULL", [$cl['id']]);
    $menu = [
        ['/painel', 'chart', 'Início', true, null],
        ['/painel/pedido', 'bag', 'Pedidos', false, $novos ?: null],
        ['/painel/voucher', 'check', 'Validar voucher', false, null],
        ['/painel/campanhas', 'tag', 'Campanhas', false, null],
        ['/painel/orcamentos', 'chat', 'Orçamentos', false, (int)DB::value("SELECT COUNT(*) FROM referrals WHERE clinic_id = ? AND status = 'enviado'", [$cl['id']]) ?: null],
        ['/painel/ofertas', 'tag', 'Procedimentos e preços', false, null],
        ['/painel/servicos', 'list', 'Serviços oferecidos', false, null],
        ['/painel/medicos', 'stethoscope', 'Médicos', false, null],
        ['/painel/avaliacoes', 'star', 'Avaliações', false, $semResp ?: null],
        ['/painel/fotos', 'eye', 'Fotos da clínica', false, null],
        ['/painel/financeiro', 'wallet', 'Financeiro', false, null],
        ['/painel/fechamentos', 'doc', 'Comissões a pagar', false, (int)DB::value("SELECT COUNT(*) FROM closings WHERE clinic_id = ? AND status IN ('aberto','parcial')", [$cl['id']]) ?: null],
        ['/painel/recebimento', 'card', 'Recebimento (split)', false, null],
        ['/painel/comissoes', 'tag', 'Taxas de comissão', false, $avisoCom ?: null],
        ['/painel/perfil', 'building', 'Perfil da clínica', false, null],
    ];
}
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(($title ?? 'Painel') . ' | Facilit Saúde') ?></title>
<link rel="icon" href="<?= asset('img/favicon.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible:wght@400;700&family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700;12..96,800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
</head>
<body>
<div class="painel">
  <aside class="lateral" id="lateral">
    <a class="marca" href="<?= url($isAdmin ? 'admin' : 'painel') ?>"><img src="<?= asset('img/symbol.png') ?>" alt=""><span>Facilit <b>Saúde</b></span></a>
    <nav>
      <?php foreach ($menu as [$p, $ic, $label, $exact, $cnt]): ?>
        <a class="nav<?= $active($p, $exact) ?>" href="<?= url($p === '/painel/pedido' ? 'painel/pedidos' : $p) ?>"><?= icon($ic) ?><?= e($label) ?><?php if ($cnt): ?><span class="cnt"><?= $cnt ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="rodape-lat">
      <div style="color:#fff;font-weight:700"><?= e($isAdmin ? 'Administração' : Auth::clinic()['nome']) ?></div>
      <div><?= e($u['email']) ?></div>
      <a href="<?= url('seguranca') ?>" style="color:#C9D6E6;display:flex;gap:8px;align-items:center;margin-top:8px"><?= icon('lock') ?>Segurança da conta</a>
      <a href="<?= url('/') ?>" style="color:#C9D6E6;display:flex;gap:8px;align-items:center;margin-top:8px"><?= icon('home') ?>Ver o site</a>
      <form method="post" action="<?= url('sair') ?>"><?= csrf_field() ?><button><?= icon('logout') ?>Sair</button></form>
    </div>
  </aside>
  <div class="principal">
    <button class="btn btn-linha btn-sm menu-mobile" type="button" data-toggle-menu style="margin-bottom:12px"><?= icon('menu') ?>Menu</button>
    <?php foreach (flashes() as $m): ?><div class="flash flash-<?= e($m['type']) ?>" role="status"><?= e($m['msg']) ?></div><?php endforeach; ?>
    <?= $content ?>
  </div>
</div>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
