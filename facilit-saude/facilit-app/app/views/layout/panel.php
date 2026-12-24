<?php
$u = Auth::user();
$ger = Auth::gerenciando(); // administrador dentro do painel de uma clínica
$isAdmin = $u['role'] === 'admin' && !$ger;
$path = '/' . trim(substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(rtrim((string)parse_url(base_url(), PHP_URL_PATH), '/'))), '/');
$active = fn(string $p, bool $exact = false) => ($exact ? $path === $p : str_starts_with($path, $p)) ? ' ativo' : '';
if ($isAdmin) {
    $menu = [
        ['/admin', 'chart', 'Visão geral', true, null],
        ['/admin/orcamentos', 'chat', 'Central de Orçamentos', false, (int)DB::value("SELECT COUNT(*) FROM quotes WHERE status = 'novo'") ?: null],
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
        ['/admin/categorias', 'list', 'Serviços e Categorias', false, (int)DB::value("SELECT COUNT(*) FROM categories WHERE situacao = 'pendente'") ?: null],
        ['/admin/procedimentos', 'flask', 'Procedimentos', false, (int)DB::value("SELECT (SELECT COUNT(*) FROM procedures WHERE status = 'pendente') + (SELECT COUNT(*) FROM offers WHERE habilitacao = 'pendente')") ?: null],
        ['/admin/banners', 'home', 'Página inicial e banners', false, null],
        ['/admin/importar', 'doc', 'Importar planilha', false, null],
        ['/admin/comissoes', 'wallet', 'Taxas de comissão', false, null],
        ['/admin/avaliacoes', 'star', 'Avaliações', false, null],
        ['/admin/cupons', 'tag', 'Cupons de desconto', false, null],
        ['/admin/usuarios', 'users', 'Usuários', false, null],
        ['/admin/configuracoes', 'settings', 'Pagamentos e ajustes', false, null],
        ['/admin/eventos', 'link', 'Avisos dos gateways', false, null],
    ];
    $menu = array_filter($menu, fn($m) => Auth::adminMenu($m[0]));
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
        ['/painel/medicos', 'stethoscope', 'Profissionais', false, null],
        ['/painel/avaliacoes', 'star', 'Avaliações', false, $semResp ?: null],
        ['/painel/fotos', 'eye', 'Fotos da clínica', false, null],
        ['/painel/financeiro', 'wallet', 'Financeiro', false, null],
        ['/painel/fechamentos', 'doc', 'Comissões a pagar', false, (int)DB::value("SELECT COUNT(*) FROM closings WHERE clinic_id = ? AND status IN ('aberto','parcial')", [$cl['id']]) ?: null],
        ['/painel/recebimento', 'card', 'Recebimento (split)', false, null],
        ['/painel/comissoes', 'tag', 'Taxas de comissão', false, $avisoCom ?: null],
        ['/painel/perfil', 'building', 'Perfil da clínica', false, null],
        ['/painel/importar', 'doc', 'Importar planilha', false, null],
        ['/painel/unidades', 'pin', 'Unidades', false, null],
        ['/painel/equipe', 'users', 'Equipe', false, null],
    ];
    $menu = array_filter($menu, fn($m) => Auth::clinicaMenu($m[0]));
    $unid = $ger ? [] : Auth::unidades();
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
    <?php if (!$isAdmin && count($unid) > 1): ?><form class="troca-unid" method="post" action="<?= url('painel/unidade') ?>"><?= csrf_field() ?><label for="tu">Unidade</label><select id="tu" name="unidade" data-autosubmit><?php foreach ($unid as $x): ?><option value="<?= (int)$x['id'] ?>" <?= (int)$x['id'] === (int)$cl['id'] ? 'selected' : '' ?>><?= e($x['nome']) ?></option><?php endforeach; ?></select></form><?php endif; ?>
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
  <main class="principal">
    <button class="btn btn-linha btn-sm menu-mobile" type="button" data-toggle-menu style="margin-bottom:12px"><?= icon('menu') ?>Menu</button>
    <?php if ($ger): ?><div class="barra-ger"><span><?= icon('shield', 'ic') ?> Você está gerenciando <strong><?= e($cl['nome']) ?></strong> como administrador. Tudo fica na auditoria.<?= (int)$cl['autoriza_admin'] ? '' : ' Preços e ofertas estão bloqueados até a clínica autorizar.' ?></span><form method="post" action="<?= url('admin/sair-da-clinica') ?>"><?= csrf_field() ?><button class="btn btn-sm">Sair da clínica</button></form></div><?php endif; ?>
    <?php foreach (flashes() as $m): ?><div class="flash flash-<?= e($m['type']) ?>" role="status"><?= e($m['msg']) ?></div><?php endforeach; ?>
    <?= $content ?>
  </main>
</div>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
