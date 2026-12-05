<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountCourtesy;
use App\Models\AccountMeta;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Entry;
use App\Models\Invoice;
use App\Models\LegalAcceptance;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WhatsappActivation;
use App\Models\WhatsappConsent;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use App\Services\Ai\AiGateway;
use App\Services\Billing\BillingService;
use App\Services\WhatsApp\OfficialNumber;
use App\Services\WhatsApp\ProactiveMessenger;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\Legal;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 1.1.18 — contratação com pagamento antecipado (sem teste grátis), ativação do WhatsApp no cadastro, envios
 * automáticos só com primeira mensagem + autorização, Asaas (liberação, duplicidade, divergência, estorno), cortesia,
 * API pública de planos, termos versionados e exclusão segura de contas de teste.
 */
class Contratacao1118Test extends TestCase
{
    private const PHONE = '5511987650001';

    protected function setUp(): void
    {
        parent::setUp();
        OfficialNumber::save('5511900001111');
    }

    private function signup(array $over = [])
    {
        return $this->post('/cadastro', $this->signupData($over));
    }

    private function account(string $email): Account
    {
        return Account::query()->where('email', $email)->sole();
    }

    private function wa(string $text, string $from = self::PHONE)
    {
        $m = ['id' => 'wamid.'.uniqid('', true), 'from' => $from, 'type' => 'text', 'text' => ['body' => $text]];
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [$m]]]]]]]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'segredo-de-teste')], $body);
    }

    private function reply(): string
    {
        return end(WhatsAppClient::$sent)['body'] ?? '';
    }

    /** Cadastro + plano + código de ativação gerado (logado como o novo cliente). */
    private function readyForWhatsapp(string $email, string $phone = self::PHONE, bool $auto = true): Account
    {
        $this->signup(['email' => $email, 'phone' => $phone])->assertRedirect(route('onboarding'));
        $this->post('/app/contratar/plano', ['plan' => 'profissional', 'cycle' => 'monthly'])->assertRedirect(route('onboarding'));
        $this->post('/app/contratar/whatsapp', ['phone' => $phone, 'auto_messages' => $auto ? '1' : '0'])->assertRedirect(route('onboarding'));

        return $this->account($email);
    }

    // ================================================================ cadastro PF / PJ

    public function test_cadastro_pessoa_fisica_exige_cpf_e_registra_aceite_versionado(): void
    {
        $this->get('/cadastro')->assertOk()->assertSee('Assine agora')->assertSee('Pessoa física')->assertSee('Pessoa jurídica')->assertDontSee('teste grátis');
        $this->signup(['person_type' => 'pf', 'document' => self::cnpj(7)])->assertSessionHasErrors('document');   // PF com CNPJ
        $this->signup(['person_type' => 'pf', 'phone' => '1234'])->assertSessionHasErrors('phone');

        $this->signup(['person_type' => 'pf', 'email' => 'pf@t.local', 'name' => 'Maria Souza'])->assertRedirect(route('onboarding'));
        $a = $this->account('pf@t.local');
        $this->assertSame('pf', $a->person_type);
        $this->assertSame('pending', $a->subscription->status);
        $this->assertNull($a->subscription->trial_ends_at);
        $this->assertTrue($a->awaitingPayment());
        $this->assertNull($a->courtesy());                         // nenhuma cortesia automática
        $acc = LegalAcceptance::query()->where('account_id', $a->id)->get();
        $this->assertEqualsCanonicalizing(['termos', 'privacidade'], $acc->pluck('document')->all());
        $this->assertSame([Legal::TERMS_VERSION], $acc->pluck('version')->unique()->values()->all());
        $this->assertNotNull($acc->first()->accepted_at);
        $this->assertNotNull(AccountMeta::query()->find($a->id)->document_hash);
        // PF vê os planos de pessoa física (ou os de empresa, se não houver pessoal ativo)
        $this->get('/app/contratar')->assertOk()->assertSee('pessoa física')->assertSee('Escolha o plano');
    }

    public function test_cadastro_pessoa_juridica_e_cpf_cnpj_email_duplicados(): void
    {
        $doc = self::cnpj(11);
        $this->signup(['person_type' => 'pj', 'document' => $doc, 'email' => 'pj@t.local', 'admin_name' => 'Ana'])->assertRedirect(route('onboarding'));
        $this->assertSame('pj', $this->account('pj@t.local')->person_type);
        $this->post('/sair');
        $this->signup(['person_type' => 'pj', 'document' => $doc])->assertSessionHasErrors('document');           // mesmo CNPJ
        $this->signup(['person_type' => 'pj', 'email' => 'pj@t.local'])->assertSessionHasErrors('email');         // mesmo e-mail
        $this->signup(['person_type' => 'pj', 'document' => self::cpf(3)])->assertSessionHasErrors('document');   // PJ com CPF
        $this->assertSame(1, Account::query()->count());
    }

    public function test_contratacao_mensal_e_anual_com_precos_do_painel(): void
    {
        Plan::query()->where('code', 'profissional')->update(['price_monthly_cents' => 8123, 'price_yearly_cents' => 81234]);
        $this->signup(['email' => 'm@t.local'])->assertRedirect(route('onboarding'));
        $this->post('/app/contratar/plano', ['plan' => 'profissional', 'cycle' => 'monthly'])->assertRedirect(route('onboarding'));
        $this->assertSame([8123, 'monthly'], [Subscription::query()->sole()->price_cents, Subscription::query()->sole()->cycle]);
        $this->post('/app/contratar/plano', ['plan' => 'profissional', 'cycle' => 'yearly']);
        $this->assertSame([81234, 'yearly'], [Subscription::query()->sole()->price_cents, Subscription::query()->sole()->cycle]);
        // plano inativo ou "sob consulta" não pode ser contratado
        Plan::query()->where('code', 'empresarial')->update(['active' => false]);
        $this->post('/app/contratar/plano', ['plan' => 'empresarial', 'cycle' => 'monthly'])->assertSessionHas('error');
        $this->assertSame('profissional', Subscription::query()->sole()->plan->code);
    }

    // ================================================================ bloqueio antes do pagamento

    public function test_plano_ou_modalidade_de_preco_zero_nao_libera_acesso_sem_pagamento(): void
    {
        Plan::query()->where('code', 'profissional')->update(['price_yearly_cents' => 0]);
        $this->signup(['email' => 'zero@t.local', 'plan' => 'profissional', 'cycle' => 'yearly'])->assertRedirect(route('onboarding'));
        $sub = $this->account('zero@t.local')->subscription;
        $this->assertSame(['pending', 'monthly'], [$sub->status, $sub->cycle]);   // anual "grátis" não é aceito: começa no mensal
        $this->post('/app/contratar/plano', ['plan' => 'profissional', 'cycle' => 'yearly'])->assertSessionHas('error');
        $this->assertSame('pending', $sub->fresh()->status);
        $this->get('/app')->assertRedirect(route('onboarding'));
        $api = collect($this->getJson('/api/publica/planos')->json('planos'))->firstWhere('codigo', 'profissional');
        $this->assertNull($api['contratar_anual_url']);
    }

    public function test_plano_gratuito_nao_pode_ser_escolhido_pelo_cliente_em_assinatura(): void
    {
        Plan::query()->create(['code' => 'gratis', 'name' => 'Grátis', 'price_monthly_cents' => 0, 'price_yearly_cents' => 0, 'max_companies' => 1, 'max_users' => 1,
            'whatsapp_messages_month' => 300, 'ai_calls_month' => 0, 'features' => ['whatsapp' => true], 'active' => true, 'sort' => 0]);
        $this->signup(['email' => 'burla@t.local'])->assertRedirect(route('onboarding'));
        $a = $this->account('burla@t.local');
        // antes do pagamento: chamada direta ao endpoint de assinatura não ativa nada
        $this->post('/app/assinatura', ['plan' => 'gratis', 'cycle' => 'monthly'])->assertRedirect(route('onboarding'));
        $this->post('/app/contratar/plano', ['plan' => 'gratis', 'cycle' => 'monthly'])->assertSessionHas('error');
        $this->assertSame('pending', $a->subscription->fresh()->status);
        $this->get('/app')->assertRedirect(route('onboarding'));
        // cliente pagante também não troca sozinho para o plano gratuito
        $this->payFirstInvoice($a);
        $this->post('/app/assinatura', ['plan' => 'gratis', 'cycle' => 'monthly', 'consent' => '1'])->assertSessionHas('error');
        $this->assertNotSame('gratis', $a->subscription->fresh()->plan->code);
    }

    public function test_bloqueio_antes_do_pagamento_no_navegador_api_e_whatsapp(): void
    {
        $a = $this->readyForWhatsapp('blq@t.local');
        $company = $this->inAccount($a, fn () => Company::query()->first());

        $this->get('/app')->assertRedirect(route('onboarding'));
        $this->get('/app/resumo')->assertRedirect(route('onboarding'));
        $this->getJson('/app/api/mes?empresa='.$company->id)->assertStatus(402);
        $this->postJson('/app/api/lancamentos', ['empresa' => $company->id, 'tipo' => 'despesa', 'desc' => 'x', 'valor' => 10, 'data' => now()->toDateString()])->assertStatus(402);
        $this->postJson('/app/api/mensagem', ['texto' => 'paguei 50 de almoço'])->assertStatus(402);
        $this->get('/app/importar')->assertRedirect(route('onboarding'));
        // liberado antes do pagamento: contratação, assinatura, privacidade e suporte
        $this->get('/app/contratar')->assertOk();
        $this->get('/app/assinatura')->assertOk();
        $this->get('/app/privacidade')->assertOk();
        $this->get('/suporte')->assertOk();

        // WhatsApp ativado mas sem pagamento: não lança nada
        $code = WhatsappActivation::query()->sole()->code;
        $this->wa('Quero ativar meu WhatsApp no WS Finanças em Dia. Código: '.$code);
        $this->wa('paguei 50 de almoço');
        $this->assertStringContainsString('liberado só depois da confirmação do pagamento', $this->reply());
        $this->assertSame(0, Entry::withoutGlobalScopes()->count());
    }

    // ================================================================ ativação do WhatsApp no cadastro

    public function test_ativacao_do_whatsapp_no_cadastro_com_codigo_unico(): void
    {
        $a = $this->readyForWhatsapp('wa@t.local');
        $act = WhatsappActivation::query()->sole();
        $this->assertMatchesRegularExpression('/^WSF-[A-Z0-9]{6}$/', $act->code);
        $html = $this->get('/app/contratar')->assertOk()->getContent();
        $this->assertStringContainsString('Ativar meu WhatsApp', $html);
        $this->assertStringContainsString('https://wa.me/5511900001111?text='.rawurlencode($act->message()), $html);
        $this->getJson('/app/contratar/situacao')->assertJson(['etapa' => 'whatsapp', 'whatsapp' => 'aguardando', 'pago' => false]);

        $this->wa($act->message())->assertOk();
        $this->assertStringContainsString('WhatsApp ativado', $this->reply());
        $c = WhatsappContact::withoutGlobalScopes()->sole();
        $this->assertSame($a->id, $c->account_id);
        $this->assertNotNull($c->verified_at);
        $this->assertTrue(WhatsappConsent::allows($c));
        $this->assertSame(0, Entry::withoutGlobalScopes()->count());   // o código nunca vira lançamento
        $this->getJson('/app/contratar/situacao')->assertJson(['etapa' => 'pagamento', 'whatsapp' => 'ativado']);
        $this->get('/app/contratar')->assertSee('WhatsApp ativado (final 0001)');

        // reenviar a mesma mensagem não duplica nem vira lançamento
        $this->wa($act->message());
        $this->assertStringContainsString('já está ativado', $this->reply());
        $this->assertSame(1, WhatsappContact::withoutGlobalScopes()->count());
    }

    public function test_codigo_incorreto_expirado_outro_numero_e_novo_codigo(): void
    {
        $this->readyForWhatsapp('cod@t.local');
        $act = WhatsappActivation::query()->sole();

        $this->wa('Código: WSF-ZZZZZZ');
        $this->assertStringContainsString('Código não reconhecido', $this->reply());
        $this->wa($act->message(), '5511911112222');
        $this->assertStringContainsString('final 0001', $this->reply());
        $this->assertSame(0, WhatsappContact::withoutGlobalScopes()->count());

        $this->travel(31)->minutes();
        $this->wa($act->message());
        $this->assertStringContainsString('expirou', $this->reply());
        $this->getJson('/app/contratar/situacao')->assertJson(['whatsapp' => 'expirado']);
        $this->assertSame(0, Entry::withoutGlobalScopes()->count());

        // novo código: o anterior deixa de valer
        $this->post('/app/contratar/whatsapp/novo-codigo')->assertRedirect(route('onboarding'));
        $new = WhatsappActivation::query()->whereNull('canceled_at')->sole();
        $this->assertNotSame($act->code, $new->code);
        $this->wa($act->message());
        $this->assertStringContainsString('não reconhecido', $this->reply());
        $this->wa($new->message());
        $this->assertStringContainsString('WhatsApp ativado', $this->reply());
    }

    public function test_numero_de_whatsapp_duplicado_em_outra_conta(): void
    {
        $this->readyForWhatsapp('um@t.local');
        $this->wa(WhatsappActivation::query()->sole()->message());
        $this->post('/sair');

        $this->signup(['email' => 'dois@t.local', 'phone' => self::PHONE])->assertRedirect(route('onboarding'));
        $this->post('/app/contratar/plano', ['plan' => 'profissional', 'cycle' => 'monthly']);
        $this->post('/app/contratar/whatsapp', ['phone' => self::PHONE])->assertSessionHasErrors('phone');
        $this->assertStringContainsString('já está vinculado a outra conta', session('errors')->first('phone'));
        $this->assertSame(1, WhatsappActivation::query()->count());
    }

    public function test_codigo_de_validacao_antigo_nunca_vira_lancamento(): void
    {
        [$a] = $this->makeClient('profissional');
        $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Dono', 'phone' => self::PHONE, 'phone_hash' => WhatsappContact::hashPhone(self::PHONE),
            'phone_last4' => '0001', 'can_write' => true, 'active' => true, 'verified_at' => now()]));
        $this->wa('Código de validação do WS Finanças em Dia: 482 913');
        $this->assertStringContainsString('já está validado', $this->reply());
        $this->wa('482913');
        $this->assertSame(0, Entry::withoutGlobalScopes()->count());
    }

    // ================================================================ pagamento pelo Asaas

    private array $pay = [];

    /** Asaas sandbox simulado por HTTP; o pagamento devolvido muda conforme $this->pay (valor, status, cliente). */
    private function asaasFake(int $valueCents, string $status = 'RECEIVED', string $customer = 'cus_1'): void
    {
        $this->pay = ['value' => $valueCents / 100, 'status' => $status, 'customer' => $customer];
        if (config('services.asaas.mode') === 'asaas') {
            return;   // fake já registrado: só o pagamento mudou
        }
        config(['services.asaas.mode' => 'asaas', 'services.asaas.api_key' => 'chave-sandbox', 'services.asaas.sandbox' => true]);
        $pay = fn () => ['id' => 'pay_1', 'subscription' => 'sub_1', 'customer' => $this->pay['customer'], 'externalReference' => Subscription::query()->value('id'),
            'value' => $this->pay['value'], 'dueDate' => now()->toDateString(), 'status' => $this->pay['status'], 'billingType' => 'PIX', 'paymentDate' => now()->toDateString(),
            'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_1'];
        Http::fake([
            'api-sandbox.asaas.com/v3/customers?*' => Http::response(['data' => []]),
            'api-sandbox.asaas.com/v3/customers' => Http::response(['id' => 'cus_1']),
            'api-sandbox.asaas.com/v3/subscriptions' => Http::response(['id' => 'sub_1']),
            'api-sandbox.asaas.com/v3/subscriptions/sub_1/payments*' => fn () => Http::response(['data' => [array_merge($pay(), ['status' => 'PENDING'])]]),
            'api-sandbox.asaas.com/v3/payments/pay_1' => fn () => Http::response($pay()),
            'api-sandbox.asaas.com/v3/subscriptions/sub_1' => Http::response(['deleted' => true]),
        ]);
    }

    private function webhook(string $id, string $event = 'PAYMENT_RECEIVED')
    {
        return $this->postJson('/webhooks/asaas', ['id' => $id, 'event' => $event, 'payment' => ['id' => 'pay_1']], ['asaas-access-token' => 'token-asaas-teste']);
    }

    public function test_pagamento_confirmado_libera_automaticamente_e_webhook_duplicado_nao_repete(): void
    {
        $this->signup(['email' => 'pay@t.local'])->assertRedirect(route('onboarding'));
        $this->post('/app/contratar/plano', ['plan' => 'profissional', 'cycle' => 'monthly']);
        $this->post('/app/contratar/whatsapp/pular');
        $a = $this->account('pay@t.local');
        $this->asaasFake(6990);

        $this->post('/app/contratar/pagar')->assertRedirect('https://sandbox.asaas.com/i/pay_1');
        $this->post('/app/contratar/pagar');   // clicar de novo não cria outra assinatura
        Http::assertSentCount(collect(Http::recorded())->count());
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($r) => $r[0]->method() === 'POST' && str_ends_with($r[0]->url(), '/v3/subscriptions'))->count());
        $this->assertSame('pending', $a->fresh()->subscription->status);
        $this->get('/app')->assertRedirect(route('onboarding'));

        $this->webhook('evt_1')->assertOk();
        $this->webhook('evt_1')->assertJson(['duplicado' => true]);
        $this->webhook('evt_2', 'PAYMENT_CONFIRMED')->assertOk();   // outro evento do mesmo pagamento: não reaplica
        $sub = $a->fresh()->subscription;
        $this->assertSame('active', $sub->status);
        $this->assertSame(1, Invoice::query()->where('status', 'paid')->count());
        $this->assertSame(1, SubscriptionEvent::query()->where('event', 'acesso_liberado')->count());
        $this->assertSame('concluido', AccountMeta::query()->find($a->id)->signup_step);
        $this->get('/app')->assertOk();
        $this->getJson('/app/contratar/situacao')->assertJson(['pago' => true, 'etapa' => 'concluido']);
    }

    public function test_pagamento_divergente_nao_libera(): void
    {
        $this->signup(['email' => 'div@t.local']);
        $this->post('/app/contratar/plano', ['plan' => 'profissional', 'cycle' => 'monthly']);
        $this->asaasFake(100);   // R$ 1,00 em vez do preço do plano
        $this->post('/app/contratar/pagar');
        $this->webhook('evt_9')->assertOk();
        $a = $this->account('div@t.local');
        $this->assertSame('pending', $a->subscription->status);
        $this->assertStringContainsString('não liberado automaticamente', (string) Invoice::query()->sole()->paid_note);
        $this->get('/app')->assertRedirect(route('onboarding'));

        // cliente diferente no Asaas também não libera
        Invoice::query()->delete();
        WebhookEvent::query()->delete();
        $this->asaasFake(6990, 'RECEIVED', 'cus_OUTRO');
        $this->webhook('evt_10')->assertOk();
        $this->assertSame('pending', $a->fresh()->subscription->status);
    }

    public function test_estorno_do_primeiro_pagamento_e_cancelamento(): void
    {
        $this->signup(['email' => 'est@t.local']);
        $this->post('/app/contratar/plano', ['plan' => 'profissional', 'cycle' => 'monthly']);
        $this->asaasFake(6990);
        $this->post('/app/contratar/pagar');
        $this->webhook('evt_a')->assertOk();
        $a = $this->account('est@t.local');
        $this->assertSame('active', $a->subscription->status);

        $this->asaasFake(6990, 'REFUNDED');
        $this->webhook('evt_b', 'PAYMENT_REFUNDED')->assertOk();
        $this->assertSame('pending', $a->fresh()->subscription->status);   // volta a aguardar pagamento
        $this->get('/app')->assertRedirect(route('onboarding'));
        $this->assertSame(1, SubscriptionEvent::query()->where('event', 'pagamento_estornado')->count());

        // cancelamento pelo proprietário: sem acesso, dados preservados
        $acct = $a->fresh();
        app(BillingService::class)->cancel($acct->load('subscription'), false, null, 'teste');
        $this->assertSame('canceled', $acct->fresh()->subscription->status);
        $this->assertFalse($acct->fresh()->canWrite());
    }

    // ================================================================ cortesia do proprietário

    private function owner(): User
    {
        return User::query()->firstOrCreate(['email' => 'dono@t.local'], ['name' => 'Dono', 'password' => 'Senha@Forte123', 'is_platform_admin' => true]);
    }

    public function test_cortesia_concedida_pelo_proprietario_por_prazo_e_indeterminada(): void
    {
        $this->signup(['email' => 'cort@t.local']);
        $a = $this->account('cort@t.local');
        $this->post('/sair');
        $client = User::query()->where('email', 'cort@t.local')->sole();

        $this->actingAs($this->owner())->post('/admin/clientes/'.$a->id.'/acao', ['action' => 'courtesy', 'days' => 10, 'reason' => 'parceiro'])->assertSessionHas('ok');
        $this->assertTrue($a->fresh()->canWrite());
        $this->assertFalse($a->fresh()->awaitingPayment());
        $this->actingAs($client)->get('/app')->assertOk();
        $this->actingAs($this->owner())->get('/admin/clientes/'.$a->id)->assertOk()->assertSee('Cortesia ativa');

        $this->travel(11)->days();
        $this->assertTrue($a->fresh()->awaitingPayment());
        $this->actingAs($client)->get('/app')->assertRedirect(route('onboarding'));

        $this->actingAs($this->owner())->post('/admin/clientes/'.$a->id.'/acao', ['action' => 'courtesy', 'indefinite' => '1', 'reason' => 'conta do proprietário']);
        $this->travel(400)->days();
        $this->assertTrue($a->fresh()->canWrite());
        $this->actingAs($this->owner())->post('/admin/clientes/'.$a->id.'/acao', ['action' => 'revoke_courtesy']);
        $this->assertTrue($a->fresh()->awaitingPayment());
        // a rotina diária não suspende quem tem cortesia e nunca concede cortesia sozinha
        $this->ctx()->runAsSystem(fn () => app(BillingService::class)->run());
        $this->assertSame(0, AccountCourtesy::query()->whereNull('revoked_at')->count());
    }

    public function test_cliente_criado_pelo_proprietario_aguarda_pagamento_salvo_cortesia_marcada(): void
    {
        $this->actingAs($this->owner())->post('/admin/clientes', ['name' => 'Sem Cortesia', 'person_type' => 'pj', 'email' => 'sc@t.local', 'admin_name' => 'A',
            'plan' => 'profissional', 'cycle' => 'monthly'])->assertRedirect();
        $this->assertTrue($this->account('sc@t.local')->awaitingPayment());
        $this->actingAs($this->owner())->post('/admin/clientes', ['name' => 'Com Cortesia', 'person_type' => 'pf', 'email' => 'cc@t.local', 'admin_name' => 'B',
            'plan' => 'profissional', 'cycle' => 'monthly', 'courtesy' => 'indeterminado', 'courtesy_reason' => 'testes'])->assertRedirect();
        $this->assertTrue($this->account('cc@t.local')->canWrite());
        $this->assertNull($this->account('cc@t.local')->courtesy()->ends_at);
    }

    // ================================================================ mensagens automáticas

    public function test_envio_automatico_so_apos_primeira_mensagem_e_autorizacao(): void
    {
        [$a] = $this->makeClient('profissional');
        $c = $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Dono', 'phone' => self::PHONE, 'phone_hash' => WhatsappContact::hashPhone(self::PHONE),
            'phone_last4' => '0001', 'can_write' => true, 'active' => true, 'verified_at' => now()]));
        $pm = app(ProactiveMessenger::class);
        WhatsAppClient::$sent = [];

        // nunca escreveu: bloqueado, mesmo com autorização
        WhatsappConsent::set($c, true, 'painel');
        $this->assertSame('bloqueado', $pm->send($c, $a, 'relatorio', 'Resumo')['status']);
        $this->assertSame([], WhatsAppClient::$sent);

        // escreveu (abre a janela de 24 h) mas sem autorização: bloqueado
        WhatsappMessage::query()->create(['account_id' => $a->id, 'direction' => 'in', 'phone_hash' => $c->phone_hash, 'body' => 'oi', 'status' => 'received']);
        WhatsappConsent::set($c, false, 'painel');
        $this->assertSame('bloqueado', $pm->send($c, $a, 'relatorio', 'Resumo')['status']);

        // autorizado e dentro da janela: texto livre
        WhatsappConsent::set($c, true, 'painel');
        $this->assertSame('enviado', $pm->send($c, $a, 'relatorio', 'Resumo semanal')['status']);
        $this->assertSame('Resumo semanal', end(WhatsAppClient::$sent)['body']);

        // fora da janela, sem modelo aprovado: aguarda; com modelo: envia o modelo
        $this->travel(25)->hours();
        config(['services.whatsapp.report_template' => null]);
        $this->assertSame('aguardando', $pm->send($c, $a, 'relatorio', 'Resumo')['status']);
        PlatformSetting::put(ProactiveMessenger::TEMPLATES_KEY, ['relatorio' => ['nome' => 'relatorio_semanal', 'idioma' => 'pt_BR']]);
        $r = $pm->send($c, $a, 'relatorio', "Resumo\nlinha 2");
        $this->assertSame('enviado', $r['status']);
        $this->assertSame('template', end(WhatsAppClient::$sent)['type']);
        $this->assertSame('modelo relatorio_semanal', $r['detail']);

        // descadastro: PARAR
        $this->travelBack();
        $this->wa('PARAR');
        $this->assertFalse(WhatsappConsent::allows($c->fresh()));
        $this->assertSame('bloqueado', $pm->send($c, $a, 'relatorio', 'Resumo')['status']);
        $this->wa('receber avisos');
        $this->assertTrue(WhatsappConsent::allows($c->fresh()));

        // conta aguardando pagamento: só avisos da assinatura
        $a->subscription->update(['status' => 'pending']);
        $this->assertSame('bloqueado', $pm->send($c, $a->fresh(), 'lembrete', 'Conta vence hoje')['status']);
        $this->assertSame('enviado', $pm->send($c, $a->fresh(), 'assinatura', 'Pagamento pendente')['status']);
    }

    // ================================================================ API pública de planos (site comercial)

    public function test_api_publica_de_planos_somente_leitura_e_sincronizada(): void
    {
        $r = $this->getJson('/api/publica/planos', ['Origin' => 'https://wsfinancasemdia.com.br'])->assertOk();
        $r->assertHeader('Access-Control-Allow-Origin', 'https://wsfinancasemdia.com.br');
        $this->assertStringContainsString('public', (string) $r->headers->get('Cache-Control'));
        $codes = collect($r->json('planos'))->pluck('codigo');
        $this->assertEqualsCanonicalizing(Plan::query()->where('active', true)->pluck('code')->all(), $codes->all());
        $p = collect($r->json('planos'))->firstWhere('codigo', 'profissional');
        $this->assertSame(['centavos' => 6990, 'texto' => 'R$ 69,90/mês'], $p['mensal']);
        $this->assertStringContainsString('/cadastro?plano=profissional', $p['contratar_url']);
        $this->assertSame('pj', $p['publico']);
        // nada interno: sem ids, contagem de clientes, chaves ou faturamento
        $json = json_encode($r->json());
        foreach (['"id"', 'plan_id', 'account', 'api_key', 'token', 'gateway', 'assinantes'] as $bad) {
            $this->assertStringNotContainsString($bad, $json);
        }

        // painel do proprietário altera → o site recebe (desativado some; preço novo aparece)
        Plan::query()->where('code', 'basico')->update(['active' => false]);
        Plan::query()->where('code', 'profissional')->update(['price_monthly_cents' => 7990]);
        $r2 = $this->getJson('/api/publica/planos')->assertOk();
        $this->assertNotContains('basico', collect($r2->json('planos'))->pluck('codigo'));
        $this->assertSame(7990, collect($r2->json('planos'))->firstWhere('codigo', 'profissional')['mensal']['centavos']);
        $this->assertNull($r2->headers->get('Access-Control-Allow-Origin'));          // sem Origin: sem CORS
        $this->getJson('/api/publica/planos', ['Origin' => 'https://site-malicioso.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->post('/api/publica/planos')->assertStatus(405);                         // somente leitura

        // IA externa desligada: nenhuma opção com IA anunciada
        AiGateway::setExternal(false);
        $this->assertArrayNotHasKey('com_ia', collect($this->getJson('/api/publica/planos')->json('planos'))->firstWhere('codigo', 'profissional'));
    }

    // ================================================================ IA externa desligada por padrão

    public function test_ia_externa_desligada_por_padrao(): void
    {
        PlatformSetting::query()->where('key', AiGateway::EXTERNAL_KEY)->delete();
        AiGateway::resetCache();
        $this->assertFalse(AiGateway::externalEnabled());
        $this->assertFalse(Plan::query()->where('code', 'profissional')->sole()->sellsAi());
        $this->get('/privacidade')->assertSee('nenhum dado é enviado a fornecedores de inteligência artificial');
    }

    // ================================================================ termos e dados da empresa

    public function test_termos_sem_teste_gratis_e_dados_da_empresa_do_painel(): void
    {
        config(['wsf.brand.support_email' => 'suporte@seudominio.com.br']);
        Legal::flush();
        $terms = $this->get('/termos')->assertOk();
        $terms->assertDontSee('teste grátis')->assertSee('Não há período de teste gratuito')->assertSee('primeira mensagem')->assertSee('art. 49');
        $terms->assertDontSee('seudominio')->assertSee('[A PREENCHER: Razão social]');

        $this->actingAs($this->owner())->post('/admin/sistema/empresa', ['razao_social' => 'Empresa Exemplo Ltda', 'cnpj' => self::cnpj(99), 'email_suporte' => 'contato@empresa.test',
            'encarregado_email' => 'dpo@empresa.test'])->assertSessionHas('ok');
        $this->post('/sair');
        $this->get('/termos')->assertSee('Empresa Exemplo Ltda')->assertSee('contato@empresa.test');
        $this->get('/privacidade')->assertSee('dpo@empresa.test');
        $this->get('/suporte')->assertSee('contato@empresa.test');
    }

    // ================================================================ exclusão de conta de teste

    public function test_exclusao_segura_de_conta_de_teste(): void
    {
        $doc = self::cnpj(55);
        $this->readyForWhatsapp('del@t.local');
        $this->wa(WhatsappActivation::query()->sole()->message());
        $a = $this->account('del@t.local');
        $this->post('/sair');
        $owner = $this->owner();
        $auditBefore = AuditLog::query()->count();

        // conta não marcada como teste: recusa
        $this->actingAs($owner)->post('/admin/clientes/'.$a->id.'/excluir-teste', ['password' => 'Senha@Forte123', 'confirm' => 'EXCLUIR CONTA DE TESTE'])->assertSessionHas('error');
        $this->actingAs($owner)->post('/admin/clientes/'.$a->id.'/acao', ['action' => 'mark_test'])->assertSessionHas('ok');
        // senha ou frase errada: recusa
        $this->actingAs($owner)->post('/admin/clientes/'.$a->id.'/excluir-teste', ['password' => 'errada', 'confirm' => 'EXCLUIR CONTA DE TESTE'])->assertSessionHasErrors('password');
        $this->actingAs($owner)->post('/admin/clientes/'.$a->id.'/excluir-teste', ['password' => 'Senha@Forte123', 'confirm' => 'sim'])->assertSessionHasErrors('confirm');
        $this->assertNotNull(Account::query()->find($a->id));

        $this->actingAs($owner)->post('/admin/clientes/'.$a->id.'/excluir-teste', ['password' => 'Senha@Forte123', 'confirm' => 'EXCLUIR CONTA DE TESTE'])->assertSessionHas('ok');
        $this->assertNull(Account::query()->find($a->id));
        $this->assertSame(0, Subscription::query()->where('account_id', $a->id)->count());
        $this->assertSame(0, WhatsappContact::withoutGlobalScopes()->where('account_id', $a->id)->count());
        $this->assertNull(User::query()->where('email', 'del@t.local')->first());
        $this->assertGreaterThan($auditBefore, AuditLog::query()->count());          // auditoria preservada e acrescida
        $this->assertSame(1, AuditLog::query()->where('action', 'cliente.excluir_teste')->count());

        // CPF/CNPJ, e-mail e WhatsApp liberados para novo cadastro
        $this->post('/sair');
        $this->readyForWhatsapp('del@t.local');
        $this->wa(WhatsappActivation::query()->whereNull('confirmed_at')->sole()->message());
        $this->assertStringContainsString('WhatsApp ativado', $this->reply());

        // a conta do proprietário nunca pode ser marcada como teste
        $mine = $this->makeClient('profissional', ['Minha']);
        $this->inAccount($mine[0], fn () => Membership::query()->create(['account_id' => $mine[0]->id, 'user_id' => $owner->id, 'role' => 'admin', 'all_companies' => true, 'status' => 'active']));
        $this->actingAs($owner)->post('/admin/clientes/'.$mine[0]->id.'/acao', ['action' => 'mark_test']);
        $this->assertFalse((bool) AccountMeta::query()->find($mine[0]->id)?->is_test);
    }

    // ================================================================ painel e isolamento

    public function test_indicadores_do_painel_do_proprietario(): void
    {
        $this->signup(['person_type' => 'pf', 'email' => 'i1@t.local']);
        $this->post('/sair');
        $this->signup(['person_type' => 'pj', 'email' => 'i2@t.local']);
        $this->post('/sair');
        $this->payFirstInvoice($this->account('i2@t.local'));
        $html = $this->actingAs($this->owner())->get('/admin')->assertOk()->getContent();
        foreach (['Pessoa física', 'Pessoa jurídica', 'Assinantes ativos', 'Aguardando pagamento', 'Inadimplentes', 'Cancelados', 'Com cortesia', 'Receita do mês', 'Receita do ano', 'WhatsApp no mês'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
    }

    public function test_isolamento_entre_contas_na_contratacao(): void
    {
        $this->readyForWhatsapp('iso1@t.local');
        $act1 = WhatsappActivation::query()->sole();
        $this->post('/sair');
        $this->readyForWhatsapp('iso2@t.local', '5511987650002');
        $a2 = $this->account('iso2@t.local');
        // o código da conta 1 enviado do número da conta 2 não ativa nada na conta 2
        $this->wa($act1->message(), '5511987650002');
        $this->assertSame(0, WhatsappContact::withoutGlobalScopes()->count());
        // a situação consultada é sempre a da própria conta
        $this->getJson('/app/contratar/situacao')->assertJson(['whatsapp' => 'aguardando']);
        // simulação de envio não existe em produção nem fora do modo mock
        config(['services.whatsapp.mode' => 'cloud']);
        $this->post('/app/contratar/whatsapp/simular')->assertNotFound();
        $this->assertTrue($a2->fresh()->awaitingPayment());
    }
}
