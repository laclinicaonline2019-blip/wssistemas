<?php
declare(strict_types=1);

define('PUBLIC_DIR', __DIR__);
// Procura a pasta do sistema: ao lado (estrutura padrão) ou um nível acima da public_html (recomendado na HostGator)
$__app = is_file(dirname(__DIR__) . '/app/bootstrap.php') ? dirname(__DIR__) : (is_file(__DIR__ . '/../facilit-app/app/bootstrap.php') ? realpath(__DIR__ . '/../facilit-app') : dirname(__DIR__));
require $__app . '/app/bootstrap.php';

// "old input" de um único ciclo
$_SESSION['_old_now'] = $_SESSION['_old'] ?? [];
unset($_SESSION['_old']);

set_exception_handler(function (Throwable $e) {
    log_app('Erro não tratado: ' . $e->getMessage(), ['arquivo' => $e->getFile() . ':' . $e->getLine()]);
    http_response_code(500);
    if (config('debug')) {
        echo '<pre>' . e((string)$e) . '</pre>';
    } else {
        view('public/error', ['code' => 500, 'title' => 'Algo deu errado', 'msg' => 'Tente novamente em instantes.']);
    }
});

Security::boot();

Upgrade::run();
Orders::expireStale();
Commission::applyDue();
Fechamento::daily();

$r = new Router();

/* Vitrine pública */
$r->get('/', [PublicController::class, 'home']);
$r->get('/buscar', [PublicController::class, 'search']);
$r->get('/categoria/{slug}', [PublicController::class, 'category']);
$r->get('/oferta/{id}', [PublicController::class, 'offer']);
$r->get('/clinica/{slug}', [PublicController::class, 'clinic']);
$r->get('/para-clinicas', [PublicController::class, 'forClinics']);
$r->get('/como-funciona', [PublicController::class, 'howItWorks']);
$r->get('/termos', [PublicController::class, 'terms']);
$r->get('/campanhas', [CampaignController::class, 'index']);
$r->get('/campanhas/mais.json', [CampaignController::class, 'more']);
$r->post('/campanhas/vistas', [CampaignController::class, 'seen']);
$r->get('/campanha/{id}', [CampaignController::class, 'show']);
$r->get('/clube', [ClubController::class, 'index']);
$r->get('/clube/{id}', [ClubController::class, 'show']);
$r->post('/clube/{id}', [ClubController::class, 'join']);
$r->get('/ajuda', [ClubController::class, 'help']);
$r->post('/ajuda', [ClubController::class, 'helpSend']);
$r->get('/v/{token}', [VoucherController::class, 'qr']);

/* Conta */
$r->get('/entrar', [AuthController::class, 'loginForm']);
$r->post('/entrar', [AuthController::class, 'login']);
$r->get('/cadastro', [AuthController::class, 'registerForm']);
$r->post('/cadastro', [AuthController::class, 'register']);
$r->get('/associar-clinica', [AuthController::class, 'clinicForm']);
$r->post('/associar-clinica', [AuthController::class, 'clinicRegister']);
$r->post('/sair', [AuthController::class, 'logout']);
$r->get('/esqueci-senha', [AuthController::class, 'forgotForm']);
$r->post('/esqueci-senha', [AuthController::class, 'forgot']);
$r->get('/redefinir-senha/{token}', [AuthController::class, 'resetForm']);
$r->post('/redefinir-senha/{token}', [AuthController::class, 'reset']);
$r->get('/entrar/verificacao', [AuthController::class, 'twoFactorForm']);
$r->post('/entrar/verificacao', [AuthController::class, 'twoFactor']);
$r->get('/seguranca', [SecurityController::class, 'index']);
$r->post('/seguranca/senha', [SecurityController::class, 'password']);
$r->post('/seguranca/2fa/ativar', [SecurityController::class, 'enable2fa']);
$r->post('/seguranca/2fa/desativar', [SecurityController::class, 'disable2fa']);

/* Paciente */
$r->get('/sacola', [CustomerController::class, 'cart']);
$r->post('/sacola/adicionar', [CustomerController::class, 'cartAdd']);
$r->post('/sacola/atualizar', [CustomerController::class, 'cartUpdate']);
$r->post('/sacola/cupom', [CustomerController::class, 'cartCoupon']);
$r->get('/finalizar', [CustomerController::class, 'checkout']);
$r->post('/finalizar', [CustomerController::class, 'placeOrder']);
$r->get('/pagamento/{codigo}', [CustomerController::class, 'payment']);
$r->post('/pagamento/{codigo}/cartao', [CustomerController::class, 'payCard']);
$r->post('/pagamento/{codigo}/simular', [CustomerController::class, 'payDemo']);
$r->get('/pedido/{codigo}/status', [CustomerController::class, 'orderStatus']);
$r->get('/meus-pedidos', [CustomerController::class, 'orders']);
$r->get('/meus-vouchers', [VoucherController::class, 'mine']);
$r->get('/pedido/{codigo}/voucher.pdf', [VoucherController::class, 'pdf']);
$r->get('/pedido/{codigo}', [CustomerController::class, 'order']);
$r->post('/pedido/{codigo}/mensagem', [CustomerController::class, 'orderMessage']);
$r->post('/pedido/{codigo}/cancelar', [CustomerController::class, 'orderCancel']);
$r->post('/pedido/{codigo}/avaliar', [CustomerController::class, 'orderReview']);
$r->get('/minha-conta', [CustomerController::class, 'account']);
$r->post('/minha-conta', [CustomerController::class, 'accountSave']);
$r->post('/favoritar/{id}', [CustomerController::class, 'favorite']);
$r->get('/notificacoes', [CustomerController::class, 'notifications']);

/* Painel da clínica */
$r->get('/painel', [ClinicController::class, 'dashboard']);
$r->get('/painel/pedidos', [ClinicController::class, 'orders']);
$r->get('/painel/pedidos/novos.json', [ClinicController::class, 'ordersFeed']);
$r->get('/painel/pedido/{id}', [ClinicController::class, 'order']);
$r->post('/painel/pedido/{id}/aceitar', [ClinicController::class, 'orderAccept']);
$r->post('/painel/pedido/{id}/agendar', [ClinicController::class, 'orderSchedule']);
$r->post('/painel/pedido/{id}/realizar', [ClinicController::class, 'orderComplete']);
$r->post('/painel/pedido/{id}/cancelar', [ClinicController::class, 'orderCancel']);
$r->post('/painel/pedido/{id}/mensagem', [ClinicController::class, 'orderMessage']);
$r->post('/painel/validar-voucher', [VoucherController::class, 'lookup']);
$r->get('/painel/voucher', [VoucherController::class, 'page']);
$r->get('/painel/voucher/{codigo}', [VoucherController::class, 'show']);
$r->post('/painel/voucher/{codigo}/usar', [VoucherController::class, 'use']);
$r->get('/painel/campanhas', [CampaignController::class, 'clinicIndex']);
$r->post('/painel/campanhas', [CampaignController::class, 'clinicSave']);
$r->post('/painel/campanhas/autorizacao', [CampaignController::class, 'clinicAllow']);
$r->get('/painel/campanhas/nova', [CampaignController::class, 'clinicForm']);
$r->get('/painel/campanhas/{id}', [CampaignController::class, 'clinicForm']);
$r->post('/painel/campanhas/{id}/remover', [CampaignController::class, 'clinicAction']);
$r->get('/painel/ofertas', [ClinicController::class, 'offers']);
$r->get('/painel/ofertas/nova', [ClinicController::class, 'offerForm']);
$r->get('/painel/ofertas/{id}/editar', [ClinicController::class, 'offerForm']);
$r->post('/painel/ofertas/salvar', [ClinicController::class, 'offerSave']);
$r->post('/painel/ofertas/{id}/alternar', [ClinicController::class, 'offerToggle']);
$r->post('/painel/ofertas/{id}/duplicar', [ClinicController::class, 'offerDuplicate']);
$r->get('/painel/medicos', [ClinicController::class, 'doctors']);
$r->post('/painel/medicos/salvar', [ClinicController::class, 'doctorSave']);
$r->post('/painel/medicos/{id}/alternar', [ClinicController::class, 'doctorToggle']);
$r->get('/painel/financeiro', [ClinicController::class, 'finance']);
$r->get('/painel/recebimento', [ClinicController::class, 'payout']);
$r->post('/painel/recebimento', [ClinicController::class, 'payoutSave']);
$r->post('/painel/recebimento/asaas/subconta', [ClinicController::class, 'asaasSubaccount']);
$r->get('/painel/recebimento/mercadopago/conectar', [ClinicController::class, 'mpConnect']);
$r->get('/painel/recebimento/mercadopago/retorno', [ClinicController::class, 'mpCallback']);
$r->post('/painel/recebimento/mercadopago/desconectar', [ClinicController::class, 'mpDisconnect']);
$r->get('/painel/avaliacoes', [ClinicController::class, 'reviews']);
$r->post('/painel/avaliacoes/{id}/responder', [ClinicController::class, 'reviewReply']);
$r->get('/painel/servicos', [ClinicController::class, 'services']);
$r->post('/painel/servicos', [ClinicController::class, 'servicesSave']);
$r->get('/painel/comissoes', [ClinicController::class, 'commissions']);
$r->get('/painel/fotos', [ClinicController::class, 'photos']);
$r->post('/painel/fotos', [ClinicController::class, 'photoUpload']);
$r->post('/painel/fotos/{id}/excluir', [ClinicController::class, 'photoDelete']);
$r->post('/painel/fotos/{id}/legenda', [ClinicController::class, 'photoCaption']);
$r->get('/painel/perfil', [ClinicController::class, 'profile']);
$r->post('/painel/perfil', [ClinicController::class, 'profileSave']);

/* Admin */
$r->get('/admin', [AdminController::class, 'dashboard']);
$r->get('/admin/clinicas', [AdminController::class, 'clinics']);
$r->get('/admin/clinicas/{id}', [AdminController::class, 'clinic']);
$r->post('/admin/clinicas/{id}', [AdminController::class, 'clinicSave']);
$r->get('/admin/pedidos', [AdminController::class, 'orders']);
$r->get('/admin/pedidos/{id}', [AdminController::class, 'order']);
$r->post('/admin/pedidos/{id}/cancelar', [AdminController::class, 'orderCancel']);
$r->post('/admin/pedidos/{id}/marcar-pago', [AdminController::class, 'orderMarkPaid']);
$r->post('/admin/pedidos/{id}/estornado', [AdminController::class, 'orderMarkRefunded']);
$r->get('/admin/categorias', [AdminController::class, 'categories']);
$r->post('/admin/categorias', [AdminController::class, 'categorySave']);
$r->post('/admin/especialidades', [AdminController::class, 'specialtySave']);
$r->get('/admin/cupons', [AdminController::class, 'coupons']);
$r->post('/admin/cupons', [AdminController::class, 'couponSave']);
$r->get('/admin/usuarios', [AdminController::class, 'users']);
$r->post('/admin/usuarios/{id}', [AdminController::class, 'userSave']);
$r->get('/admin/configuracoes', [AdminController::class, 'settings']);
$r->post('/admin/configuracoes', [AdminController::class, 'settingsSave']);
$r->get('/admin/eventos', [AdminController::class, 'events']);
$r->get('/admin/comissoes', [AdminController::class, 'commissions']);
$r->post('/admin/comissoes', [AdminController::class, 'commissionSave']);
$r->get('/admin/avaliacoes', [AdminController::class, 'reviews']);
$r->post('/admin/avaliacoes/{id}', [AdminController::class, 'reviewModerate']);

$r->post('/admin/pedidos/{id}/liberar-contato', [VoucherController::class, 'adminContact']);
$r->post('/admin/vouchers/{id}/prorrogar', [VoucherController::class, 'adminExtend']);
$r->get('/admin/campanhas', [CampaignController::class, 'adminIndex']);
$r->post('/admin/campanhas', [CampaignController::class, 'adminSave']);
$r->post('/admin/campanhas/regras', [CampaignController::class, 'adminRules']);
$r->get('/admin/campanhas/{id}', [CampaignController::class, 'adminForm']);
$r->get('/admin/campanhas/{id}/editar', [CampaignController::class, 'adminEdit']);
$r->post('/admin/campanhas/{id}', [CampaignController::class, 'adminAction']);
$r->get('/admin/clube', [ClubController::class, 'admin']);
$r->post('/admin/clube', [ClubController::class, 'adminSave']);
$r->get('/admin/clube/{id}', [ClubController::class, 'adminShow']);
$r->post('/admin/clube/{id}', [ClubController::class, 'adminAction']);
$r->get('/admin/atendimento', [ClubController::class, 'support']);
$r->post('/admin/atendimento/{id}', [ClubController::class, 'supportSave']);
$r->get('/admin/moderacao', [ClubController::class, 'moderation']);
$r->post('/admin/moderacao', [ClubController::class, 'moderationSave']);
$r->get('/admin/indicadores', [ClubController::class, 'indicators']);

/* Clientes do WhatsApp, orçamentos, comissões a receber e premiação */
$r->get('/pedir-orcamento', [QuoteController::class, 'form']);
$r->post('/pedir-orcamento', [QuoteController::class, 'submit']);
$r->get('/orcamento/{grupo}', [QuoteController::class, 'client']);
$r->post('/orcamento/{grupo}/aceitar', [QuoteController::class, 'accept']);
$r->post('/orcamento/{grupo}/paguei', [QuoteController::class, 'paid']);
$r->get('/responder-orcamento/{token}', [QuoteController::class, 'clinicForm']);
$r->post('/responder-orcamento/{token}', [QuoteController::class, 'clinicAnswer']);

$r->get('/painel/orcamentos', [ClinicQuoteController::class, 'index']);
$r->get('/painel/orcamentos/{id}', [ClinicQuoteController::class, 'show']);
$r->post('/painel/orcamentos/{id}', [ClinicQuoteController::class, 'save']);
$r->get('/painel/fechamentos', [ClinicQuoteController::class, 'closings']);
$r->get('/painel/fechamentos/{id}', [ClinicQuoteController::class, 'closing']);

$r->get('/admin/whatsapp', [LeadController::class, 'contacts']);
$r->post('/admin/whatsapp', [LeadController::class, 'contactCreate']);
$r->get('/admin/whatsapp/configurar', [LeadController::class, 'config']);
$r->post('/admin/whatsapp/configurar', [LeadController::class, 'configSave']);
$r->get('/admin/whatsapp/{id}', [LeadController::class, 'contact']);
$r->post('/admin/whatsapp/{id}', [LeadController::class, 'contactSave']);
$r->get('/admin/encaminhamentos', [LeadController::class, 'referrals']);
$r->get('/admin/encaminhamentos/{id}', [LeadController::class, 'referral']);
$r->post('/admin/encaminhamentos/{id}', [LeadController::class, 'referralSave']);
$r->get('/admin/recebimentos', [BillingController::class, 'index']);
$r->get('/admin/recebimentos/relatorio', [BillingController::class, 'report']);
$r->post('/admin/recebimentos/fechar', [BillingController::class, 'closeNow']);
$r->post('/admin/recebimentos/regras', [BillingController::class, 'rules']);
$r->get('/admin/recebimentos/{id}', [BillingController::class, 'show']);
$r->post('/admin/recebimentos/{id}', [BillingController::class, 'save']);
$r->get('/admin/conciliacao', [ReconciliationController::class, 'index']);
$r->post('/admin/conciliacao', [ReconciliationController::class, 'run']);
$r->post('/admin/conciliacao/{id}', [ReconciliationController::class, 'save']);
$r->get('/admin/premiacao', [BillingController::class, 'prizes']);
$r->post('/admin/premiacao', [BillingController::class, 'prizesSave']);

$r->get('/webhook/whatsapp', fn() => WhatsApp::verifyWebhook());
$r->post('/webhook/whatsapp', fn() => WhatsApp::handleWebhook());

/* Webhooks dos gateways (sem CSRF; cada um tem a própria autenticação) */
if (str_starts_with((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), rtrim((string)parse_url(base_url(), PHP_URL_PATH), '/') . '/webhook/')) {
    Security::throttle('webhook', 240, 60, 300);
}
$r->post('/webhook/asaas', fn() => AsaasGateway::handleWebhook());
$r->post('/webhook/mercadopago', fn() => MercadoPagoGateway::handleWebhook());
$r->get('/webhook/mercadopago', fn() => MercadoPagoGateway::handleWebhook());
$r->post('/webhook/cielo', fn() => CieloGateway::handleWebhook());

$r->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
