<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\NotificationLog;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\Models\WhatsappContact;
use App\Models\WhatsappContactPref;
use App\Models\WhatsappMessage;
use App\Services\Billing\BillingService;
use App\Services\Billing\RenewalReminders;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 1.1.15 — Lembretes de renovação da assinatura pelo WhatsApp (única mensagem espontânea permitida):
 * mensal e anual, pagamento antecipado, renovação automática (Asaas), cobrança pendente, cancelamentos, reenvio de
 * webhook, falhas de envio, sem duplicidade, sem retroativos, sem cobranças novas, destinatário e autorização,
 * modelo × janela de 24 h, fuso do cliente, painel do proprietário e a proteção central contra outros disparos.
 */
class LembretesRenovacao1115Test extends TestCase
{
    private const PHONE = '5582987882398';

    private const LINK = 'https://www.asaas.com/i/abc123';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.whatsapp.app_secret' => 'segredo-de-teste', 'wsf.ai.mode' => 'off', 'services.asaas.webhook_token' => 'token-asaas-teste']);
        $this->travelTo(Carbon::parse('2026-12-13 10:00:00'));   // faltam 2 dias para 15/12
    }

    /** Cliente com assinatura ativa e número validado do titular (administrador). */
    private function client(string $cycle = 'monthly', ?string $periodEnd = '2026-12-15', string $phone = self::PHONE, string $gateway = 'mock'): array
    {
        Plan::query()->where('code', 'basico')->update(['features' => json_encode(['whatsapp' => true])]);
        [$a, $u] = $this->makeClient('profissional');
        $sub = Subscription::query()->where('account_id', $a->id)->firstOrFail();
        $sub->update(['status' => 'active', 'cycle' => $cycle, 'price_cents' => $cycle === 'yearly' ? 99900 : 9990, 'trial_ends_at' => null,
            'current_period_end' => $periodEnd, 'gateway' => $gateway, 'gateway_subscription_id' => $gateway === 'asaas' ? 'sub_1' : 'mock_sub_'.uniqid()]);
        $contact = $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Titular', 'phone' => $phone, 'phone_hash' => WhatsappContact::hashPhone($phone),
            'phone_last4' => substr($phone, -4), 'user_id' => $u->id, 'can_write' => true, 'active' => true, 'verified_at' => now()]));

        return [$a, $u, $sub->fresh(), $contact];
    }

    private function invoice($a, $sub, string $due, string $status = 'pending', ?string $url = self::LINK, string $payId = 'mock_pay_1'): Invoice
    {
        return Invoice::query()->create(['account_id' => $a->id, 'subscription_id' => $sub->id, 'amount_cents' => $sub->price_cents, 'due_date' => $due, 'status' => $status,
            'billing_type' => 'UNDEFINED', 'gateway_payment_id' => $payId, 'invoice_url' => $url, 'description' => 'Assinatura']);
    }

    private function window($a, WhatsappContact $c): void
    {
        $this->inAccount($a, fn () => WhatsappMessage::query()->create(['account_id' => $a->id, 'direction' => 'in', 'phone_hash' => $c->phone_hash, 'body' => 'oi', 'intent' => 'outro', 'status' => 'received']));
    }

    private function tick(?string $at = null): array
    {
        if ($at) {
            $this->travelTo(Carbon::parse($at));
        }

        return $this->ctx()->runAsSystem(fn () => app(RenewalReminders::class)->run());
    }

    private function logs(?string $status = null)
    {
        return NotificationLog::withoutGlobalScopes()->where('kind', 'renovacao')->when($status, fn ($q) => $q->where('status', $status))->get();
    }

    // ------------------------------------------------------------------ envio, conteúdo e repetição

    public function test_mensal_na_janela_envia_o_texto_completo_uma_unica_vez_sem_criar_cobranca(): void
    {
        [$a, , $sub, $c] = $this->client();
        $this->invoice($a, $sub, '2026-12-15');
        $this->window($a, $c);
        $invoices = Invoice::query()->count();

        $r = $this->tick();
        $this->assertSame(1, $r['enviados']);
        $this->assertCount(1, WhatsAppClient::$sent);
        $m = WhatsAppClient::$sent[0];
        $this->assertSame('text', $m['type']);
        $this->assertSame(self::PHONE, $m['to']);
        foreach (['Olá! Este é um lembrete do WS Finanças em Dia.', 'Sua assinatura está próxima do vencimento.', 'Plano: Profissional', 'Vencimento: 15/12/2026',
            'Faltam: 2 dias', 'Valor da renovação: R$ 99,90', self::LINK, 'Caso já tenha efetuado o pagamento, aguarde a confirmação.',
            'WS Finanças em Dia — Seu assistente financeiro inteligente.'] as $line) {
            $this->assertStringContainsString($line, $m['body']);
        }

        // rotina repetida (de hora em hora, ou duas ao mesmo tempo): nunca duplica
        $this->assertSame(0, $this->tick('2026-12-13 11:00:00')['enviados']);
        $this->assertSame(0, $this->tick('2026-12-13 15:00:00')['enviados']);
        $this->assertCount(1, WhatsAppClient::$sent);

        // dia seguinte: nível de 1 dia (singular)
        $this->window($a, $c);
        $this->assertSame(0, $this->tick('2026-12-14 08:30:00')['enviados']);   // antes das 9h do cliente
        $this->assertSame(1, $this->tick('2026-12-14 09:05:00')['enviados']);
        $this->assertStringContainsString('Faltam: 1 dia', end(WhatsAppClient::$sent)['body']);
        $this->assertSame(2, $this->logs('enviado')->count());

        $this->assertSame($invoices, Invoice::query()->count());   // nenhuma cobrança criada
        $this->assertSame([], WhatsAppClient::$blocked);
    }

    public function test_fora_da_janela_usa_o_modelo_aprovado_e_sem_modelo_nao_envia(): void
    {
        [$a, , $sub] = $this->client();
        $this->invoice($a, $sub, '2026-12-15');

        $r = $this->tick();
        $this->assertSame(1, $r['ignorados']);
        $this->assertSame([], WhatsAppClient::$sent);
        $this->assertStringContainsString('sem modelo', $this->logs('ignorado')->first()->error);

        PlatformSetting::put(RenewalReminders::SETTING, ['modelo' => 'lembrete_renovacao']);
        $this->assertSame(1, $this->tick('2026-12-14 10:00:00')['enviados']);
        $m = WhatsAppClient::$sent[0];
        $this->assertSame('template', $m['type']);
        $this->assertSame('[modelo lembrete_renovacao] Profissional | 15/12/2026 | 1 dia | R$ 99,90 | '.self::LINK, $m['body']);
    }

    public function test_sem_lembretes_retroativos_ou_acumulados(): void
    {
        [$a, , $sub, $c] = $this->client();
        $this->invoice($a, $sub, '2026-12-15');
        $this->window($a, $c);
        // o sistema ficou parado nos dias de 30 e 15: ao voltar, só o nível do dia (2) sai
        $this->tick();
        $this->assertCount(1, WhatsAppClient::$sent);
        $this->assertStringContainsString('Faltam: 2 dias', WhatsAppClient::$sent[0]['body']);
        $this->assertSame(1, $this->logs()->count());
        // dia sem nível (3 dias antes) e dia do vencimento: nada
        $this->assertSame(0, $this->tick('2026-12-12 10:00:00')['verificadas']);
        $this->assertSame(0, $this->tick('2026-12-15 10:00:00')['verificadas']);
        $this->assertSame(1, $this->logs()->count());
    }

    public function test_plano_anual_avisa_30_dias_antes_com_valor_e_link_seguro_do_painel(): void
    {
        [$a, , $sub, $c] = $this->client('yearly', '2027-01-12');
        $this->window($a, $c);
        $this->assertSame(1, $this->tick()['enviados']);
        $body = WhatsAppClient::$sent[0]['body'];
        $this->assertStringContainsString('Faltam: 30 dias', $body);
        $this->assertStringContainsString('Vencimento: 12/01/2027', $body);
        $this->assertStringContainsString('R$ 999,00', $body);
        $this->assertStringContainsString(route('billing.show'), $body);   // sem cobrança aberta: página de assinatura (com login)
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_link_que_nao_e_do_asaas_nunca_vai_na_mensagem(): void
    {
        [$a, , $sub, $c] = $this->client();
        $this->invoice($a, $sub, '2026-12-15', 'pending', 'http://golpe.example/pagar');
        $this->window($a, $c);
        $this->tick();
        $this->assertStringNotContainsString('golpe', WhatsAppClient::$sent[0]['body']);
        $this->assertStringContainsString(route('billing.show'), WhatsAppClient::$sent[0]['body']);
    }

    // ------------------------------------------------------------------ pagamento confirmado

    public function test_pagamento_antecipado_cancela_os_lembretes_restantes_na_hora(): void
    {
        [$a, , $sub, $c] = $this->client();
        $inv = $this->invoice($a, $sub, '2026-12-15');
        $this->window($a, $c);
        $this->tick();   // 2 dias: enviado
        $this->assertCount(1, WhatsAppClient::$sent);

        app(BillingService::class)->markInvoicePaidManually($inv, 'pix', null);
        $cancel = $this->logs('cancelado');
        $this->assertSame(['renov:'.$sub->id.':2026-12-15:1', 'renov:'.$sub->id.':2026-12-15:15', 'renov:'.$sub->id.':2026-12-15:30'], $cancel->pluck('dedupe_key')->sort()->values()->all());
        $this->assertTrue(SubscriptionEvent::query()->where('event', 'lembretes_renovacao_cancelados')->exists());

        $this->travelTo(Carbon::parse('2026-12-14 09:30:00'));
        $this->window($a, $c);   // conversa aberta: só não envia porque foi pago
        $this->assertSame(0, $this->tick('2026-12-14 10:00:00')['enviados']);
        $this->assertCount(1, WhatsAppClient::$sent);
    }

    public function test_mensal_recem_pago_nao_recebe_o_lembrete_de_30_dias(): void
    {
        [$a, , $sub, $c] = $this->client('monthly', '2027-01-12');
        $paid = $this->invoice($a, $sub, '2026-12-12', 'paid', null, 'mock_pay_0');
        $paid->update(['paid_at' => now()->subDay()]);
        $this->window($a, $c);
        $r = $this->tick();
        $this->assertSame(1, $r['ignorados']);
        $this->assertSame([], WhatsAppClient::$sent);
        $this->assertStringContainsString('pagamento confirmado há menos de', $this->logs('ignorado')->first()->error);
    }

    public function test_renovacao_automatica_no_asaas_confirma_antes_de_enviar_e_nunca_cria_cobranca(): void
    {
        config(['services.asaas.mode' => 'asaas', 'services.asaas.api_key' => 'chave', 'services.asaas.sandbox' => true]);
        $state = ['status' => 'PENDING'];
        Http::fake(function (HttpRequest $req) use (&$state) {
            if ($req->method() !== 'GET') {
                return Http::response(['erro' => 'nao deveria criar nada'], 500);
            }

            return Http::response(['data' => [['id' => 'pay_2', 'subscription' => 'sub_1', 'value' => 99.9, 'dueDate' => '2026-12-15', 'status' => $state['status'],
                'invoiceUrl' => 'https://sandbox.asaas.com/i/pay2', 'billingType' => 'PIX', 'paymentDate' => $state['status'] === 'RECEIVED' ? '2026-12-13' : null]]]);
        });
        [$a, , $sub, $c] = $this->client('monthly', '2026-12-15', self::PHONE, 'asaas');
        $this->window($a, $c);

        $this->assertSame(1, $this->tick()['enviados']);   // cobrança pendente sincronizada e link do Asaas
        $this->assertStringContainsString('https://sandbox.asaas.com/i/pay2', WhatsAppClient::$sent[0]['body']);

        // cliente pagou (débito automático/cartão): a sincronização antes do envio descobre e nada é enviado
        $state['status'] = 'RECEIVED';
        $this->travelTo(Carbon::parse('2026-12-14 09:30:00'));
        $this->window($a, $c);
        $this->assertSame(0, $this->tick('2026-12-14 10:00:00')['enviados']);
        $this->assertCount(1, WhatsAppClient::$sent);
        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame('2027-01-15', $sub->fresh()->current_period_end->toDateString());
        $this->assertSame('cancelado', $this->logs()->firstWhere('dedupe_key', 'renov:'.$sub->id.':2026-12-15:1')->status);

        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET');   // nunca cria/alterar cobrança
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_asaas_fora_do_ar_nao_envia_registra_falha_e_tenta_ate_3_vezes(): void
    {
        config(['services.asaas.mode' => 'asaas', 'services.asaas.api_key' => 'chave', 'services.asaas.sandbox' => true]);
        Http::fake(['*' => Http::response(['errors' => [['description' => 'indisponível']]], 503)]);
        [$a, , $sub, $c] = $this->client('monthly', '2026-12-15', self::PHONE, 'asaas');
        $this->window($a, $c);
        foreach (['10', '11', '12', '13', '14'] as $h) {
            $this->tick('2026-12-13 '.$h.':00:00');
        }
        $this->assertSame([], WhatsAppClient::$sent);
        $log = $this->logs()->sole();
        $this->assertSame('falha', $log->status);
        $this->assertSame(3, $log->attempts);
        $this->assertStringContainsString('Asaas', $log->error);
    }

    public function test_reenvio_do_webhook_do_asaas_nao_duplica_cancelamento_nem_pagamento(): void
    {
        config(['services.asaas.mode' => 'asaas', 'services.asaas.api_key' => 'chave', 'services.asaas.sandbox' => true]);
        Http::fake(['api-sandbox.asaas.com/v3/payments/pay_2' => Http::response(['id' => 'pay_2', 'subscription' => 'sub_1', 'value' => 99.9, 'dueDate' => '2026-12-15',
            'status' => 'RECEIVED', 'billingType' => 'PIX', 'paymentDate' => '2026-12-13'])]);
        [$a, , $sub] = $this->client('monthly', '2026-12-15', self::PHONE, 'asaas');
        $this->invoice($a, $sub, '2026-12-15', 'pending', 'https://www.asaas.com/i/pay2', 'pay_2');

        $h = ['asaas-access-token' => 'token-asaas-teste'];
        $this->postJson('/webhooks/asaas', ['id' => 'evt_9', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_2']], $h)->assertOk();
        $this->postJson('/webhooks/asaas', ['id' => 'evt_9', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_2']], $h)->assertJson(['duplicado' => true]);
        $this->postJson('/webhooks/asaas', ['id' => 'evt_10', 'event' => 'PAYMENT_CONFIRMED', 'payment' => ['id' => 'pay_2']], $h)->assertOk();   // outro evento, mesmo pagamento

        $this->assertSame(1, SubscriptionEvent::query()->where('event', 'lembretes_renovacao_cancelados')->count());
        $this->assertSame(1, SubscriptionEvent::query()->where('event', 'pagamento_confirmado')->count());
        $this->assertSame(4, $this->logs('cancelado')->count());   // 30, 15, 2 e 1 — nenhum tinha saído
        $this->assertSame(0, $this->tick()['enviados']);
        $this->assertSame([], WhatsAppClient::$sent);
    }

    // ------------------------------------------------------------------ quem não recebe

    public function test_cancelada_agendada_suspensa_em_atraso_teste_e_gratis_nao_recebem(): void
    {
        foreach ([['cancel_at_period_end' => true], ['status' => 'canceled'], ['status' => 'suspended'], ['status' => 'past_due'],
            ['status' => 'trialing', 'gateway_subscription_id' => null], ['price_cents' => 0, 'gateway_subscription_id' => null]] as $i => $change) {
            [$a, , $sub, $c] = $this->client('monthly', '2026-12-15', '55829878823'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
            $sub->update($change);
            $this->window($a, $c);
        }
        [$a] = $this->client('monthly', '2026-12-15', '5582987880099');
        $a->update(['status' => 'suspended']);

        $r = $this->tick();
        $this->assertSame(0, $r['verificadas']);
        $this->assertSame([], WhatsAppClient::$sent);
        $this->assertSame(0, $this->logs()->count());
    }

    public function test_so_o_titular_recebe_e_respeita_a_autorizacao_do_cliente(): void
    {
        [$a, $u, $sub, $c] = $this->client();
        $this->invoice($a, $sub, '2026-12-15');
        // funcionário (perfil financeiro) com número validado e conversa aberta: nunca recebe
        $emp = $this->addMember($a, 'financeiro', [], true);
        $ec = $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Funcionário', 'phone' => '5511912345678', 'phone_hash' => WhatsappContact::hashPhone('5511912345678'),
            'phone_last4' => '5678', 'user_id' => $emp->id, 'can_write' => true, 'active' => true, 'verified_at' => now()]));
        $this->window($a, $ec);
        $this->window($a, $c);

        // titular desativou no painel (Configurações → WhatsApp)
        $this->actingAs($u)->put(route('whatsapp.update', $c), ['label' => 'Titular', 'user_id' => $u->id, 'can_write' => 1, 'reminders_opt_in' => 0, 'active' => 1, 'renewal_reminders' => 0])->assertSessionHas('ok');
        $this->assertFalse(WhatsappContactPref::acceptsRenewal($c));
        $this->assertSame(1, $this->tick()['ignorados']);
        $this->assertSame([], WhatsAppClient::$sent);
        $this->assertStringContainsString('desativou', $this->logs('ignorado')->first()->error);

        // reativou: no próximo nível volta a receber — no número do titular, nunca no do funcionário
        $this->actingAs($u)->put(route('whatsapp.update', $c), ['label' => 'Titular', 'user_id' => $u->id, 'can_write' => 1, 'reminders_opt_in' => 0, 'active' => 1, 'renewal_reminders' => 1]);
        $this->travelTo(Carbon::parse('2026-12-14 09:30:00'));
        $this->window($a, $c);
        $this->assertSame(1, $this->tick('2026-12-14 10:00:00')['enviados']);
        $this->assertSame(self::PHONE, WhatsAppClient::$sent[0]['to']);
        $this->actingAs($u)->get(route('whatsapp.index'))->assertOk()->assertSee('Receber lembretes de renovação da assinatura');
    }

    public function test_sem_numero_do_titular_fica_registrado_e_nao_envia_a_ninguem(): void
    {
        [$a, , $sub, $c] = $this->client();
        $c->update(['verified_at' => null]);
        $this->invoice($a, $sub, '2026-12-15');
        $this->window($a, $c);
        $this->assertSame(1, $this->tick()['ignorados']);
        $this->assertSame([], WhatsAppClient::$sent);
        $this->assertStringContainsString('sem número validado', $this->logs('ignorado')->first()->error);
    }

    public function test_horario_segue_o_fuso_do_cliente(): void
    {
        [$a, , $sub, $c] = $this->client('monthly', '2026-12-15', '5568999990000');   // Acre: 2 h a menos que Brasília
        $this->invoice($a, $sub, '2026-12-15');
        $this->window($a, $c);
        $this->assertSame(0, $this->tick('2026-12-13 10:30:00')['verificadas']);   // 8h30 no Acre
        $this->assertSame(1, $this->tick('2026-12-13 11:05:00')['enviados']);      // 9h05 no Acre
        $this->assertSame(0, $this->tick('2026-12-13 23:30:00')['verificadas']);   // 21h30 no Acre: nunca à noite
    }

    public function test_falha_no_envio_tenta_de_novo_sem_duplicar(): void
    {
        [$a, , $sub, $c] = $this->client();
        $this->invoice($a, $sub, '2026-12-15');
        $this->window($a, $c);
        $stub = new class extends WhatsAppClient
        {
            public bool $fail = true;

            public function sendText(string $to, string $text, string $purpose = self::PURPOSE_REPLY): ?string
            {
                if ($this->fail) {
                    $this->lastResult = ['erro' => 'sem_conexao'];

                    return null;
                }

                return parent::sendText($to, $text, $purpose);
            }
        };
        $this->app->instance(WhatsAppClient::class, $stub);
        $this->assertSame(1, $this->tick()['falhas']);
        $this->assertSame('sem_conexao', $this->logs('falha')->first()->error);
        $stub->fail = false;
        $this->assertSame(1, $this->tick('2026-12-13 11:00:00')['enviados']);
        $this->assertSame(0, $this->tick('2026-12-13 12:00:00')['enviados']);
        $this->assertCount(1, WhatsAppClient::$sent);
        $this->assertSame(2, $this->logs('enviado')->sole()->attempts);
    }

    // ------------------------------------------------------------------ proteção central e painel

    public function test_protecao_central_bloqueia_qualquer_outro_envio_espontaneo(): void
    {
        $wa = app(WhatsAppClient::class);
        $this->assertNull($wa->sendText(self::PHONE, 'promoção!'));
        $this->assertNull($wa->sendTemplate(self::PHONE, 'alerta_financeiro', 'pt_BR', ['x']));
        // finalidade "renovacao" fora do serviço de renovação também é bloqueada
        $this->assertNull($wa->sendText(self::PHONE, 'falso lembrete', WhatsAppClient::PURPOSE_RENEWAL));
        $this->assertNull($wa->sendTemplate(self::PHONE, 'lembrete_renovacao', 'pt_BR', [], WhatsAppClient::PURPOSE_RENEWAL));
        // resposta só ao número que está sendo atendido
        WhatsAppClient::replying('5511900000000', fn () => $this->assertNull($wa->sendText(self::PHONE, 'para outro número')));
        $this->assertSame([], WhatsAppClient::$sent);
        $this->assertCount(5, WhatsAppClient::$blocked);
        $this->assertSame('bloqueado_protecao', $wa->lastResult['erro']);

        WhatsAppClient::replying(self::PHONE, fn () => $this->assertNotNull($wa->sendText(self::PHONE, 'resposta')));
        $this->assertCount(1, WhatsAppClient::$sent);
    }

    public function test_painel_do_proprietario_configura_desativa_e_mostra_historico(): void
    {
        [$a, , $sub, $c] = $this->client();
        $this->invoice($a, $sub, '2026-12-15');
        $owner = User::query()->create(['name' => 'Dono', 'email' => 'dono@t.local', 'password' => 'Senha@Forte123', 'is_platform_admin' => true]);

        $this->actingAs($owner)->get('/admin/renovacao')->assertOk()->assertSee('Lembretes de renovação')->assertSee('30, 15, 2, 1')->assertSee('Nenhum lembrete registrado');
        $this->actingAs($owner)->post('/admin/renovacao/configuracao', ['ativo' => 0, 'dias' => '30, 7, 1', 'hora' => 10, 'modelo' => 'lembrete_renovacao', 'idioma' => 'pt_BR',
            'silencio_apos_pagamento' => 10])->assertSessionHas('ok');
        $cfg = RenewalReminders::config();
        $this->assertSame([30, 7, 1], $cfg['dias']);
        $this->assertSame(10, $cfg['hora']);
        $this->assertFalse($cfg['ativo']);
        $this->assertTrue($this->tick()['desativado']);
        $this->assertSame(0, $this->logs()->count());

        $this->actingAs($owner)->post('/admin/renovacao/configuracao', ['ativo' => 1, 'dias' => '30, 15, 2, 1', 'hora' => 9, 'modelo' => 'lembrete_renovacao', 'idioma' => 'pt_BR', 'silencio_apos_pagamento' => 10]);
        $this->actingAs($owner)->post('/admin/renovacao/executar')->assertSessionHas('ok');
        $this->assertSame(1, $this->logs('enviado')->count());
        $this->actingAs($owner)->get('/admin/renovacao')->assertOk()->assertSee('enviado')->assertSee('final 2398')->assertSee($a->name);
        $this->actingAs($owner)->post('/admin/renovacao/configuracao', ['ativo' => 1, 'dias' => 'trinta', 'hora' => 9, 'silencio_apos_pagamento' => 10])->assertSessionHasErrors('dias');

        [, $u] = [$a, User::query()->where('is_platform_admin', false)->first()];
        $this->actingAs($u)->get('/admin/renovacao')->assertNotFound();   // cliente não vê o painel da plataforma
    }

    /** 1.1.18: além da renovação, a rotina de alertas envia — só a quem enviou a 1ª mensagem e autorizou (ProactiveMessenger). */
    public function test_agenda_so_tem_rotinas_de_envio_autorizado(): void
    {
        $cmds = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");
        $this->assertStringContainsString('wsf:renovacao', $cmds);
        $this->assertStringContainsString('wsf:alertas', $cmds);
        $this->assertStringNotContainsString('wsf:reminders', $cmds);
        $this->artisan('wsf:renovacao')->assertSuccessful();
    }
}
