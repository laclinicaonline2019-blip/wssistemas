<?php

namespace Tests\Feature;

use App\Core\Audit\AuditLogger;
use App\Models\AiProvider;
use App\Models\Budget;
use App\Models\Entry;
use App\Models\EntryPayment;
use App\Models\FinancialGoal;
use App\Models\NotificationLog;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\WhatsappContact;
use App\Services\Ai\AiGateway;
use App\Services\Assistant\MessageInterpreter;
use App\Services\FinanceService;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\Carbon;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 1.1.13 — correções da homologação, pelo fluxo real (webhook assinado → regras → [IA simulada na camada HTTP] → assistente):
 * 1) contas a pagar ("ainda não paguei", "vence", "conta a pagar"…) ficam EM ABERTO — mesmo que a IA diga "paga";
 * 2) continuidade ("E qto sobrou agora?" = saldo, não receitas) sem o contexto atropelar uma intenção nova e clara;
 * 3) alerta imediato ao criar/alterar um orçamento já comprometido, sem repetir o mesmo nível nos lançamentos;
 * 4) regressão das funcionalidades aprovadas.
 */
class CorrecoesHomologacao1113Test extends TestCase
{
    private const PHONE = '5582987882398';

    /** respostas da IA simulada por trecho da mensagem */
    private array $aiAnswers = [];

    private int $aiCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.whatsapp.app_secret' => 'segredo-de-teste', 'services.anthropic.key' => '', 'wsf.ai.mode' => 'off']);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
    }

    private function client(array $companies = ['Pessoal']): array
    {
        Plan::query()->where('code', 'basico')->update(['features' => json_encode(['whatsapp' => true])]);
        [$a, $u, $list] = $this->makeClient('profissional', $companies);
        $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Dono', 'phone' => self::PHONE, 'phone_hash' => WhatsappContact::hashPhone(self::PHONE),
            'phone_last4' => '2398', 'user_id' => $u->id, 'can_write' => true, 'active' => true, 'verified_at' => now()]));

        return [$a, $u, $list];
    }

    /** IA ligada (Groq simulado só no HTTP): devolve o JSON configurado para o trecho, senão "desconhecido". */
    private function withAi(): void
    {
        AiGateway::resetCache();
        config(['wsf.ai.mode' => 'auto']);
        AiProvider::query()->create(['code' => 'groq', 'enabled' => true, 'api_key' => 'gsk_TESTE_1113_1234567890', 'model' => 'openai/gpt-oss-20b', 'price_in_usd' => 0.075, 'price_out_usd' => 0.30]);
        PlatformSetting::put(AiGateway::ON, true);
        PlatformSetting::put(AiGateway::PRIMARY, 'groq');
        Http::fake(function (HttpRequest $req) {
            $this->aiCalls++;
            $body = json_decode($req->body(), true);
            $user = (string) collect($body['messages'] ?? [])->last()['content'];
            $msg = mb_strtolower(str_contains($user, 'Mensagem: ') ? substr($user, strrpos($user, 'Mensagem: ') + 10) : $user);
            $json = ['intent' => 'desconhecido'];
            foreach ($this->aiAnswers as $needle => $answer) {
                if (str_contains($msg, mb_strtolower($needle))) {
                    $json = $answer;
                    break;
                }
            }
            $json += ['amount' => null, 'date' => null, 'paid' => false, 'description' => '', 'company' => null, 'installments' => null, 'recurring' => false, 'category' => null,
                'period' => null, 'ambiguous' => false, 'payment_method' => null, 'cost_center' => null, 'months' => null, 'clarify' => null];

            return Http::response(['choices' => [['message' => ['content' => json_encode($json)], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 80]]);
        });
    }

    private function send(string $text)
    {
        $m = ['id' => 'wamid.'.uniqid('', true), 'from' => self::PHONE, 'type' => 'text', 'text' => ['body' => $text]];
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [$m]]]]]]]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'segredo-de-teste')], $body);
    }

    private function ask(string $text): string
    {
        $this->send($text)->assertOk();

        return end(WhatsAppClient::$sent)['body'] ?? '';
    }

    /** responde SIM se o assistente pediu confirmação */
    private function askConfirm(string $text): string
    {
        $r = $this->ask($text);

        return str_contains($r, 'SIM') ? $this->ask('sim') : $r;
    }

    private function live(): int
    {
        return Entry::withoutGlobalScopes()->whereNull('deleted_at')->count();
    }

    private function lancar($account, $company, array $rows): void
    {
        $this->inAccount($account, function () use ($company, $rows) {
            $f = app(FinanceService::class);
            foreach ($rows as [$date, $desc, $cents, $cat, $tipo, $pago]) {
                $f->create($company, ['tipo' => $tipo, 'desc' => $desc, 'valor_cents' => $cents, 'cat' => $cat, 'data' => $date, 'pago' => $pago, 'source' => 'web', 'regras' => ['requires_approval' => false, 'limit' => null, 'cost_center_ids' => null, 'responsible' => null]]);
            }
        });
    }

    // ============================================================ 1. contas a pagar

    public function test_mensagens_da_homologacao_criam_contas_a_pagar_em_aberto(): void
    {
        [$a, , [$c]] = $this->client();
        $cases = [
            ['Minha conta de energia de outubro foi de 250 reais, venceu dia 15 de outubro e ainda não paguei.', 25000, '2026-10-15', '2026-10'],
            ['Conta a pagar de energia elétrica de outubro, 250 reais, vencimento 15/10/2026.', 25000, '2026-10-15', '2026-10'],
            ['Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026.', 18000, '2026-12-15', '2026-12'],
        ];
        foreach ($cases as $i => [$msg, $cents, $due, $comp]) {
            $r = $this->ask($msg);
            // a 2ª mensagem descreve a MESMA conta da 1ª (energia de outubro, R$ 250, vence 15/10): pede confirmação
            $this->assertSame($i === 1, str_contains($r, 'Parece repetido'), $msg);
            if (str_contains($r, 'SIM')) {
                $r = $this->ask('sim');   // a homologação lança as três; o cliente pode responder NÃO
            }
            $this->assertStringContainsString('Conta a pagar registrada', $r, $msg);
            $this->assertSame($due < '2026-12-10', str_contains($r, 'vencida há'), $msg);
            $this->assertStringNotContainsString('Despesa registrada', $r, $msg);
            $e = Entry::withoutGlobalScopes()->latest('id')->first();
            $this->assertFalse((bool) $e->paid, $msg);
            $this->assertNull($e->paid_at, $msg);
            $this->assertSame([$cents, $due, $comp], [$e->amount_cents, $e->due_date->toDateString(), $e->competence], $msg);
            $this->assertSame($i + 1, $this->live());
        }
        // a de outubro já venceu: o aviso diz que continua em aberto
        $r = $this->ask('Oq tô devendo?');
        $this->assertStringContainsString('venceu 15/10/2026', $r);
        $this->assertStringContainsString('Internet — R$ 180,00 (vence 15/12)', $r);
        $this->assertSame(0, Entry::withoutGlobalScopes()->where('paid', true)->count(), 'nenhuma conta foi marcada como paga');
    }

    public function test_expressoes_de_conta_em_aberto_e_de_pagamento_feito(): void
    {
        $i = app(MessageInterpreter::class);
        $open = [
            'energia 250 ainda não paguei', 'tenho que pagar a internet 180', 'tenho pra pagar 300 do cartão', 'estou devendo 400 do aluguel',
            'a conta de água de 90 ficou em aberto', 'conta atrasada de luz 250', 'internet 120 vence amanhã', 'vou pagar o condomínio 500 dia 20',
            'conta a pagar de gás 110', 'não paguei a energia de 250', 'aluguel 1500 a pagar dia 5', 'luz de 200 venceu ontem',
            'to devendo 150 pro dentista', 'preciso pagar 80 da academia', 'boleto de 300 pendente',
        ];
        foreach ($open as $msg) {
            $p = $i->interpret($msg);
            $this->assertSame('despesa', $p['intent'], $msg);
            $this->assertFalse($p['paid'], $msg.' → não pode ficar paga');
            $this->assertTrue($p['unpaid'], $msg);
        }
        $paid = ['paguei 250 da conta atrasada de outubro' => null, 'gastei 50 no mercado' => 'despesa', 'paguei 120 de internet' => null, 'já paguei a luz de 200' => null, 'acabei de pagar 90 da água' => null];
        foreach ($paid as $msg => $intent) {
            $p = $i->interpret($msg);
            $this->assertFalse($p['unpaid'] ?? false, $msg);
            if ($intent) {
                $this->assertSame($intent, $p['intent'], $msg);
            }
            if ($p['intent'] === 'despesa') {
                $this->assertTrue($p['paid'], $msg.' → paga');
            }
        }
    }

    public function test_ia_dizendo_paga_nao_atropela_conta_em_aberto(): void
    {
        [$a, , [$c]] = $this->client();
        $this->withAi();
        // a IA simulada erra de propósito: diz que foi pago / que é um pagamento de conta existente
        $this->aiAnswers = [
            'ainda não paguei' => ['intent' => 'despesa', 'amount' => 250, 'paid' => true, 'description' => 'Energia', 'date' => '2026-10-15'],
            'tenho uma conta' => ['intent' => 'pagar', 'amount' => 180, 'paid' => true, 'description' => 'Internet', 'date' => '2026-12-15'],
        ];
        $this->askConfirm('Minha conta de energia de outubro foi de 250 reais, venceu dia 15 de outubro e ainda não paguei.');
        $this->askConfirm('Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026.');
        $this->assertSame(2, $this->live());
        $this->assertSame(0, Entry::withoutGlobalScopes()->where('paid', true)->count(), 'a IA não pode marcar como paga o que o cliente disse que não pagou');
        $this->assertSame(['2026-10-15', '2026-12-15'], Entry::withoutGlobalScopes()->orderBy('due_date')->get()->map(fn ($e) => $e->due_date->toDateString())->all());
    }

    public function test_conta_atrasada_continua_em_aberto_e_pagamentos(): void
    {
        [$a, , [$c]] = $this->client();
        $this->travelTo(Carbon::parse('2026-10-20 09:00'));
        $this->askConfirm('Minha conta de energia de outubro foi de 250 reais, venceu dia 15 de outubro e ainda não paguei.');
        $this->travelTo(Carbon::parse('2026-11-20 09:00'));
        $this->askConfirm('Conta a pagar de energia de novembro, 280 reais, vencimento 15/11/2026.');
        $this->askConfirm('Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026.');

        $this->travelTo(Carbon::parse('2026-12-10 09:00'));   // dois meses depois: tudo continua em aberto, sem cópias
        $this->assertSame(3, $this->live());
        $r = $this->ask('Oq tô devendo?');
        $this->assertStringContainsString('R$ 530,00', $r, 'outubro 250 + novembro 280');
        $this->assertStringContainsString('Outubro', $r);

        // pagar a conta antiga só quita outubro
        $r = $this->ask('Paguei a energia de outubro');
        $this->assertStringContainsString('Marquei como paga', $r);
        $this->assertTrue((bool) Entry::withoutGlobalScopes()->where('competence', '2026-10')->value('paid'));
        $this->assertFalse((bool) Entry::withoutGlobalScopes()->where('competence', '2026-11')->value('paid'));
        // parcial
        $this->assertStringContainsString('Pagamento parcial', $this->ask('paguei 100 da energia de novembro'));
        $this->assertStringContainsString('continua em aberto R$ 180,00', $this->ask('1'));
        $this->assertSame(28000, (int) Entry::withoutGlobalScopes()->where('competence', '2026-11')->sum('amount_cents'), 'parte paga + saldo = valor devido');
        // juros
        $this->assertStringContainsString('juros/multa', $this->ask('paguei 190 da internet'));
        $this->assertSame(1000, (int) EntryPayment::withoutGlobalScopes()->sum('interest_cents'));
        // duplicidade: a mesma conta mandada de novo pede confirmação, não cria sozinha
        $before = $this->live();
        $r = $this->ask('Conta a pagar de energia elétrica de dezembro, 300 reais, vencimento 15/12/2026.');
        $this->ask(str_contains($r, 'SIM') ? 'sim' : 'ok');
        $r = $this->ask('Conta a pagar de energia elétrica de dezembro, 300 reais, vencimento 15/12/2026.');
        $this->assertStringContainsString('Parece repetido', $r);
        $this->ask('não');
        $this->assertSame($before + 1, $this->live(), 'repetida não foi lançada');
        $this->assertTrue(AuditLogger::verify()['ok']);
    }

    public function test_desconto_em_conta_atrasada(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-11-15', 'Internet', 12000, 'Contas da casa', 'despesa', false]]);
        $this->ask('paguei 110 da internet');
        $this->assertStringContainsString('desconto de R$ 10,00', $this->ask('2'));
        $this->assertSame(1000, (int) EntryPayment::withoutGlobalScopes()->sum('discount_cents'));
        $this->assertSame(1, $this->live());
    }

    public function test_saldo_realizado_e_previsto_separados(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-01', 'Salário', 400000, 'Salário', 'receita', true], ['2026-12-02', 'Aluguel', 150000, 'Moradia', 'despesa', true],
            ['2026-12-03', 'Mercado', 51500, 'Alimentação', 'despesa', true], ['2026-12-20', 'Internet', 18000, 'Contas da casa', 'despesa', false]]);
        $r = $this->ask('qual meu saldo?');
        $this->assertStringContainsString('Saldo: R$ 1.985,00', $r, 'realizado: só o que entrou e saiu de verdade');
        $this->assertStringContainsString('Sobra prevista: R$ 1.805,00', $r, 'previsto: desconta a conta a pagar de 180');
    }

    // ============================================================ 2. continuidade

    public function test_continuidade_qto_sobrou_agora_e_saldo(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-11-05', 'Salário', 350000, 'Salário', 'receita', true], ['2026-11-06', 'Aluguel', 150000, 'Moradia', 'despesa', true],
            ['2026-12-01', 'Salário', 400000, 'Salário', 'receita', true], ['2026-12-02', 'Aluguel', 150000, 'Moradia', 'despesa', true],
            ['2026-12-03', 'Mercado', 51500, 'Alimentação', 'despesa', true], ['2026-12-09', 'Lanche', 3000, 'Alimentação', 'despesa', true]]);
        $live = $this->live();

        $this->assertStringContainsString('R$ 4.000,00', $this->ask('qto entrou esse mês?'));
        $r = $this->ask('E qto sobrou agora?');
        $this->assertStringContainsString('Saldo: R$ 1.955,00', $r, '4.000 − 1.500 − 515 − 30');
        $this->assertStringNotContainsString('Receitas', $r);
        $this->assertStringContainsString('Saldo: R$ 1.955,00', $this->ask('Qto sobrou?'));
        $this->assertStringContainsString('Saldo: R$ 1.955,00', $this->ask('E agora?'));
        $this->assertStringContainsString('Saldo: R$ 1.955,00', $this->ask('Qto tenho?'));
        $this->assertStringContainsString('R$ 30,00', $this->ask('Qto gastei ontem?'));
        $this->assertStringContainsString('R$ 1.500,00 no mês passado', $this->ask('E mês passado?'));
        $this->assertStringContainsString('Disponível para gastar', $this->ask('Qto ainda posso gastar?'));
        $r = $this->ask('Se eu economizar 200, quanto sobra?');
        $this->assertStringContainsString('R$', $r);
        $this->assertStringNotContainsString('registrada', $r);

        // intenção nova e clara não é atropelada pelo contexto
        $this->assertStringContainsString('Despesa registrada', $this->ask('gastei 40 de uber'));
        $this->assertSame($live + 1, $this->live(), 'perguntas não viram lançamentos');
    }

    // ============================================================ 3. alerta imediato de orçamento

    public function test_alerta_imediato_ao_definir_limite_ja_comprometido(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-02', 'Cinema', 30000, 'Lazer', 'despesa', true], ['2026-12-05', 'Show', 40000, 'Lazer', 'despesa', true]]);
        $this->ask('Quero gastar no máximo 800 reais com lazer por mês');
        $r = $this->ask('sim');
        $this->assertStringContainsString('Limite salvo', $r);
        $this->assertStringContainsString('87,5%', $r, 'R$ 700 de R$ 800 já gastos');
        $this->assertStringContainsString('Atenção', $r);
        $this->assertSame(1, NotificationLog::withoutGlobalScopes()->where('dedupe_key', 'like', 'orc:%:2026-12:80')->count());

        // o próximo lançamento não repete o nível 80 — mas avisa quando estoura
        $this->assertStringNotContainsString('Meta mensal de Lazer', $this->ask('bar 50'));
        $r = $this->ask('festa 100');   // 850 > 800
        $this->assertStringContainsString('estourada', $r);
        $this->assertStringContainsString('registrado normalmente', $r);
        $this->assertSame(4, $this->live());

        // limite já ultrapassado ao alterar: avisa na hora
        $this->ask('Muda meu limite de lazer para 600 reais');
        $r = $this->ask('sim');
        $this->assertStringContainsString('ultrapassado', $r);

        // limite com folga: sem aviso
        $this->ask('Quero gastar no máximo 300 reais com transporte por mês');
        $this->assertStringNotContainsString('Atenção', $this->ask('sim'));
    }

    public function test_alerta_imediato_pelo_painel(): void
    {
        [$a, $u, [$c]] = $this->client();
        $cat = $this->inAccount($a, fn () => $c->categories('despesa')[0]);
        $this->lancar($a, $c, [['2026-12-02', 'Gasto', 70000, $cat, 'despesa', true]]);
        $this->actingAs($u)->from('/app/planejamento')->post(route('planning.budget', $c), ['categoria' => $cat, 'valor' => '800', 'quando' => 'sempre', 'avisos' => 1])
            ->assertRedirect();
        $this->assertStringContainsString('87,5%', (string) session('ok').(string) session('error'));
        $this->assertSame(1, Budget::withoutGlobalScopes()->count());
        $this->assertSame(1, NotificationLog::withoutGlobalScopes()->count());
    }

    // ============================================================ 4. regressão do que foi aprovado

    public function test_regressao_funcionalidades_aprovadas(): void
    {
        [$a, , [$c]] = $this->client();
        $this->assertStringContainsString('Receita registrada', $this->askConfirm('recebi 4 mil de salário'));
        $this->assertStringContainsString('Despesa registrada', $this->askConfirm('gastei 50 conto no mercado'));
        $this->assertStringContainsString('Despesa registrada', $this->askConfirm('uber 25'));
        $this->assertStringContainsString('R$ 4.000,00', $this->ask('qto entrou?'));
        $r = $this->ask('quais minhas despesas?');
        $this->assertStringContainsString('Mercado', $r);
        $this->assertStringContainsString('Uber', $r);
        $this->assertStringContainsString('Saldo: R$ 3.925,00', $this->ask('qual meu saldo?'));
        // correção sem duplicar
        $live = $this->live();
        $this->askConfirm('corrigir para 30');
        $this->assertSame($live, $this->live());
        // limite por categoria, geral recorrente, consultas
        $this->askConfirm('Quero gastar no máximo 300 reais com lazer este mês');
        $this->askConfirm('Quero gastar no máximo 3 mil por mês');
        $this->assertSame(2, Budget::withoutGlobalScopes()->count());
        $this->assertStringContainsString('83% usada', $this->ask('cinema 250'));
        $this->assertStringContainsString('Limite de Lazer', $this->ask('quanto ainda posso gastar com lazer?'));
        $this->assertStringContainsString('Disponível para gastar', $this->ask('quanto ainda posso gastar?'));
        // metas: guardar não cria receita nem despesa
        $this->askConfirm('Quero juntar 10 mil até dezembro de 2027 para viajar');
        $live = $this->live();
        $this->assertStringContainsString('Guardado: R$ 500,00', $this->ask('guardei 500 para viajar'));
        $this->assertSame($live, $this->live());
        $this->assertSame(1, FinancialGoal::withoutGlobalScopes()->count());
        $this->assertTrue(AuditLogger::verify()['ok']);
    }
}
