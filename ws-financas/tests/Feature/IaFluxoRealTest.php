<?php

namespace Tests\Feature;

use App\Core\Audit\AuditLogger;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\Entry;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\UsageCounter;
use App\Models\User;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use App\Services\Ai\AiGateway;
use App\Services\FinanceService;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\Carbon;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 1.1.10 — IA no FLUXO REAL de mensagens: webhook assinado → regras → (sem certeza) IA pelo AiGateway de verdade
 * (Groq/OpenAI simulados só na camada HTTP) → valor conferido no texto → lançamento/consulta/conversa → consumo por cliente
 * e fornecedor. Não basta o teste de conexão: aqui a IA precisa ser ACIONADA pela mensagem do cliente.
 */
class IaFluxoRealTest extends TestCase
{
    private const PHONE = '5582987882398';

    /** @var list<array{url:string, body:array}> */
    private array $calls = [];

    /** respostas da IA por trecho da mensagem do cliente */
    private array $interpret = [];

    private bool $groqDown = false;

    private string $composeText = 'Seus gastos estão concentrados em Combustível. Defina uma meta mensal e revise as despesas que se repetem.';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        AiGateway::resetCache();
        config(['services.whatsapp.app_secret' => 'segredo-de-teste', 'services.anthropic.key' => '', 'wsf.ai.mode' => 'auto']);
        $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));
        AiProvider::query()->create(['code' => 'groq', 'enabled' => true, 'api_key' => 'gsk_TESTE_fluxo_real_1234567890', 'model' => 'openai/gpt-oss-20b', 'price_in_usd' => 0.075, 'price_out_usd' => 0.30]);
        PlatformSetting::put(AiGateway::ON, true);
        PlatformSetting::put(AiGateway::PRIMARY, 'groq');
        Http::fake(function (HttpRequest $req) {
            $body = json_decode($req->body(), true);
            $this->calls[] = ['url' => $req->url(), 'body' => $body, 'raw' => $req->body()];
            if ($this->groqDown && str_contains($req->url(), 'groq')) {
                return Http::response(['error' => ['message' => 'rate limit']], 429);
            }
            $user = (string) collect($body['messages'] ?? [])->last()['content'];
            if (str_contains($user, 'Dados (JSON)') || str_contains($user, 'Resumo calculado')) {
                return Http::response(self::reply($this->composeText, 400, 60));
            }
            $message = str_contains($user, 'Mensagem: ') ? substr($user, strrpos($user, 'Mensagem: ') + 10) : $user;   // só a mensagem atual (sem o histórico)
            foreach ($this->interpret as $needle => $json) {
                if (str_contains(mb_strtolower($message), mb_strtolower($needle))) {
                    return Http::response(self::reply(json_encode($json + self::blank()), 300, 80));
                }
            }

            return Http::response(self::reply(json_encode(['intent' => 'desconhecido'] + self::blank()), 200, 20));
        });
    }

    private static function blank(): array
    {
        return ['amount' => null, 'date' => null, 'paid' => false, 'description' => '', 'company' => null, 'installments' => null, 'recurring' => false, 'category' => null,
            'period' => null, 'ambiguous' => false, 'payment_method' => null, 'cost_center' => null, 'months' => null, 'clarify' => null];
    }

    private static function reply(string $content, int $in, int $out): array
    {
        return ['choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out]];
    }

    private function client(bool $withAi = true, array $companies = ['Loja Centro']): array
    {
        $code = $withAi ? 'profissional' : 'basico';
        Plan::query()->where('code', 'basico')->update(['features' => json_encode(['whatsapp' => true])]);
        [$a, $u, $list] = $this->makeClient($code, $companies);
        $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Dono', 'phone' => self::PHONE, 'phone_hash' => WhatsappContact::hashPhone(self::PHONE),
            'phone_last4' => '2398', 'user_id' => $u->id, 'can_write' => true, 'active' => true, 'verified_at' => now()]));

        return [$a, $u, $list];
    }

    private function send(string $text, string $from = self::PHONE)
    {
        $m = ['id' => 'wamid.'.uniqid('', true), 'from' => $from, 'type' => 'text', 'text' => ['body' => $text]];
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [$m]]]]]]]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'segredo-de-teste')], $body);
    }

    private function reply_(): string
    {
        return end(WhatsAppClient::$sent)['body'] ?? '';
    }

    private function entries()
    {
        return Entry::withoutGlobalScopes()->whereNull('deleted_at')->orderBy('created_at')->orderBy('id')->get();
    }

    // ============================================================ a mensagem do teste real

    public function test_mensagem_do_teste_real_aciona_a_ia_lanca_certo_e_contabiliza_por_cliente_e_fornecedor(): void
    {
        [$a] = $this->client(true);
        $this->interpret['abasteci'] = ['intent' => 'despesa', 'amount' => 120, 'date' => '2026-12-02', 'paid' => true, 'description' => 'Abastecimento do carro',
            'category' => 'Combustível', 'payment_method' => 'Pix'];
        $this->send('Hoje abasteci meu carro e paguei cento e vinte reais no Pix. Registre esse gasto.')->assertOk();

        $e = $this->entries()->sole();
        $this->assertSame(['despesa', 12000, 'Combustível', 'Abastecimento do carro', true, '2026-12-02'],
            [$e->type, $e->amount_cents, $e->category, $e->description, $e->paid, $e->due_date->toDateString()]);
        $r = $this->reply_();
        $this->assertStringContainsString('✅ Despesa registrada com sucesso!', $r);
        $this->assertStringContainsString('💳 Pagamento: Pix', $r);
        $this->assertStringNotContainsString('conta em aberto', $r);

        // IA realmente acionada no fluxo — chamada HTTP à Groq com o modelo configurado
        $this->assertCount(1, $this->calls);
        $this->assertSame('https://api.groq.com/openai/v1/chat/completions', $this->calls[0]['url']);
        $this->assertSame('openai/gpt-oss-20b', $this->calls[0]['body']['model']);
        $this->assertStringNotContainsString('2398', $this->calls[0]['raw'], 'telefone do cliente não vai para o fornecedor');

        // contabilização: cliente + fornecedor + tokens + custo; mensagem marcada como "usou IA"
        $log = AiUsageLog::query()->sole();
        $this->assertSame([$a->id, 'groq', 'interpretar', 'ok', 300, 80], [$log->account_id, $log->provider, $log->feature, $log->status, $log->input_tokens, $log->output_tokens]);
        $this->assertSame((int) round(300 * 0.075 + 80 * 0.30), (int) $log->cost_usd_micros);
        $u = UsageCounter::current($a->id);
        $this->assertSame([1, 300, 80], [(int) $u->ai_calls, (int) $u->ai_input_tokens, (int) $u->ai_output_tokens]);
        $this->assertTrue(WhatsappMessage::query()->where('direction', 'in')->where('used_ai', true)->exists());
        $this->assertTrue(AuditLogger::verify()['ok']);
    }

    public function test_mesma_mensagem_sem_ia_no_plano_as_regras_entendem_o_valor_por_extenso(): void
    {
        $this->client(false);
        $this->send('Hoje abasteci meu carro e paguei cento e vinte reais no Pix. Registre esse gasto.');
        $e = $this->entries()->sole();
        $this->assertSame([12000, 'Combustível', true], [$e->amount_cents, $e->category, $e->paid]);
        $this->assertStringContainsString('💳 Pagamento: Pix', $this->reply_());
        $this->assertCount(0, $this->calls, 'plano sem IA: nenhuma chamada');
        $this->assertSame(0, AiUsageLog::query()->count());
    }

    public function test_comandos_simples_nao_gastam_ia(): void
    {
        [$a] = $this->client(true);
        foreach (['100 almoço', 'recebi 3500 de um cliente', 'qual meu saldo?', 'quanto gastei este mês?', 'pendentes', 'relatório', 'ajuda', 'desfazer'] as $m) {
            $this->send($m);
        }
        $this->assertCount(0, $this->calls);
        $this->assertSame(0, (int) UsageCounter::current($a->id)->ai_calls);
    }

    // ============================================================ despesa nova × pagar conta existente

    public function test_diferencia_despesa_nova_de_pagamento_de_conta_existente(): void
    {
        [$a, , [$loja]] = $this->client(true);
        $this->inAccount($a, function () use ($loja) {
            $f = app(FinanceService::class);
            $f->create($loja, ['tipo' => 'despesa', 'desc' => 'Conta de luz', 'valor_cents' => 23000, 'data' => '2026-12-10']);
            $f->create($loja, ['tipo' => 'despesa', 'desc' => 'Financiamento do carro', 'valor_cents' => 90000, 'data' => '2026-12-15']);
        });
        // gasto novo citando "carro": NÃO marca o financiamento como pago
        $this->interpret['abasteci'] = ['intent' => 'despesa', 'amount' => 120, 'paid' => true, 'description' => 'Abastecimento do carro', 'category' => 'Combustível'];
        $this->send('abasteci o carro, paguei cento e vinte no pix');
        $this->assertFalse((bool) Entry::withoutGlobalScopes()->where('description', 'Financiamento do carro')->value('paid'));
        $this->assertSame(12000, Entry::withoutGlobalScopes()->where('description', 'Abastecimento do carro')->value('amount_cents'));

        // pagar conta existente: marca a conta de luz (com confirmação, porque veio da IA)
        $this->interpret['conta de luz'] = ['intent' => 'pagar', 'description' => 'Conta de luz', 'paid' => true];
        $this->send('acabei de pagar aquela conta de luz que tava em aberto');
        $this->assertStringContainsString('Marcar como paga: Conta de luz', $this->reply_());
        $this->send('sim');
        $this->assertTrue((bool) Entry::withoutGlobalScopes()->where('description', 'Conta de luz')->value('paid'));
        $this->assertSame(3, $this->entries()->count(), 'nenhum lançamento novo para a conta paga');
    }

    // ============================================================ contexto e conversa

    public function test_pergunta_complementar_usa_o_contexto_sem_gastar_ia(): void
    {
        [$a, , [$loja]] = $this->client(true);
        $this->inAccount($a, function () use ($loja) {
            $f = app(FinanceService::class);
            $f->create($loja, ['tipo' => 'despesa', 'desc' => 'Posto', 'valor_cents' => 30000, 'data' => '2026-12-01', 'pago' => true, 'cat' => 'Combustível']);
            $f->create($loja, ['tipo' => 'despesa', 'desc' => 'Posto', 'valor_cents' => 45000, 'data' => '2026-11-10', 'pago' => true, 'cat' => 'Combustível']);
            $f->create($loja, ['tipo' => 'despesa', 'desc' => 'Mercado', 'valor_cents' => 20000, 'data' => '2026-11-12', 'pago' => true, 'cat' => 'Alimentação']);
        });
        $this->send('quanto gastei de combustível este mês?');
        $this->assertStringContainsString('R$ 300,00', $this->reply_());
        $this->send('e no mês passado?');
        $this->assertStringContainsString('R$ 450,00', $this->reply_());
        $this->assertStringContainsString('Combustível', $this->reply_());
        $this->assertStringNotContainsString('R$ 650,00', $this->reply_());
        $this->assertCount(0, $this->calls);
    }

    public function test_conversa_natural_com_dados_reais_e_resposta_com_numero_inventado_descartada(): void
    {
        [$a, , [$loja]] = $this->client(true);
        $this->inAccount($a, function () use ($loja) {
            $f = app(FinanceService::class);
            $f->create($loja, ['tipo' => 'despesa', 'desc' => 'Notebook Dell Inspiron', 'valor_cents' => 300000, 'data' => '2026-11-05', 'pago' => true, 'cat' => 'Compras']);
            $f->create($loja, ['tipo' => 'despesa', 'desc' => 'Posto', 'valor_cents' => 70000, 'data' => '2026-11-10', 'pago' => true, 'cat' => 'Combustível']);
            $f->create($loja, ['tipo' => 'receita', 'desc' => 'Vendas', 'valor_cents' => 500000, 'data' => '2026-11-01', 'cat' => 'Vendas']);
        });
        $this->interpret['gastando demais'] = ['intent' => 'conversa'];
        $this->composeText = 'Em novembro de 2026 as despesas foram de R$ 3.700,00 e a maior parte foi em Compras. Vale definir uma meta mensal.';
        $this->send('Será que estou gastando demais? O que você me recomenda fazer?');
        $r = $this->reply_();
        $this->assertStringContainsString('💬', $r);
        $this->assertStringContainsString('R$ 3.700,00', $r);
        $this->assertCount(2, $this->calls);   // interpretar + conversa
        $sent = $this->calls[1]['raw'];
        $this->assertStringContainsString('R$ 3.000,00', $sent, 'a IA recebe os totais calculados pelo sistema');
        $this->assertStringNotContainsString('Notebook', $sent, 'nada de descrições de lançamentos');
        $this->assertStringNotContainsString('Loja Centro', $sent, 'nem o nome da entidade');

        // resposta com valor que não está nos dados → descartada; vale a orientação calculada pelo sistema
        $this->composeText = 'Corte R$ 1.234,56 por mês e você economiza garantido.';
        $this->send('Será que estou gastando demais esse mês?');
        $this->assertStringNotContainsString('1.234,56', $this->reply_());
        $this->assertStringContainsString('Onde economizar', $this->reply_());
        $this->assertSame(2, AiUsageLog::query()->where('feature', 'conversa')->where('account_id', $a->id)->count());
    }

    public function test_esclarecimento_e_valor_perguntado_quando_falta(): void
    {
        [$a, , [$loja, $filial]] = $this->client(true, ['Loja Centro', 'Filial Bairro']);
        // valor ausente: pergunta e continua com a resposta (por extenso)
        $this->interpret['dentista'] = ['intent' => 'despesa', 'amount' => null, 'paid' => true, 'description' => 'Dentista', 'category' => 'Saúde', 'company' => 'Loja Centro'];
        $this->send('fui ao dentista hoje e já paguei, registra pra mim');
        $this->assertStringContainsString('Qual foi o valor de "Dentista"', $this->reply_());
        $this->send('trezentos e cinquenta');
        $this->assertStringContainsString('Confirma? Despesa paga de R$ 350,00 — Dentista', $this->reply_());
        $this->send('sim');
        $this->assertSame([35000, $loja->id], [$this->entries()->last()->amount_cents, $this->entries()->last()->company_id]);

        // dúvida sobre a entidade: a IA pede esclarecimento; a resposta completa a pergunta
        $this->interpret['como vai o caixa'] = ['intent' => 'conversa', 'ambiguous' => true, 'clarify' => 'Você quer saber da Loja Centro ou da Filial Bairro?'];
        $this->send('como vai o caixa?');
        $this->assertStringContainsString('🤔 Você quer saber da Loja Centro ou da Filial Bairro?', $this->reply_());
        $this->interpret['filial'] = ['intent' => 'conversa', 'company' => 'Filial Bairro'];
        $this->composeText = 'A Filial Bairro ainda não tem lançamentos suficientes para uma análise.';
        $this->send('da filial');
        $this->assertStringContainsString('Filial Bairro', $this->reply_());
    }

    // ============================================================ reserva, isolamento, segurança

    public function test_fornecedor_reserva_assume_no_fluxo_real(): void
    {
        [$a] = $this->client(true);
        AiProvider::query()->create(['code' => 'openai', 'enabled' => true, 'api_key' => 'sk-TESTE-reserva-123456789', 'model' => 'gpt-4.1-mini']);
        PlatformSetting::put(AiGateway::SECONDARY, 'openai');
        $this->groqDown = true;
        $this->interpret['farmácia'] = ['intent' => 'despesa', 'amount' => 59.9, 'paid' => true, 'description' => 'Farmácia', 'category' => 'Saúde'];
        $this->send('passei na farmácia e deixei cinquenta e nove e noventa lá');
        $this->assertSame(5990, $this->entries()->sole()->amount_cents);
        $this->assertSame(['groq' => 'limite', 'openai' => 'ok'], AiUsageLog::query()->pluck('status', 'provider')->all());
        $this->assertTrue((bool) AiUsageLog::query()->where('provider', 'openai')->value('fallback'));
    }

    public function test_funcionario_restrito_a_ia_so_recebe_as_empresas_autorizadas(): void
    {
        [$a, $u, [$loja, $filial]] = $this->client(true, ['Loja Centro', 'Filial Bairro']);
        $emp = '5511912345678';
        $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Carlos', 'phone' => $emp, 'phone_hash' => WhatsappContact::hashPhone($emp),
            'phone_last4' => '5678', 'can_write' => true, 'active' => true, 'verified_at' => now(), 'company_ids' => [$filial->id]]));
        // IA tenta apontar para a empresa não autorizada: o sistema ignora
        $this->interpret['uber'] = ['intent' => 'despesa', 'amount' => 42, 'paid' => true, 'description' => 'Uber', 'category' => 'Transporte', 'company' => 'Loja Centro'];
        $this->send('peguei um uber de quarenta e dois reais pra visitar cliente', $emp);
        $this->assertStringNotContainsString('Loja Centro', $this->calls[0]['raw'], 'empresa não autorizada nem é enviada à IA');
        $e = $this->entries()->sole();
        $this->assertSame($filial->id, $e->company_id);
        // histórico enviado à IA: só as mensagens do cliente e um resumo neutro — nunca o texto das respostas
        $this->interpret['táxi'] = ['intent' => 'despesa', 'amount' => 30, 'paid' => true, 'description' => 'Táxi', 'category' => 'Transporte'];
        $this->send('e um táxi de trinta reais na volta', $emp);
        $last = collect(end($this->calls)['body']['messages'])->pluck('content')->implode("\n");
        $this->assertStringContainsString('Histórico recente', $last);
        $this->assertStringNotContainsString('Despesa registrada', $last);
        $this->assertStringNotContainsString('Filial Bairro (B)', substr($last, strpos($last, 'Histórico')));
        // contexto é por número: o dono não herda a conversa do funcionário
        $this->send('e no mês passado?');
        $this->assertStringNotContainsString('Uber', $this->reply_());
    }

    public function test_simulador_do_painel_aciona_a_ia_e_nao_grava_nada(): void
    {
        [$a] = $this->client(true);
        $owner = User::query()->create(['name' => 'Dono', 'email' => 'dono@t.local', 'password' => 'Senha@Forte123', 'is_platform_admin' => true]);
        $this->interpret['abasteci'] = ['intent' => 'despesa', 'amount' => 120, 'paid' => true, 'description' => 'Abastecimento do carro', 'category' => 'Combustível', 'payment_method' => 'Pix'];
        $this->actingAs($owner)->post('/admin/ia/simular', ['account_id' => $a->id, 'texto' => 'Hoje abasteci meu carro e paguei cento e vinte reais no Pix. Registre esse gasto.'])
            ->assertRedirect();
        $sim = session('sim');
        $this->assertTrue($sim['ia']);
        $this->assertSame('ia', $sim['motivo']);
        $this->assertSame(1, $sim['lancamentos']);
        $this->assertStringContainsString('Despesa registrada', $sim['resposta']);
        $this->assertSame(0, $this->entries()->count(), 'simulação não grava lançamentos');
        $this->assertSame(0, (int) UsageCounter::current($a->id)->ai_calls, 'nem consumo do cliente');
        $this->assertSame('simulador', AiUsageLog::query()->sole()->feature);
        $this->actingAs($owner)->get('/admin/ia')->assertOk()->assertSee('Simulador do assistente')->assertSee('acionada');
        $this->assertTrue(AuditLogger::verify()['ok']);
    }
}
