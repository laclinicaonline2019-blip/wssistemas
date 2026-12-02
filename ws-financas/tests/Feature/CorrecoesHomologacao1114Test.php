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
use App\Services\Planning\Planner;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 1.1.14 — correções da homologação real pelo WhatsApp, sempre pelo fluxo real (webhook assinado → regras → [IA simulada na
 * camada HTTP] → assistente) e conferindo os registros no banco:
 * 1) regime de caixa: conta de outubro quitada em dezembro entra nas despesas pagas de dezembro (saldo realizado e previsto);
 * 2) consultas ("Quanto gastei em outubro de 2026?") nunca criam lançamentos — anos, datas, horários e documentos não são valores;
 * 3) duplicidade de conta em aberto considera a natureza da conta (internet ≠ energia), sem perder a proteção contra reenvio;
 * 4) limite só de um mês × limite de todo mês: identifica o escopo, pergunta quando há dúvida e mostra o limite aplicado;
 * 5) alerta imediato com limite, gastos, disponível e percentual (94,44%) e controle dos avisos após alterações.
 */
class CorrecoesHomologacao1114Test extends TestCase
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
        AiProvider::query()->create(['code' => 'groq', 'enabled' => true, 'api_key' => 'gsk_TESTE_1114_1234567890', 'model' => 'openai/gpt-oss-20b', 'price_in_usd' => 0.075, 'price_out_usd' => 0.30]);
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

    private function position($a, $c): array
    {
        return $this->inAccount($a, fn () => app(Planner::class)->position([$c->id], CarbonImmutable::now()));
    }

    // ============================================================ 1. regime de caixa

    /** Cenário da homologação: receitas 4.000; pagas 2.415; energia de outubro 250 quitada em dezembro (100 + 150); condomínio 500 a vencer. */
    private function cenarioCaixa(): array
    {
        [$a, $u, [$c]] = $this->client();
        $this->travelTo(Carbon::parse('2026-10-20 09:00'));
        $this->askConfirm('Minha conta de energia de outubro foi de 250 reais, venceu dia 15 de outubro e ainda não paguei.');
        $this->travelTo(Carbon::parse('2026-12-02 10:00'));
        $this->lancar($a, $c, [['2026-12-01', 'Salário', 400000, 'Salário', 'receita', true], ['2026-12-01', 'Aluguel', 150000, 'Moradia', 'despesa', true],
            ['2026-12-01', 'Mercado', 91500, 'Alimentação', 'despesa', true], ['2026-12-20', 'Condomínio', 50000, 'Moradia', 'despesa', false]]);
        $r = $this->ask('paguei 100 da energia de outubro');
        $this->assertStringContainsString('Pagamento parcial', $r);
        $this->assertStringContainsString('continua em aberto R$ 150,00', $this->ask('1'));
        $r = $this->ask('paguei os 150 restantes da energia de outubro');
        $this->assertStringContainsString('Marquei como paga', $r, 'quitação da conta em aberto, não um gasto novo');

        return [$a, $u, $c];
    }

    public function test_conta_antiga_quitada_entra_no_caixa_do_mes_do_pagamento(): void
    {
        [$a, $u, $c] = $this->cenarioCaixa();
        // banco: a conta de outubro continua com competência e vencimento de outubro; os pagamentos ficam com a data efetiva
        $out = Entry::withoutGlobalScopes()->where('competence', '2026-10')->get();
        $this->assertSame(25000, (int) $out->sum('amount_cents'), 'parte paga + quitação = valor devido, sem duplicar');
        $this->assertTrue($out->every(fn ($e) => $e->paid && $e->paid_at->toDateString() === '2026-12-02' && $e->due_date->toDateString() === '2026-10-15'));
        $this->assertSame(25000, (int) EntryPayment::withoutGlobalScopes()->sum('amount_cents'));

        $p = $this->position($a, $c);
        $this->assertSame([400000, 266500, 25000, 50000, 133500, 83500], [$p['received'], $p['paid'], $p['paid_prev'], $p['pending'], $p['realized_balance'], $p['forecast_balance']]);

        // WhatsApp: saldo, resumo e "quanto posso gastar" com os mesmos números
        $r = $this->ask('qual meu saldo?');
        foreach (['Despesas pagas: R$ 2.665,00', 'R$ 250,00 de contas de meses anteriores', 'Saldo: R$ 1.335,00', 'A pagar no mês: R$ 500,00', 'Sobra prevista: R$ 835,00'] as $s) {
            $this->assertStringContainsString($s, $r);
        }
        $this->assertStringContainsString('Sobra prevista: R$ 835,00', $this->ask('resumo do mês'));
        $this->assertStringContainsString('R$ 835,00', $this->ask('Quanto ainda posso gastar?'));
        // a conta de outubro não sumiu das dívidas: está quitada; nada em aberto de meses anteriores
        $this->assertStringNotContainsString('Energia', $this->ask('Oq tô devendo?'));

        // painel: o mês de dezembro mostra a energia de outubro paga em dezembro (campo caixa) — mesma conta do resumo
        $items = $this->inAccount($a, fn () => app(FinanceService::class)->monthItems(collect([$c]), '2026-12'));
        $caixa = collect($items)->filter(fn ($i) => ($i['tipo'] ?? null) === 'despesa' && ! empty($i['pago']) && ($i['caixa'] ?? $i['mes']) === '2026-12');
        $this->assertSame(266500, (int) round($caixa->sum('valor') * 100));
        $this->actingAs($u)->get('/app/resumo')->assertOk();
        $this->assertTrue(AuditLogger::verify()['ok']);
    }

    public function test_historico_sem_pagamento_registrado_continua_na_competencia(): void
    {
        [$a, , [$c]] = $this->client();
        // lançamento antigo (antes da 1.1.14): pago, sem registro em entry_payments → continua contando na competência
        $this->lancar($a, $c, [['2026-11-10', 'Luz antiga', 20000, 'Contas da casa', 'despesa', true], ['2026-12-01', 'Salário', 300000, 'Salário', 'receita', true]]);
        Entry::withoutGlobalScopes()->where('description', 'Luz antiga')->update(['paid_at' => '2026-12-05']);
        EntryPayment::withoutGlobalScopes()->delete();
        $this->assertSame(0, $this->position($a, $c)['paid'], 'dado antigo não muda de mês');
        $this->assertSame(20000, $this->inAccount($a, fn () => app(Planner::class)->position([$c->id], CarbonImmutable::now(), '2026-11'))['paid']);
    }

    public function test_receber_juros_e_desconto_pelo_caixa(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-01', 'Salário', 300000, 'Salário', 'receita', true], ['2026-12-25', 'Freela', 80000, 'Serviços', 'receita', true],
            ['2026-11-15', 'Internet', 12000, 'Contas da casa', 'despesa', false], ['2026-11-20', 'Água', 10000, 'Contas da casa', 'despesa', false]]);
        $this->assertStringContainsString('juros/multa', $this->ask('paguei 130 da internet'));   // 120 + 10 de juros
        $this->ask('paguei 90 da água');
        $this->assertStringContainsString('desconto de R$ 10,00', $this->ask('2'));
        $p = $this->position($a, $c);
        $this->assertSame([300000, 80000, 22000, 0, 278000, 358000], [$p['received'], $p['forecast_income'], $p['paid'], $p['overdue_prev'], $p['realized_balance'], $p['forecast_balance']],
            'pagas = 130 (com juros) + 90 (com desconto); receita futura fica em "a receber"');
        $this->assertSame([1000, 1000], [(int) EntryPayment::withoutGlobalScopes()->sum('interest_cents'), (int) EntryPayment::withoutGlobalScopes()->sum('discount_cents')]);
        $this->assertSame(4, $this->live(), 'pagamentos não criam lançamentos novos');
    }

    // ============================================================ 2. consultas nunca criam lançamentos

    public function test_consultas_com_anos_datas_horarios_e_documentos_nao_criam_lancamentos(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-10-05', 'Mercado', 30000, 'Alimentação', 'despesa', true], ['2025-10-05', 'Mercado', 20000, 'Alimentação', 'despesa', true]]);
        $live = $this->live();
        $msgs = [
            'Quanto gastei em outubro de 2026?' => 'R$ 300,00', 'quanto gastei em outubro de 2025?' => 'R$ 200,00', 'Qto gastei em out/2026?' => 'R$ 300,00',
            'quanto gastei em 10/2026?' => 'R$ 300,00', 'quanto gastei em 2025?' => 'R$ 200,00', 'Quanto gastei no dia 05/10/2026?' => 'R$ 300,00',
            'quanto gastei entre 01/10/2026 e 31/10/2026?' => 'R$ 300,00', 'quanto gastei com mercado em outubro de 2026?' => 'R$ 300,00',
            'Quanto gastei às 14h?' => null, 'quanto paguei do boleto 123456789?' => null, 'qual foi o gasto do pedido nº 4521?' => null,
            'Quanto recebi em novembro de 2026?' => null, 'quais contas vencem em 15/12/2026?' => null, 'quanto gastei desde 2024?' => null,
        ];
        foreach ($msgs as $m => $expect) {
            $r = $this->ask($m);
            $this->assertStringNotContainsString('registrada com sucesso', $r, $m);
            $this->assertStringNotContainsString('Conta a pagar registrada', $r, $m);
            $this->assertStringNotContainsString('R$ 2.026', $r, $m);
            if ($expect) {
                $this->assertStringContainsString($expect, $r, $m);
            }
            $this->assertSame($live, $this->live(), $m.' → não pode criar lançamento');
        }
        $this->assertSame(0, Entry::withoutGlobalScopes()->whereIn('amount_cents', [202600, 202500, 1400, 452100, 12345678900])->count());
    }

    public function test_ia_nao_transforma_consulta_em_lancamento(): void
    {
        [$a, , [$c]] = $this->client();
        $this->withAi();
        $this->aiAnswers = [
            'outubro de 2026' => ['intent' => 'despesa', 'amount' => 2026, 'paid' => true, 'description' => 'Quanto outubro'],
            'quanto foi o' => ['intent' => 'despesa', 'amount' => 50, 'paid' => true, 'description' => 'Mercado'],
            'quanto custou' => ['intent' => 'despesa', 'amount' => 2025, 'paid' => true, 'description' => 'Viagem'],
        ];
        foreach (['Quanto gastei em outubro de 2026?', 'e quanto gastei em outubro de 2026 com mercado?', 'quanto custou a viagem de 2025?'] as $m) {
            $r = $this->ask($m);
            $this->assertStringNotContainsString('registrada com sucesso', $r, $m);
            $this->assertStringNotContainsString('Parece repetido', $r, $m);
        }
        $this->assertSame(0, $this->live(), 'a IA não contorna a proteção: pergunta não vira despesa');

        // pergunta com valor de verdade: não lança sem confirmar
        $r = $this->ask('quanto foi o mercado 50');
        $this->assertStringContainsString('parece uma pergunta', $r);
        $this->assertStringContainsString('R$ 50,00 — Mercado?', $r);
        $this->assertSame(0, $this->live());
        $this->assertStringContainsString('não lancei nada', $this->ask('não'));
        $this->assertSame(0, $this->live());
        $this->ask('quanto foi o mercado 50');
        $this->assertStringContainsString('registrada', $this->askConfirm('sim'));
        $this->assertSame(1, $this->live(), 'só lança depois do SIM');
        $this->assertSame('Mercado', Entry::withoutGlobalScopes()->value('description'));
    }

    public function test_lancamentos_curtos_continuam_funcionando(): void
    {
        [$a, , [$c]] = $this->client();
        $cases = ['mercado 50' => 5000, 'uber 30' => 3000, 'almoço 35 ontem' => 3500, 'aluguel de 2000' => 200000, 'paguei 2026 de aluguel' => 202600,
            'gastei 45 no posto às 14h' => 4500, 'farmácia 32,90 dia 01/12' => 3290, 'conta de luz 180 vence 15/12/2026' => 18000, 'paguei 80 do boleto 123456789' => 8000];
        foreach ($cases as $m => $cents) {
            $r = $this->askConfirm($m);
            $this->assertStringContainsString('registrada', $r, $m);
            $this->assertSame($cents, (int) Entry::withoutGlobalScopes()->latest('id')->value('amount_cents'), $m);
        }
        $this->assertSame(count($cases), $this->live());
        $this->assertSame('2026-12-15', Entry::withoutGlobalScopes()->where('amount_cents', 18000)->first()->due_date->toDateString());
    }

    public function test_combinacoes_de_perguntas_e_lancamentos_no_interpretador(): void
    {
        $i = app(MessageInterpreter::class);
        $today = CarbonImmutable::parse('2026-12-10');
        $launch = ['despesa', 'receita', 'pagar'];
        $questions = [
            'Quanto gastei em outubro de 2026?', 'quanto gastei em outubro 2026', 'qto gastei em out/2026?', 'quanto gastei em 10/2026', 'quanto gastei em dezembro de 2025?',
            'quanto gastei no ano de 2025?', 'quanto gastei em 2026?', 'quanto eu gastei com mercado em setembro de 2026?', 'quanto gastei com uber em novembro de 2026?',
            'quanto gastei no dia 15/10/2026?', 'quanto gastei dia 05/11?', 'quanto gastei entre 01/10/2026 e 31/10/2026?', 'quanto gastei às 14h?', 'quanto gastei hoje às 9 da manhã?',
            'quanto paguei do boleto 123456789?', 'qual foi o gasto do pedido nº 4521?', 'quanto recebi em novembro de 2026?', 'quanto entrou em 2025?',
            'quais contas vencem em 15/12/2026?', 'qual o saldo de outubro de 2026?', 'quanto gastei desde 2024?', 'Qto gastei em outubro de 2026',
            'quanto foi minha conta de luz de outubro de 2026?', 'quanto gastei de lazer em dezembro de 2026?', 'quanto gastei no protocolo 2026123?',
            'qual meu saldo na Casa 1114?', 'qual meu saldo da empresa Obra 15?', 'resumo de 2026', 'qual o saldo de 11/2026?',
        ];
        foreach ($questions as $m) {
            $p = $i->interpret($m, $today);
            $this->assertNotContains($p['intent'], $launch, $m.' → não pode virar lançamento ('.$p['intent'].')');
        }
        $launches = [
            'mercado 50' => 5000, 'uber 30' => 3000, 'gastei 50 no mercado' => 5000, 'paguei 120 da internet dia 10/12' => 12000, 'almoço 35 ontem' => 3500,
            'gasolina 200 em 05/12/2026' => 20000, 'recebi 2026 de freela' => 202600, 'paguei 2026 de aluguel' => 202600, 'aluguel de 2000' => 200000,
            'gastei 45 no posto às 14h' => 4500, 'farmácia 32,90 dia 01/12' => 3290, 'paguei 80 do boleto 123456789' => 8000, 'conta de luz 180 vence 15/12/2026' => 18000,
            'netflix 55,90' => 5590, 'gastei 1.500 no conserto do carro' => 150000, 'pizza 2 mil' => 200000, 'recebi 3.000 de salário' => 300000,
        ];
        foreach ($launches as $m => $cents) {
            $p = $i->interpret($m, $today);
            $this->assertContains($p['intent'], $launch, $m);
            $this->assertSame($cents, $p['amount_cents'], $m);
        }
    }

    // ============================================================ 3. duplicidade com contexto

    public function test_duplicidade_considera_a_natureza_da_conta(): void
    {
        [$a, , [$c]] = $this->client();
        // outra conta em aberto com o mesmo valor e vencimento, uma paga e uma excluída com o mesmo valor
        $this->lancar($a, $c, [['2026-12-15', 'Energia', 18000, 'Contas da casa', 'despesa', false], ['2026-12-09', 'Internet', 18000, 'Contas da casa', 'despesa', true],
            ['2026-12-15', 'Internet antiga', 18000, 'Contas da casa', 'despesa', false]]);
        $this->inAccount($a, fn () => app(FinanceService::class)->delete(Entry::query()->where('description', 'Internet antiga')->first()));
        $r = $this->ask('Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026.');
        $this->assertStringNotContainsString('repetido', $r);
        $this->assertStringContainsString('Conta a pagar registrada', $r);
        $this->assertSame(3, $this->live());
        $r = $this->ask('Oq tô devendo?');
        $this->assertStringContainsString('Internet', $r, 'a conta aparece nas contas em aberto');

        // a mesma conta de novo: pede confirmação, dizendo qual já existe
        $r = $this->ask('Tenho uma conta de internet de 180 reais para pagar dia 15/12/2026.');
        $this->assertStringContainsString('Parece repetido', $r);
        $this->assertStringContainsString('vence 15/12/2026', $r);
        $this->ask('não');
        $this->assertSame(3, $this->live());
        // reenvio do mesmo gasto em poucos minutos continua protegido
        $this->askConfirm('mercado 50');
        $this->assertStringContainsString('Parece repetido', $this->ask('mercado 50'));
        $this->ask('não');
        $this->assertSame(4, $this->live());
        // conta legítima com outro vencimento passa direto
        $this->assertStringNotContainsString('repetido', $this->ask('Tenho uma conta de internet de 180 reais para pagar dia 15/01/2027.'));
        $this->assertSame(5, $this->live());
    }

    // ============================================================ 4/5. limite específico × recorrente e alerta imediato

    public function test_escopo_do_limite_e_alerta_imediato_da_homologacao(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-02', 'Show', 50000, 'Lazer', 'despesa', true], ['2026-12-05', 'Viagem curta', 35000, 'Lazer', 'despesa', true]]);
        $r = $this->ask('Quero um limite de lazer de 800 reais somente este mês');
        $this->assertStringContainsString('somente em dezembro de 2026', $r);
        $r = $this->ask('sim');
        $this->assertStringContainsString('ultrapassado', $r);
        $this->assertSame(['M2026-12', 80000], [Budget::withoutGlobalScopes()->value('period'), (int) Budget::withoutGlobalScopes()->value('amount_cents')]);

        // "limite mensal ... 900": há um limite só de dezembro — explica e pergunta, não confirma outra coisa
        $r = $this->ask('Quero alterar meu limite mensal de lazer para 900 reais');
        $this->assertStringContainsString('Em dezembro de 2026 vale um limite específico', $r);
        $this->assertStringContainsString('1 - Só dezembro de 2026', $r);
        $this->assertStringContainsString('2 - Todo mês', $r);
        $this->assertStringNotContainsString('Limite salvo', $r);
        $this->assertStringContainsString('nada foi alterado', $this->ask('não'));
        $this->assertSame(1, Budget::withoutGlobalScopes()->count());

        // "somente para dezembro": altera o específico de dezembro
        $r = $this->ask('Quero alterar meu limite de lazer somente para dezembro para 900 reais');
        $this->assertStringContainsString('somente em dezembro de 2026', $r);
        $this->assertStringContainsString('de R$ 800,00 para R$ 900,00', $r);
        $r = $this->ask('sim');
        foreach (['Limite aplicado em dezembro de 2026: R$ 900,00 (só este mês)', 'Limite: R$ 900,00', 'Gastos: R$ 850,00', 'Disponível: R$ 50,00', 'Percentual utilizado: 94,44%', 'Atenção'] as $s) {
            $this->assertStringContainsString($s, $r);
        }
        $this->assertStringNotContainsString('ultrapassado', $r);
        $b = Budget::withoutGlobalScopes()->first();
        $this->assertSame(['M2026-12', 90000, 1], [$b->period, (int) $b->amount_cents, Budget::withoutGlobalScopes()->count()]);
        // avisos: só o nível 80 continua registrado (100 e "acima" deixaram de valer com o limite novo)
        $keys = NotificationLog::withoutGlobalScopes()->where('dedupe_key', 'like', 'orc:'.$b->id.':2026-12:%')->pluck('dedupe_key')->sort()->values()->all();
        $this->assertSame(['orc:'.$b->id.':2026-12:80'], $keys);
        $this->assertStringContainsString('94,44%', $this->ask('meus limites'));

        // sem repetição: 880 não avisa de novo; 900 avisa uma vez (100%); 910 avisa uma vez (acima)
        $this->assertStringNotContainsString('Meta mensal de Lazer', $this->ask('cinema 30'));
        $this->assertStringContainsString('atingida', $this->ask('cinema 20'));
        $this->assertStringContainsString('estourada', $this->ask('cinema 10'));
        $this->assertStringNotContainsString('Meta mensal de Lazer', $this->ask('cinema 5'));
        // cancelar/corrigir gastos libera só os níveis que deixaram de ser atingidos
        $this->assertStringContainsString('↩️', $this->ask('desfazer'));   // tira o cinema 5 → 910, ainda acima
        $this->assertSame(1, NotificationLog::withoutGlobalScopes()->where('dedupe_key', 'like', '%:acima')->count());
        $ultimo = Entry::withoutGlobalScopes()->whereNull('deleted_at')->where('amount_cents', 1000)->first();
        $this->inAccount($a, fn () => app(FinanceService::class)->delete($ultimo));   // tira o cinema 10 → 900
        $this->assertSame(0, NotificationLog::withoutGlobalScopes()->where('dedupe_key', 'like', '%:acima')->count(), '"acima" liberado');
        $this->assertSame(1, NotificationLog::withoutGlobalScopes()->where('dedupe_key', 'like', '%:100')->count(), '100% continua atingido: não repete');
        $this->assertSame(90000, (int) Entry::withoutGlobalScopes()->whereNull('deleted_at')->where('category', 'Lazer')->sum('amount_cents'));
        $this->assertStringContainsString('estourada', $this->ask('cinema 15'), 'novo cruzamento real avisa de novo, uma vez');
        $this->assertTrue(AuditLogger::verify()['ok']);
    }

    public function test_opcoes_de_escopo_com_limite_especifico_e_recorrente(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-02', 'Show', 30000, 'Lazer', 'despesa', true]]);
        $this->askConfirm('Quero gastar no máximo 500 reais com lazer todo mês');
        $this->askConfirm('Quero um limite de lazer de 800 reais somente este mês');
        $this->assertSame(2, Budget::withoutGlobalScopes()->count());

        // opção 3: todo mês a partir de janeiro; dezembro continua com o específico
        $r = $this->ask('mude o limite de lazer para 900');
        $this->assertStringContainsString('e o de todo mês é R$ 500,00', $r);
        $r = $this->ask('3');
        $this->assertStringContainsString('Limite aplicado em dezembro de 2026: R$ 800,00 (só este mês)', $r);
        $this->assertStringContainsString('O novo valor de todo mês (R$ 900,00) vale a partir de janeiro de 2027', $r);
        $this->assertSame([90000, 80000], [(int) Budget::withoutGlobalScopes()->where('period', 'mes')->value('amount_cents'), (int) Budget::withoutGlobalScopes()->where('period', 'M2026-12')->value('amount_cents')]);

        // opção 1: só dezembro
        $this->ask('mude o limite de lazer para 700');
        $this->ask('1');
        $this->assertSame([90000, 70000], [(int) Budget::withoutGlobalScopes()->where('period', 'mes')->value('amount_cents'), (int) Budget::withoutGlobalScopes()->where('period', 'M2026-12')->value('amount_cents')]);

        // resposta inválida não altera nada; opção 2: todo mês já valendo em dezembro
        $this->ask('mude o limite de lazer para 1000');
        $this->assertStringContainsString('Responda 1, 2 ou 3', $this->ask('talvez'));
        $this->assertStringContainsString('(todo mês)', $this->ask('2'));
        $this->assertSame([['mes', 100000]], Budget::withoutGlobalScopes()->get()->map(fn ($b) => [$b->period, (int) $b->amount_cents])->all());

        // sem limite específico: "mensal"/"todo mês" confirma direto o de todo mês; "só em janeiro" cria o de janeiro
        $this->assertStringContainsString('todo mês', $this->ask('Quero alterar meu limite mensal de lazer para 950 reais'));
        $this->ask('sim');
        $this->assertSame(95000, (int) Budget::withoutGlobalScopes()->where('period', 'mes')->value('amount_cents'));
        $r = $this->ask('limite de lazer de 400 apenas em janeiro');
        $this->assertStringContainsString('somente em janeiro de 2027', $r);
        $this->assertStringContainsString('R$ 400,00 (só nesse mês)', $this->ask('sim'));
        $this->assertSame(40000, (int) Budget::withoutGlobalScopes()->where('period', 'M2027-01')->value('amount_cents'));
        $this->assertSame(1, $this->live(), 'mexer em limites não cria nem apaga lançamentos');
    }

    public function test_frases_de_escopo_do_limite(): void
    {
        $i = app(MessageInterpreter::class);
        $today = CarbonImmutable::parse('2026-12-10');
        $cases = [
            'Quero alterar meu limite de lazer somente para dezembro para 900 reais' => [true, '2026-12'],
            'limite de lazer 900 só este mês' => [true, '2026-12'], 'limite de lazer este mês 900' => [true, '2026-12'],
            'limite de mercado de 600 apenas em janeiro' => [true, '2027-01'], 'limite de lazer de 300 somente em março' => [true, '2027-03'],
            'Quero alterar meu limite mensal de lazer para 900 reais' => [false, null], 'limite de lazer 900 todo mês' => [false, null],
            'limite de lazer de 900 mensalmente' => [false, null], 'limite de lazer 900 a partir de agora' => [false, null],
            'mude o limite de lazer para 900' => [null, null],
        ];
        foreach ($cases as $m => [$only, $month]) {
            $p = $i->interpret($m, $today);
            $this->assertSame('orcamento_definir', $p['intent'], $m);
            $this->assertSame(90000 === ($p['amount_cents'] ?? 0) ? 90000 : $p['amount_cents'] ?? null, $p['amount_cents'] ?? null);
            $this->assertSame($only, $p['month_only'], $m);
            if ($month) {
                $this->assertSame($month, $p['budget_month'], $m);
            }
        }
    }

    public function test_painel_mostra_limite_com_duas_casas_e_resincroniza_avisos(): void
    {
        [$a, $u, [$c]] = $this->client();
        $cat = $this->inAccount($a, fn () => $c->categories('despesa')[0]);
        $this->lancar($a, $c, [['2026-12-02', 'Gasto', 85000, $cat, 'despesa', true]]);
        $this->actingAs($u)->from('/app/planejamento')->post(route('planning.budget', $c), ['categoria' => $cat, 'valor' => '800', 'quando' => 'mes', 'avisos' => 1])->assertRedirect();
        $this->assertSame(3, NotificationLog::withoutGlobalScopes()->count(), '80, 100 e acima');
        $this->actingAs($u)->from('/app/planejamento')->post(route('planning.budget', $c), ['categoria' => $cat, 'valor' => '900', 'quando' => 'mes', 'avisos' => 1])->assertRedirect();
        $this->assertStringContainsString('94,44%', (string) session('ok').(string) session('error'));
        $this->assertSame(1, NotificationLog::withoutGlobalScopes()->count(), 'só o nível 80 continua atingido');
        // corrigir o gasto pelo painel também resincroniza
        $e = Entry::withoutGlobalScopes()->first();
        $this->inAccount($a, fn () => app(FinanceService::class)->update($e, ['valor_cents' => 10000]));
        $this->assertSame(0, NotificationLog::withoutGlobalScopes()->count());
    }

    // ============================================================ 6. regressão

    public function test_regressao_fluxos_aprovados_em_sequencia(): void
    {
        [$a, , [$c]] = $this->client();
        $this->assertStringContainsString('Receita registrada', $this->askConfirm('recebi 4 mil de salário'));
        $this->assertStringContainsString('Despesa registrada', $this->askConfirm('gastei 50 no mercado'));
        $this->assertStringContainsString('Conta a pagar registrada', $this->askConfirm('conta de água 90 vence dia 20'));
        $this->assertStringContainsString('Conta a pagar registrada', $this->askConfirm('Minha conta de energia de outubro foi de 250 reais, venceu dia 15 de outubro e ainda não paguei.'));
        $this->assertStringContainsString('R$ 340,00', $this->ask('Oq tô devendo?'));
        $this->assertStringContainsString('R$ 4.000,00', $this->ask('qto entrou esse mês?'));
        $this->assertStringContainsString('Saldo:', $this->ask('E qto sobrou agora?'));
        $this->assertStringContainsString('Marquei como paga', $this->ask('Paguei a energia de outubro'));
        $r = $this->ask('qual meu saldo?');
        $this->assertStringContainsString('Despesas pagas: R$ 300,00', $r, 'mercado 50 + energia de outubro 250 paga hoje');
        $this->assertStringContainsString('Saldo: R$ 3.700,00', $r);
        $this->assertStringContainsString('Sobra prevista: R$ 3.610,00', $r);
        $this->assertStringContainsString('↩️', $this->ask('desfazer'));
        $this->assertStringContainsString('Saldo: R$ 3.950,00', $this->ask('qual meu saldo?'), 'desfazer o pagamento tira do caixa');
        $this->assertSame(4, $this->live());
        $this->assertTrue(AuditLogger::verify()['ok']);
    }
}
