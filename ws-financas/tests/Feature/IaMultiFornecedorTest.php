<?php

namespace Tests\Feature;

use App\Core\Audit\AuditLogger;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\AuditLog;
use App\Models\CostCenter;
use App\Models\Entry;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlanAiPrice;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionAi;
use App\Models\User;
use App\Models\WhatsappContact;
use App\Services\AccountService;
use App\Services\Ai\AiGateway;
use App\Services\Billing\BillingService;
use App\Services\FinanceService;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\Carbon;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 1.1.9 — IA com vários fornecedores (Groq, OpenAI, Gemini, DeepSeek; Anthropic pela biblioteca oficial), painel do
 * proprietário, planos com e sem IA (inclusive grátis), consultor no WhatsApp, centros de custo novos e "Despesas gerais".
 * Os fornecedores são simulados no ponto de rede (Http::fake): nenhuma chamada real sai durante os testes.
 */
class IaMultiFornecedorTest extends TestCase
{
    private const ADMIN = '5511987654321';

    private const EMP = '5511912345678';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        AiGateway::resetCache();
        config(['services.whatsapp.app_secret' => 'segredo-de-teste', 'services.anthropic.key' => '', 'wsf.ai.mode' => 'auto']);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
    }

    // ------------------------------------------------------------ apoio

    private function provider(string $code, string $key, ?string $model = null, bool $enabled = true): void
    {
        AiProvider::query()->updateOrCreate(['code' => $code], ['enabled' => $enabled, 'api_key' => $key, 'model' => $model, 'price_in_usd' => 0.1, 'price_out_usd' => 0.5]);
    }

    private function useAi(string $primary = 'groq', ?string $secondary = null): void
    {
        PlatformSetting::put(AiGateway::ON, true);
        PlatformSetting::put(AiGateway::PRIMARY, $primary);
        PlatformSetting::put(AiGateway::SECONDARY, $secondary);
    }

    private static function openAiReply(string $content, int $in = 50, int $out = 20): array
    {
        return ['choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out]];
    }

    private function contact($account, string $phone, array $extra = []): WhatsappContact
    {
        return $this->inAccount($account, fn () => WhatsappContact::query()->create(['label' => $extra['label'] ?? 'Dono', 'phone' => $phone,
            'phone_hash' => WhatsappContact::hashPhone($phone), 'phone_last4' => substr($phone, -4)] + $extra + ['can_write' => true, 'active' => true, 'verified_at' => now()]));
    }

    private function send(string $text, string $from = self::ADMIN)
    {
        $m = ['id' => 'wamid.'.uniqid('', true), 'from' => $from, 'type' => 'text', 'text' => ['body' => $text]];
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [$m]]]]]]]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'segredo-de-teste')], $body);
    }

    private function reply(): string
    {
        return end(WhatsAppClient::$sent)['body'] ?? '';
    }

    /** Plano profissional vendido "sem IA" (R$ 69,90) e "com IA" (R$ 99,90). */
    private function aiPlan(string $code = 'profissional', int $monthly = 9990): Plan
    {
        $p = Plan::query()->where('code', $code)->sole();
        PlanAiPrice::query()->updateOrCreate(['plan_id' => $p->id], ['offered' => true, 'price_monthly_cents' => $monthly, 'price_yearly_cents' => $monthly * 10]);

        return $p;
    }

    private function clientWithAi(bool $withAi = true, array $companies = ['Loja Centro']): array
    {
        $this->aiPlan();
        [$a, $u, $list] = $this->makeClient('profissional', $companies);
        $this->ctx()->runAsSystem(fn () => SubscriptionAi::query()->updateOrCreate(['subscription_id' => $a->subscription->id], ['account_id' => $a->id, 'with_ai' => $withAi]));

        return [$a->fresh('subscription.plan'), $u, $list];
    }

    private function seedExpenses($a, $company): void
    {
        $this->inAccount($a, function () use ($company) {
            $f = app(FinanceService::class);
            foreach ([['2026-09-05', 'Combustível', 'Posto', 40000], ['2026-09-10', 'Refeições', 'Almoço', 30000], ['2026-10-05', 'Combustível', 'Posto', 50000],
                ['2026-10-12', 'Delivery e lanches', 'iFood', 20000], ['2026-11-05', 'Combustível', 'Posto', 70000], ['2026-11-15', 'Assinaturas', 'Streaming', 5000],
                ['2026-11-20', 'Compras', 'Notebook Dell Inspiron', 300000]] as [$d, $cat, $desc, $c]) {
                $f->create($company, ['tipo' => 'despesa', 'desc' => $desc, 'valor_cents' => $c, 'data' => $d, 'pago' => true, 'cat' => $cat]);
            }
            foreach (['2026-09-01', '2026-10-01', '2026-11-01'] as $d) {
                $f->create($company, ['tipo' => 'receita', 'desc' => 'Vendas', 'valor_cents' => 500000, 'data' => $d, 'cat' => 'Vendas']);
            }
        });
    }

    // ============================================================ fornecedores

    public function test_groq_openai_deepseek_e_gemini_no_formato_de_cada_api_com_dados_mascarados(): void
    {
        $this->provider('groq', 'gsk_TESTE_groq_123456789', 'openai/gpt-oss-20b');
        $this->provider('openai', 'sk-TESTE-openai-123456789', 'gpt-4.1-mini');
        $this->provider('deepseek', 'sk-TESTE-deepseek-12345', 'deepseek-chat');
        $this->provider('gemini', 'AIzaTESTEgemini123456789', 'gemini-2.5-flash');
        Http::fake([
            'api.groq.com/*' => Http::response(self::openAiReply('{"category":"Lazer"}')),
            'api.openai.com/*' => Http::response(self::openAiReply('```json'."\n".'{"category":"Lazer"}'."\n".'```')),
            'api.deepseek.com/*' => Http::response(self::openAiReply('{"category":"Lazer"}')),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"category":"Lazer"}']]], 'finishReason' => 'STOP']],
                'usageMetadata' => ['promptTokenCount' => 30, 'candidatesTokenCount' => 5]]),
        ]);
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['category'], 'properties' => ['category' => ['type' => 'string']]];
        $gw = app(AiGateway::class);
        foreach (['groq', 'openai', 'deepseek', 'gemini'] as $code) {
            $this->useAi($code);
            $r = $gw->chat('categorizar', null, 'sistema', 'Paintball com o João, CPF 123.456.789-09, tel (82) 98788-2398', 200, $schema);
            $this->assertSame(['category' => 'Lazer'], json_decode($r['text'], true), $code);
            $this->assertSame($code, $r['provider']);
        }
        Http::assertSent(function (HttpRequest $req) {
            $body = json_decode($req->body(), true);
            $raw = $req->body();
            $this->assertStringNotContainsString('123.456.789-09', $raw);
            $this->assertStringNotContainsString('98788-2398', $raw);
            if (str_contains($req->url(), 'groq')) {
                $this->assertSame('https://api.groq.com/openai/v1/chat/completions', $req->url());
                $this->assertSame('Bearer gsk_TESTE_groq_123456789', $req->header('Authorization')[0]);
                $this->assertSame('openai/gpt-oss-20b', $body['model']);
                $this->assertSame('json_schema', $body['response_format']['type']);
                $this->assertSame('low', $body['reasoning_effort']);
                $this->assertArrayHasKey('max_completion_tokens', $body);
            }
            if (str_contains($req->url(), 'deepseek')) {
                $this->assertSame('json_object', $body['response_format']['type']);
                $this->assertArrayHasKey('max_tokens', $body);
            }
            if (str_contains($req->url(), 'googleapis')) {
                $this->assertStringContainsString('/models/gemini-2.5-flash:generateContent', $req->url());
                $this->assertSame('AIzaTESTEgemini123456789', $req->header('x-goog-api-key')[0]);
                $this->assertSame('application/json', $body['generationConfig']['responseMimeType']);
            }

            return true;
        });
        $this->assertSame(4, AiUsageLog::query()->where('status', 'ok')->count());
        // custo estimado: 30 tokens × US$ 0,10/M + 5 × US$ 0,50/M = 5,5 micro-dólares (arredondado)
        $this->assertSame(6, (int) AiUsageLog::query()->where('provider', 'gemini')->value('cost_usd_micros'));
    }

    public function test_reserva_pausa_automatica_e_sem_fornecedor_o_sistema_segue_sem_ia(): void
    {
        $this->provider('groq', 'gsk_TESTE_groq_123456789');
        $this->provider('openai', 'sk-TESTE-openai-123456789', 'gpt-4.1-mini');
        $this->useAi('groq', 'openai');
        $mode = 'limite';
        Http::fake(function (HttpRequest $req) use (&$mode) {
            if ($mode === 'limite') {
                return str_contains($req->url(), 'groq') ? Http::response(['error' => ['message' => 'Rate limit reached']], 429, ['Retry-After' => '120']) : Http::response(self::openAiReply('Resposta da reserva'));
            }

            return Http::response([], str_contains($req->url(), 'groq') ? 500 : 503);
        });
        $gw = app(AiGateway::class);
        $r = $gw->chat('analise', null, null, 'oi', 100);
        $this->assertSame('openai', $r['provider']);
        $this->assertTrue(AiGateway::paused('groq'));
        $this->assertTrue(AiUsageLog::query()->where('provider', 'openai')->value('fallback'));
        $this->assertSame('limite_taxa', AiUsageLog::query()->where('provider', 'groq')->value('error_code'));
        // principal pausado: a próxima chamada nem tenta o Groq (evita requisições e cobranças em excesso)
        $gw->chat('analise', null, null, 'oi', 100);
        Http::assertSentCount(3);

        // falhas seguidas pausam o fornecedor; sem nenhum disponível, nada é chamado e o resultado é null
        Cache::flush();
        $mode = 'fora';
        for ($i = 0; $i < 3; $i++) {
            $this->assertNull($gw->chat('analise', null, null, 'oi', 100));
        }
        $this->assertTrue(AiGateway::paused('groq'));
        $this->assertTrue(AiGateway::paused('openai'));
        $this->assertFalse($gw->available());
        $this->assertSame(0, $gw->chat('analise', null, null, 'oi', 100) === null ? 0 : 1);

        // IA desligada no painel: nada é chamado
        Cache::flush();
        PlatformSetting::put(AiGateway::ON, false);
        $this->assertFalse($gw->available());
    }

    public function test_painel_do_proprietario_guarda_chave_criptografada_mascara_testa_e_audita(): void
    {
        $owner = User::query()->create(['name' => 'Dono', 'email' => 'dono@t.local', 'password' => 'Senha@Forte123', 'is_platform_admin' => true]);
        $key = 'gsk_SEGREDO_real_ABCDEF1234567890wxyz';
        $this->actingAs($owner)->get('/admin/ia')->assertOk()->assertSee('Inteligência Artificial')->assertSee('Groq')->assertSee('DeepSeek')->assertSee('Google Gemini');
        $this->actingAs($owner)->post('/admin/ia/fornecedor/groq', ['enabled' => '1', 'api_key' => $key, 'model' => 'openai/gpt-oss-20b', 'price_in' => '0.075', 'price_out' => '0.3'])->assertSessionHas('ok');
        $this->actingAs($owner)->post('/admin/ia/configuracao', ['on' => '1', 'primary' => 'groq', 'secondary' => '', 'usd_brl' => '5.40', 'daily_cap' => '0'])->assertSessionHas('ok');

        $raw = DB::table('ai_providers')->where('code', 'groq')->value('api_key');
        $this->assertNotSame($key, $raw);
        $this->assertStringNotContainsString('ABCDEF', (string) $raw);
        $this->assertSame($key, AiProvider::query()->find('groq')->keyOrNull());
        $page = $this->actingAs($owner)->get('/admin/ia')->assertOk();
        $page->assertSee('••••wxyz')->assertDontSee($key)->assertDontSee('ABCDEF1234');

        $ok = true;
        Http::fake(function () use (&$ok) {
            return $ok ? Http::response(self::openAiReply('OK', 12, 1))
                : Http::response(['error' => ['message' => 'Invalid API Key gsk_SEGREDO_real_ABCDEF1234567890wxyz']], 401);
        });
        $this->actingAs($owner)->post('/admin/ia/fornecedor/groq/testar')->assertSessionHas('ok', fn ($m) => str_contains($m, 'OK — openai/gpt-oss-20b respondeu'));
        $t = AiProvider::query()->find('groq');
        $this->assertTrue((bool) $t->last_test_ok, (string) $t->last_test_info);

        // chave errada: teste falha com explicação, sem mostrar a chave
        $ok = false;
        $this->actingAs($owner)->post('/admin/ia/fornecedor/groq/testar')->assertSessionHas('error', fn ($m) => str_contains($m, 'chave recusada') && ! str_contains($m, 'ABCDEF'));

        // manter a chave ao salvar sem digitar; substituir; remover
        $this->actingAs($owner)->post('/admin/ia/fornecedor/groq', ['enabled' => '1', 'api_key' => '', 'model' => 'openai/gpt-oss-120b'])->assertSessionHas('ok');
        $this->assertSame($key, AiProvider::query()->find('groq')->keyOrNull());
        $this->actingAs($owner)->post('/admin/ia/fornecedor/groq', ['enabled' => '1', 'api_key' => 'gsk_NOVA_chave_00000000001111'])->assertSessionHas('ok', fn ($m) => str_contains($m, 'substituída'));
        $this->assertStringEndsWith('1111', AiProvider::query()->find('groq')->keyOrNull());

        // auditoria sem a chave; e-mails nunca levam a chave
        foreach (AuditLog::query()->where('action', 'like', 'ia.%')->get() as $l) {
            $this->assertStringNotContainsString('gsk_', json_encode($l->data));
        }
        $this->assertTrue(AuditLogger::verify()['ok']);

        // cliente não acessa o painel de IA
        [, $u] = $this->makeClient('profissional');
        $this->actingAs($u)->get('/admin/ia')->assertNotFound();
    }

    // ============================================================ planos com e sem IA, grátis

    public function test_plano_com_ia_e_sem_ia_no_cadastro_e_na_troca_com_autorizacao(): void
    {
        $this->aiPlan('profissional', 9990);
        $this->post('/cadastro', $this->signupData(['person_type' => 'pj', 'name' => 'Com IA', 'admin_name' => 'A', 'email' => 'comia@t.local',
            'plan' => 'profissional|ia', 'cycle' => 'monthly']))->assertRedirect(route('onboarding'));
        // 1.1.18: a escolha do plano (com/sem IA) fica na etapa 2 da contratação
        $this->get('/app/contratar?trocar=1')->assertOk()->assertSee('Profissional + inteligência artificial')->assertSee('value="profissional|ia"', false);
        $sub = Subscription::query()->latest('created_at')->first();
        $this->assertSame(9990, $sub->price_cents);
        $this->assertTrue($sub->account->aiEnabled());
        $this->post('/sair');
        $this->post('/cadastro', $this->signupData(['person_type' => 'pj', 'name' => 'Sem IA', 'admin_name' => 'B', 'email' => 'semia@t.local',
            'plan' => 'profissional', 'cycle' => 'monthly']))->assertRedirect(route('onboarding'));
        $sub2 = Subscription::query()->whereHas('account', fn ($q) => $q->where('name', 'Sem IA'))->sole();
        $this->payFirstInvoice($sub2->account);
        $sub2->refresh();
        $this->assertSame(6990, $sub2->price_cents);
        $this->assertFalse($sub2->account->aiEnabled());
        $this->get('/app/assinatura')->assertOk()->assertSee('com inteligência artificial');

        // assinou sem IA e quer passar para com IA: só com autorização
        $this->post('/app/assinatura', ['plan' => 'profissional', 'cycle' => 'monthly', 'ia' => '0', 'document' => '11222333000181'])->assertSessionHas('ok');
        $this->post('/app/assinatura', ['plan' => 'profissional', 'cycle' => 'monthly', 'ia' => '1'])->assertSessionHas('error');
        $this->assertFalse($sub2->fresh()->account->aiEnabled());
        $this->post('/app/assinatura', ['plan' => 'profissional', 'cycle' => 'monthly', 'ia' => '1', 'consent' => '1'])->assertSessionHas('ok');
        $this->assertSame(9990, $sub2->fresh()->price_cents);
        $this->assertTrue($sub2->fresh()->account->aiEnabled());

        // proprietário define o preço com IA pelo painel
        $owner = User::query()->create(['name' => 'Dono', 'email' => 'dono@t.local', 'password' => 'Senha@Forte123', 'is_platform_admin' => true]);
        $plan = Plan::query()->where('code', 'empresarial')->sole();
        $this->actingAs($owner)->put('/admin/planos/'.$plan->id, ['name' => $plan->name, 'price_monthly' => '149,90', 'price_yearly' => '1.499,00', 'max_companies' => 20, 'max_users' => 25,
            'whatsapp_messages_month' => 6000, 'features' => ['whatsapp'], 'active' => '1', 'kind' => 'business', 'ai_offered' => '1', 'ai_price_monthly' => '199,90', 'ai_price_yearly' => '1.999,00'])->assertSessionHas('ok');
        $this->assertSame(19990, $plan->fresh()->priceFor('monthly', true));
        $this->assertSame(14990, $plan->fresh()->priceFor('monthly'));
    }

    public function test_plano_gratis_sem_cobranca_no_asaas_e_sem_vencer(): void
    {
        $free = Plan::query()->create(['code' => 'gratis', 'name' => 'Grátis', 'price_monthly_cents' => 0, 'price_yearly_cents' => 0, 'max_companies' => 1, 'max_users' => 1,
            'whatsapp_messages_month' => 300, 'ai_calls_month' => 0, 'features' => ['whatsapp' => true], 'active' => true, 'sort' => 0]);
        PlanAiPrice::query()->create(['plan_id' => $free->id, 'offered' => true, 'price_monthly_cents' => 0, 'price_yearly_cents' => 0]);
        // 1.1.18: plano de preço zero NÃO é vendido no cadastro público (seria acesso sem pagamento) nem aparece no site
        $this->post('/cadastro', $this->signupData(['person_type' => 'pf', 'name' => 'Gratuito', 'email' => 'gratis@t.local',
            'plan' => 'gratis|ia', 'cycle' => 'monthly']))->assertSessionHasErrors('plan');
        $this->assertSame(0, Subscription::query()->count());
        $this->getJson('/api/publica/planos')->assertOk()->assertJsonMissing(['codigo' => 'gratis']);
        // só o proprietário atribui o plano gratuito (painel): fica ativo, sem cobrança e sem vencer
        app(AccountService::class)->registerPending(['name' => 'Gratuito', 'person_type' => 'pf', 'document' => $this->cpf(7), 'email' => 'gratis@t.local',
            'phone' => '11987650000', 'company_name' => 'Gratuito', 'admin_name' => 'Gratuito', 'admin_email' => 'gratis@t.local', 'password' => 'Senha@Forte123'], $free, 'monthly', true);
        $sub = Subscription::query()->sole();
        $this->assertSame('active', $sub->status);
        $this->assertSame(0, (int) $sub->price_cents);
        $this->assertNull($sub->trial_ends_at);
        $this->assertNull($sub->gateway_subscription_id);
        $this->assertTrue($sub->account->aiEnabled());
        $this->travelTo(now()->addDays(90));
        $this->ctx()->runAsSystem(fn () => app(BillingService::class)->run());
        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame(0, Invoice::query()->count());
        $this->assertTrue($sub->fresh()->account->canWrite());
    }

    // ============================================================ WhatsApp: consultor

    public function test_cinco_perguntas_de_consultoria_respondidas_pelo_sistema_sem_ia(): void
    {
        [$a, $u, [$loja]] = $this->clientWithAi(false);
        $this->contact($a, self::ADMIN, ['user_id' => $u->id]);
        $this->seedExpenses($a, $loja);
        Http::fake();
        $cases = [
            'Onde posso economizar?' => ['Onde economizar', 'Despesas médias', 'Combustível', 'Reduzir 20%'],
            'Como reduzir minhas despesas?' => ['Onde economizar', 'Sugestões'],
            'Quais são meus maiores gastos?' => ['Maiores gastos', 'Notebook Dell Inspiron', 'Por categoria'],
            'Compare minhas despesas dos últimos três meses.' => ['Comparação dos últimos 3 meses', 'Setembro', 'Outubro', 'Novembro', 'O que mais mudou'],
            'Como melhorar a saúde financeira da minha empresa?' => ['Onde economizar', 'Comprometimento da renda'],
        ];
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        foreach ($cases as $q => $expect) {
            $this->send($q);
            $reply = $this->reply();
            $this->assertStringNotContainsString('para pagar', $reply, $q);
            foreach ($expect as $e) {
                $this->assertStringContainsStringIgnoringCase($e, $reply, $q);
            }
            $this->assertStringNotContainsString('🤖', $reply, 'plano sem IA não usa IA');
        }
        Http::assertNothingSent();
        // números do sistema: setembro 700,00 · outubro 700,00 · novembro 3.750,00
        $this->send('compare 3 meses');
        $this->assertStringContainsString('despesas R$ 700,00', $this->reply());
        $this->assertStringContainsString('despesas R$ 3.750,00', $this->reply());
        // comandos simples continuam sem IA
        $this->send('100 almoço');
        $this->assertStringContainsString('registrada com sucesso', $this->reply());
        $this->send('qual meu saldo?');
        $this->assertStringContainsString('Saldo', $this->reply());
    }

    public function test_com_ia_a_orientacao_usa_so_totais_e_numero_inventado_e_descartado(): void
    {
        [$a, $u, [$loja]] = $this->clientWithAi(true);
        $this->contact($a, self::ADMIN, ['user_id' => $u->id]);
        $this->seedExpenses($a, $loja);
        $this->provider('groq', 'gsk_TESTE_groq_123456789', 'openai/gpt-oss-20b');
        $this->useAi('groq');
        $sent = [];
        Http::fake(function (HttpRequest $req) use (&$sent) {
            $sent[] = $req->body();

            return Http::response(self::openAiReply(count($sent) === 1
                ? 'Comece pelo Combustível, que pesa mais. Revise as assinaturas e defina uma meta mensal.'
                : 'Corte R$ 999,99 em delivery e você economiza garantido.'));
        });
        $this->send('Onde posso economizar?');
        $this->assertStringContainsString('🤖 *Orientação*', $this->reply());
        $this->assertStringContainsString('Comece pelo Combustível', $this->reply());
        $this->assertStringContainsString('Despesas médias', $this->reply());   // números do sistema continuam
        // o fornecedor recebeu só totais agregados: nada de descrições, nomes ou documentos
        $this->assertStringNotContainsString('Notebook', $sent[0]);
        $this->assertStringNotContainsString('Streaming', $sent[0]);
        $this->assertStringContainsString('R$', $sent[0]);
        // resposta com número inventado: descartada, fica a orientação por regras
        $this->send('Quais são meus maiores gastos?');
        $this->assertStringNotContainsString('999,99', $this->reply());
        $this->assertStringNotContainsString('🤖', $this->reply());
        $this->assertStringContainsString('Maiores gastos', $this->reply());
        $this->assertSame(2, AiUsageLog::query()->where('feature', 'orientar')->where('account_id', $a->id)->count());
    }

    public function test_funcionario_restrito_so_recebe_orientacao_da_entidade_autorizada(): void
    {
        [$a, $u, [$loja, $filial]] = $this->clientWithAi(false, ['Loja Centro', 'Filial Bairro']);
        $this->seedExpenses($a, $loja);
        $this->contact($a, self::EMP, ['label' => 'Carlos', 'company_ids' => [$filial->id]]);
        $this->send('Quais são meus maiores gastos no mês passado?', self::EMP);
        $this->assertStringContainsString('Filial Bairro', $this->reply());
        $this->assertStringNotContainsString('Loja Centro', $this->reply());
        $this->assertStringNotContainsString('Notebook', $this->reply());
    }

    // ============================================================ centros de custo pelo WhatsApp

    public function test_centro_de_custo_inexistente_pergunta_despesas_gerais_e_criacao(): void
    {
        [$a, $u, [$loja]] = $this->clientWithAi(false);
        $this->contact($a, self::ADMIN, ['user_id' => $u->id]);
        $this->inAccount($a, fn () => CostCenter::query()->create(['company_id' => $loja->id, 'name' => 'Veículos', 'active' => true]));

        // centro citado que não existe → avisa e pergunta se lança em Despesas gerais
        $this->send('250 combustível centro de custo Obra 15');
        $q = $this->reply();
        $this->assertStringContainsString('Não existe o centro de custo "Obra 15"', $q);
        $this->assertStringContainsString('Despesas gerais', $q);
        $this->assertStringContainsString('Criar o centro "Obra 15"', $q);
        $this->assertSame(0, Entry::withoutGlobalScopes()->count());
        $this->send('SIM');
        $e = Entry::withoutGlobalScopes()->sole();
        $this->assertNull($e->cost_center_id);
        $this->assertSame(25000, $e->amount_cents);
        $this->assertSame('Combustível', $e->description);

        // de novo, agora criando o centro
        $this->send('300 cimento cc Obra 15');
        $this->send('2');
        $cc = CostCenter::withoutGlobalScopes()->where('name', 'Obra 15')->sole();
        $this->assertSame($cc->id, Entry::withoutGlobalScopes()->where('description', 'Cimento')->sole()->cost_center_id);
        $this->assertStringContainsString('Centro de custo: Obra 15', $this->reply());

        // a partir daí o sistema já entende o centro novo
        $this->send('120 areia centro de custo obra 15');
        $this->assertSame($cc->id, Entry::withoutGlobalScopes()->where('description', 'Areia')->sole()->cost_center_id);
        $this->send('90 lavagem veiculo');   // singular/sem acento → "Veículos"
        $this->assertSame('Veículos', CostCenter::withoutGlobalScopes()->find(Entry::withoutGlobalScopes()->where('amount_cents', 9000)->sole()->cost_center_id)->name);

        // criar pelo comando
        $this->send('criar centro de custo Obra 20');
        $this->assertStringContainsString('Centro de custo "Obra 20" pronto', $this->reply());
        $this->send('50 parafusos centro de custo Obra 20');
        $this->assertSame('Obra 20', CostCenter::withoutGlobalScopes()->find(Entry::withoutGlobalScopes()->where('amount_cents', 5000)->sole()->cost_center_id)->name);
        $this->assertTrue(AuditLog::query()->where('action', 'centro_custo.criar')->exists());
    }

    public function test_funcionario_nao_cria_centro_e_restrito_escolhe_entre_os_permitidos(): void
    {
        [$a, $u, [$loja]] = $this->clientWithAi(false);
        $obra = $this->inAccount($a, fn () => CostCenter::query()->create(['company_id' => $loja->id, 'name' => 'Obra 12', 'active' => true]));
        $this->contact($a, self::EMP, ['label' => 'Carlos', 'cost_center_ids' => [$obra->id]]);
        $this->send('criar centro de custo Obra 99', self::EMP);
        $this->assertStringContainsString('Somente administrador ou gestor', $this->reply());
        $this->send('200 tinta centro de custo Obra 99', self::EMP);
        $q = $this->reply();
        $this->assertStringContainsString('Não existe o centro de custo "Obra 99"', $q);
        $this->assertStringNotContainsString('Despesas gerais', $q);   // restrito: só os centros permitidos
        $this->assertStringNotContainsString('Criar o centro', $q);
        $this->assertStringContainsString('Lançar no centro "Obra 12"', $q);
        $this->send('1', self::EMP);
        $this->assertSame($obra->id, Entry::withoutGlobalScopes()->sole()->cost_center_id);
        $this->assertSame(0, CostCenter::withoutGlobalScopes()->where('name', 'Obra 99')->count());
    }

    // ============================================================ atualização

    public function test_migracao_aditiva_idempotente_sem_colunas_novas_em_tabelas_existentes(): void
    {
        $m = require database_path('migrations/2026_12_01_000100_v119_ia_multifornecedor.php');
        $m->up();
        $m->down();
        foreach (['ai_providers', 'ai_usage_logs', 'plan_ai_prices', 'subscription_ai'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        // compatibilidade: sem configuração no painel, vale a chave da Anthropic do .env (como na 1.1.8)
        config(['services.anthropic.key' => 'sk-ant-TESTE-legado-123456']);
        $this->assertSame('anthropic', app(AiGateway::class)->chain()[0]['code']);
        $this->assertTrue(app(AiGateway::class)->chain()[0]['legacy']);
    }
}
