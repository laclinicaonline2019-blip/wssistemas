<?php

namespace Tests\Feature;

use App\Core\Audit\AuditLogger;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\CompanySetting;
use App\Models\Entry;
use App\Models\EntryPayment;
use App\Models\FinancialGoal;
use App\Models\NotificationLog;
use App\Models\Plan;
use App\Models\WhatsappContact;
use App\Services\FinanceService;
use App\Services\WhatsApp\InboundProcessor;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 1.1.12 — consultor financeiro pelo WhatsApp (fluxo real: webhook assinado → regras → assistente).
 * Cobre os defeitos da homologação, consultas informais e completas (sem limite de 8), correção/exclusão sem criar
 * lançamentos, orçamentos por categoria e geral com alertas sem repetição, dívidas de meses anteriores, pagamento
 * parcial/juros/desconto, metas, recursos opcionais e permissões/isolamento.
 */
class ConsultorFinanceiroTest extends TestCase
{
    private const PHONE = '5582987882398';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.whatsapp.app_secret' => 'segredo-de-teste', 'services.anthropic.key' => '', 'wsf.ai.mode' => 'off']);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
    }

    private function client(array $companies = ['Pessoal'], array $contact = []): array
    {
        Plan::query()->where('code', 'basico')->update(['features' => json_encode(['whatsapp' => true])]);
        [$a, $u, $list] = $this->makeClient('profissional', $companies);
        $this->inAccount($a, fn () => WhatsappContact::query()->create($contact + ['label' => 'Dono', 'phone' => self::PHONE, 'phone_hash' => WhatsappContact::hashPhone(self::PHONE),
            'phone_last4' => '2398', 'user_id' => $u->id, 'can_write' => true, 'active' => true, 'verified_at' => now()]));

        return [$a, $u, $list];
    }

    private function send(string $text, string $from = self::PHONE)
    {
        $m = ['id' => 'wamid.'.uniqid('', true), 'from' => $from, 'type' => 'text', 'text' => ['body' => $text]];
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [$m]]]]]]]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'segredo-de-teste')], $body);
    }

    private function reply(): string
    {
        return end(WhatsAppClient::$sent)['body'] ?? '';
    }

    private function ask(string $text): string
    {
        $this->send($text)->assertOk();

        return $this->reply();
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

    // ============================================================ 1. defeitos da homologação

    public function test_defeitos_da_homologacao(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-01', 'Salário', 500000, 'Salário', 'receita', true], ['2026-12-05', 'Freela', 80000, 'Serviços prestados', 'receita', true]]);
        $this->ask('estacionamento 60');
        $before = $this->live();

        // a) "Corrija o último lançamento. O valor correto foi 65 reais" corrige — não cria conta nova
        $r = $this->ask('Corrija o último lançamento. O valor correto foi 65 reais');
        $this->assertStringContainsString('Corrigido', $r);
        $this->assertSame($before, $this->live(), 'correção não cria lançamento');
        $this->assertSame(6500, Entry::withoutGlobalScopes()->where('description', 'Estacionamento')->value('amount_cents'));

        // b) "todas as receitas do mês" mostra receitas (não despesas)
        $r = $this->ask('todas as receitas do mês');
        $this->assertStringContainsString('Receitas', $r);
        $this->assertStringContainsString('Salário', $r);
        $this->assertStringContainsString('Freela', $r);
        $this->assertStringNotContainsString('Estacionamento', $r);

        // c) relatório mensal de dezembro agrupado por categoria → mensal (não semanal)
        $r = $this->ask('Quero meu relatório mensal de dezembro, agrupado por categoria');
        $this->assertStringContainsString('dezembro', mb_strtolower($r));
        $this->assertStringNotContainsString('semana', mb_strtolower(strtok($r, "\n")));

        // d) "Se eu seguir essas sugestões, quanto ficará meu saldo?" responde a pergunta (sem repetir a análise)
        $this->ask('Onde posso economizar?');
        $r = $this->ask('Se eu seguir essas sugestões, quanto ficará meu saldo?');
        $this->assertStringContainsString('Simulação', $r);
        $this->assertStringContainsString('Sobra prevista', $r);
        $this->assertStringNotContainsString('Gastos por categoria', $r);
        $this->assertSame($before, $this->live(), 'consultas e correções nunca criam lançamentos');
    }

    public function test_lista_completa_sem_limite_de_8_com_paginacao(): void
    {
        [$a, , [$c]] = $this->client();
        $rows = [];
        for ($i = 1; $i <= 40; $i++) {
            $rows[] = ['2026-12-'.sprintf('%02d', min(10, 1 + $i % 10)), 'Gasto '.$i, 1000 + $i, 'Outros', 'despesa', true];
        }
        $this->lancar($a, $c, $rows);
        $r = $this->ask('Gastei quanto esse mês?');
        $this->assertStringContainsString('40 lançamentos', $r);
        $this->assertStringContainsString('Mostrando 1–25 de 40', $r);
        $r = $this->ask('mostra o resto');
        $this->assertStringContainsString('Itens 26 a 40 de 40', $r);
        $this->assertStringContainsString('Fim da lista', $r);
        $this->ask('todas as despesas do mês');
        $r = $this->ask('mostra tudo');
        $this->assertStringContainsString('Itens 26 a 40', $r);
        $this->assertSame(40, $this->live());
        // texto longo vai em várias mensagens
        $parts = InboundProcessor::split(str_repeat("linha de teste com algum texto\n", 400));
        $this->assertGreaterThan(1, count($parts));
        $this->assertTrue(collect($parts)->every(fn ($p) => mb_strlen($p) <= 4096));
    }

    public function test_consultas_informais_nao_criam_lancamentos(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-01', 'Salário', 300000, 'Salário', 'receita', true], ['2026-12-09', 'Mercado', 20000, 'Alimentação', 'despesa', true],
            ['2026-12-10', 'Almoço', 4000, 'Refeições', 'despesa', true], ['2026-11-15', 'Energia', 25000, 'Contas da casa', 'despesa', false]]);
        $n = $this->live();
        $this->assertStringContainsString('Você gastou', $this->ask('Qto gastei hj?'));
        $this->assertStringContainsString('Mercado', $this->ask('E ontem?'));
        $this->assertStringContainsString('recebeu', $this->ask('Qto entrou?'));
        $this->assertStringContainsString('Saldo', $this->ask('Qto sobrou?'));
        $this->assertStringContainsString('Energia', $this->ask('Oq tô devendo?'));
        $this->assertStringContainsString('Atrasadas', $this->ask('Tem conta atrasada?'));
        $this->assertStringContainsString('Disponível para gastar', $this->ask('Qto ainda posso gastar?'));
        $this->assertStringContainsString('por dia', $this->ask('Quanto posso gastar por dia até o final do mês?'));
        $this->assertStringContainsString('Gastos por categoria', $this->ask('Dá pra economizar?'));
        $this->assertSame($n, $this->live());
        // lançamentos informais continuam funcionando
        $this->assertStringContainsString('registrada', $this->ask('Botei 50 de gasolina'));
        $this->assertStringContainsString('Entrada de R$ 2.000,00', $this->ask('Recebi 2 mil'));   // sem descrição: confirma
        $this->assertStringContainsString('Receita registrada', $this->ask('salário'));
        $this->assertSame($n + 2, $this->live());
    }

    // ============================================================ 2. correção e exclusão em linguagem natural

    public function test_corrigir_e_apagar_por_descricao_com_confirmacao(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-08', 'Estacionamento', 5000, 'Transporte', 'despesa', true], ['2026-12-09', 'Combustível posto', 20000, 'Combustível', 'despesa', true],
            ['2026-12-09', 'Mercado', 15000, 'Alimentação', 'despesa', true], ['2026-12-05', 'Energia', 28000, 'Contas da casa', 'despesa', true]]);
        $n = $this->live();

        $r = $this->ask('Corrija o estacionamento para 65 reais');
        $this->assertStringContainsString('SIM', $r);
        $this->assertStringContainsString('Corrigido', $this->ask('sim'));
        $this->assertSame(6500, Entry::withoutGlobalScopes()->where('description', 'Estacionamento')->value('amount_cents'));

        $this->assertStringContainsString('Apagar', $this->ask('Apague o gasto com combustível de ontem'));
        $this->assertStringContainsString('Apagado', $this->ask('sim'));
        $this->assertSoftDeleted('entries', ['description' => 'Combustível posto']);

        $this->assertStringContainsString('NÃO paga', $this->ask('A energia não foi paga ainda'));
        $this->ask('sim');
        $this->assertFalse((bool) Entry::withoutGlobalScopes()->where('description', 'Energia')->value('paid'));

        $this->assertStringContainsString('Pix', $this->ask('Troque a forma de pagamento do mercado para Pix'));
        $this->ask('sim');
        $this->assertSame('Pix', Entry::withoutGlobalScopes()->where('description', 'Mercado')->value('payment_method'));

        $this->assertStringContainsString('Lazer', $this->ask('Mude a categoria do mercado para lazer'));
        $this->ask('sim');
        $this->assertSame('Lazer', Entry::withoutGlobalScopes()->where('description', 'Mercado')->value('category'));

        // "não" cancela sem alterar
        $this->ask('Corrija o mercado para 999');
        $this->assertStringContainsString('nada foi alterado', $this->ask('não'));
        $this->assertSame(15000, Entry::withoutGlobalScopes()->where('description', 'Mercado')->value('amount_cents'));

        // não encontrado: nada criado
        $this->assertStringContainsString('Não encontrei', $this->ask('Corrija o aluguel para 100'));
        $this->assertSame($n - 1, $this->live(), 'só o apagado saiu; nada foi criado');
        $this->assertTrue(AuditLog::query()->where('action', 'lancamento.editar')->exists());
        $this->assertTrue(AuditLogger::verify()['ok']);
    }

    public function test_varios_candidatos_lista_opcoes(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-03', 'Almoço', 3000, 'Refeições', 'despesa', true], ['2026-12-07', 'Almoço', 4000, 'Refeições', 'despesa', true]]);
        $r = $this->ask('corrija o almoço para 35');
        $this->assertStringContainsString('mais de um', $r);
        $this->assertStringContainsString('1 -', $r);
        $this->assertStringContainsString('2 -', $r);
        $this->ask('1');                                // o mais recente (07/12) aparece primeiro
        $this->ask('sim');
        $this->assertSame([3000, 3500], Entry::withoutGlobalScopes()->orderBy('due_date')->pluck('amount_cents')->all());
        $this->assertSame(2, $this->live());
        // "errei, foi 80" logo após lançar corrige o próprio lançamento
        $this->ask('uber 70');
        $this->assertStringContainsString('Corrigido', $this->ask('Errei, foi 80'));
        $this->assertSame(8000, Entry::withoutGlobalScopes()->where('description', 'Uber')->value('amount_cents'));
        $this->assertStringContainsString('Apagar', $this->ask('Apaga esse gasto'));
        $this->ask('sim');
        $this->assertSame(2, $this->live());
    }

    // ============================================================ 3. orçamento por categoria e geral

    public function test_orcamento_por_categoria_alertas_sem_repeticao(): void
    {
        [$a, , [$c]] = $this->client();
        $this->assertStringContainsString('SIM', $this->ask('Quero gastar no máximo 300 reais com lazer este mês'));
        $this->ask('sim');
        $b = Budget::withoutGlobalScopes()->first();
        $this->assertSame(['M2026-12', 'Lazer', 30000], [$b->period, $b->category, $b->amount_cents]);

        $this->assertStringNotContainsString('Meta', $this->ask('cinema 100'));
        $r = $this->ask('festa 150');                   // 250 = 83%
        $this->assertStringContainsString('83% usada', $r);
        $this->assertStringNotContainsString('83%', $this->ask('bar 5'), 'o mesmo nível não avisa de novo');
        $r = $this->ask('show 100');                    // 355 > 300
        $this->assertStringContainsString('estourada', $r);
        $this->assertStringContainsString('registrado normalmente', $r);
        $this->assertSame(4, $this->live(), 'despesa acima do limite é registrada');
        $this->assertStringNotContainsString('estourada', $this->ask('cinema 20'));
        $this->assertSame(3, NotificationLog::withoutGlobalScopes()->count(), '80, 100 e acima: um aviso cada');

        $r = $this->ask('quanto ainda posso gastar com lazer?');
        $this->assertStringContainsString('Limite de Lazer', $r);
        $r = $this->ask('meus limites');
        foreach (['Limite mensal', 'Gastos realizados', 'Acima do limite', 'Percentual utilizado'] as $s) {
            $this->assertStringContainsString($s, $r);
        }
        // alterar e retirar
        // 1.1.14: há limite só de dezembro — o assistente pergunta qual alterar em vez de confirmar outra coisa
        $this->assertStringContainsString('1 - Só', $this->ask('Aumente meu limite de lazer para 400 reais'));
        $this->assertStringContainsString('Limite aplicado em dezembro de 2026: R$ 400,00 (todo mês)', $this->ask('2'));
        $this->assertSame(40000, Budget::withoutGlobalScopes()->where('category', 'Lazer')->where('period', 'mes')->value('amount_cents'));
        $this->assertSame(0, Budget::withoutGlobalScopes()->where('period', 'M2026-12')->count(), 'opção 2: o específico de dezembro deixa de valer');
        $this->ask('Retire meu limite de lazer');
        $this->assertStringContainsString('retirado', $this->ask('sim'));
        $this->assertSame(0, Budget::withoutGlobalScopes()->where('category', 'Lazer')->count());
        $this->assertSame(5, $this->live(), 'retirar limite não apaga lançamentos');
    }

    public function test_orcamento_geral_e_quanto_posso_gastar(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-01', 'Salário', 400000, 'Salário', 'receita', true], ['2026-12-02', 'Aluguel', 150000, 'Moradia', 'despesa', true],
            ['2026-12-20', 'Internet', 10000, 'Contas da casa', 'despesa', false]]);
        $this->ask('Quero gastar no máximo 3 mil por mês');
        $this->ask('sim');
        $r = $this->ask('Quanto ainda posso gastar?');
        // orçamento 3.000 − (1.500 + 100) = 1.400; previsão 4.000 − 1.600 = 2.400 → disponível = 1.400; 22 dias
        $this->assertStringContainsString('Disponível para gastar: R$ 1.400,00', $r);
        $this->assertStringContainsString('R$ 63,63 por dia nos 22 dias', $r);
        $this->assertStringContainsString('pagas R$ 1.500,00 + a pagar R$ 100,00', $r);

        $this->ask('Lazer só 300 por mês');
        $this->ask('sim');
        $this->ask('show 255');
        $r = $this->ask('Posso gastar 200 reais numa festa?');
        $this->assertStringContainsString('Seu limite de Lazer é de R$ 300,00 e você já gastou R$ 255,00', $r);
        $this->assertStringContainsString('ultrapassará esse limite em R$ 155,00', $r);
        $this->assertStringContainsString('avaliar um gasto de até R$ 45,00', $r);
        $this->assertSame(4, $this->live(), 'pergunta não vira lançamento');
    }

    // ============================================================ 4. dívidas de meses anteriores

    public function test_divida_antiga_nao_some_e_pagamento_por_mes(): void
    {
        [$a, , [$c]] = $this->client();
        $this->travelTo(Carbon::parse('2026-10-05 09:00'));
        $this->lancar($a, $c, [['2026-10-20', 'Energia', 25000, 'Contas da casa', 'despesa', false]]);
        $this->travelTo(Carbon::parse('2026-11-05 09:00'));
        $this->lancar($a, $c, [['2026-11-20', 'Energia', 28000, 'Contas da casa', 'despesa', false]]);
        $this->travelTo(Carbon::parse('2026-11-25 09:00'));

        $r = $this->ask('Oq tô devendo?');
        $this->assertStringContainsString('R$ 530,00', $r);
        $this->assertStringContainsString('Outubro', $r);
        $this->assertStringContainsString('Novembro', $r);

        $this->travelTo(Carbon::parse('2026-12-02 09:00'));   // virada do mês: as duas continuam em aberto, sem cópias
        $this->assertSame(2, Entry::withoutGlobalScopes()->count());
        $this->assertStringContainsString('R$ 530,00', $this->ask('Tem conta atrasada?'));

        $r = $this->ask('Paguei a luz de outubro');
        $this->assertStringContainsString('Marquei como paga', $r);
        $this->assertStringContainsString('outubro', mb_strtolower($r));
        $this->assertTrue((bool) Entry::withoutGlobalScopes()->where('competence', '2026-10')->value('paid'));
        $this->assertFalse((bool) Entry::withoutGlobalScopes()->where('competence', '2026-11')->value('paid'));
        $this->assertSame(2, Entry::withoutGlobalScopes()->count(), 'pagar não duplica');
    }

    public function test_pagamento_parcial_juros_e_desconto_sem_dupla_contagem(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-11-20', 'Energia', 25000, 'Contas da casa', 'despesa', false], ['2026-12-15', 'Água', 10000, 'Contas da casa', 'despesa', false],
            ['2026-12-18', 'Internet', 12000, 'Contas da casa', 'despesa', false]]);
        $this->assertStringContainsString('Pagamento parcial', $this->ask('paguei 100 da energia de novembro'));
        $this->assertStringContainsString('continua em aberto R$ 150,00', $this->ask('1'));
        $total = (int) Entry::withoutGlobalScopes()->where('competence', '2026-11')->sum('amount_cents');
        $this->assertSame(25000, $total, 'parte paga + saldo = valor devido');
        $this->assertSame(1, EntryPayment::withoutGlobalScopes()->where('kind', 'parcial')->count());
        // juros/multa
        $r = $this->ask('paguei 105 da água');
        $this->assertStringContainsString('juros/multa', $r);
        $this->assertSame(10500, Entry::withoutGlobalScopes()->where('description', 'Água')->value('amount_cents'));
        // desconto
        $this->ask('paguei 110 da internet');
        $this->assertStringContainsString('desconto de R$ 10,00', $this->ask('2'));
        $this->assertSame(500, (int) EntryPayment::withoutGlobalScopes()->sum('interest_cents'));
        $this->assertSame(1000, (int) EntryPayment::withoutGlobalScopes()->sum('discount_cents'));
        $this->assertTrue(AuditLogger::verify()['ok']);
    }

    // ============================================================ 5. metas, opcionais e preferências

    // ============================================================ achados do teste ponta a ponta (instância 5.7)

    public function test_achados_e2e_limite_geral_despesas_do_mes_entidade_padrao(): void
    {
        [$a, , [$c1, $c2]] = $this->client(['Casa', 'Loja'], []);
        WhatsappContact::withoutGlobalScopes()->update(['default_company_id' => $c1->id]);
        $this->lancar($a, $c1, [['2026-12-02', 'Mercado', 30000, 'Outros', 'despesa', true], ['2026-11-05', 'Padaria', 2000, 'Outros', 'despesa', true]]);
        $this->lancar($a, $c2, [['2026-12-03', 'Aluguel loja', 200000, 'Outros', 'despesa', true]]);
        $n = $this->live();

        // "meu limite geral do mês é 3500" define orçamento (não vira despesa) e usa a entidade padrão do número
        $r = $this->ask('meu limite geral do mês é 3500');
        $this->assertStringContainsString('Casa', $r);
        $this->assertStringContainsString('SIM', $r);
        $this->ask('sim');
        $this->assertSame($n, $this->live(), 'limite não cria lançamento');
        $this->assertSame(350000, (int) Budget::withoutGlobalScopes()->where('company_id', $c1->id)->where('category', '')->value('amount_cents'));

        // categoria depois de "no máximo": "quero gastar no máximo 800 com mercado" → limite de Alimentação (não o geral)
        $r = $this->ask('quero gastar no máximo 800 com mercado');
        $this->assertStringContainsString('Alimentação', $r);
        $this->ask('sim');
        $this->assertSame(80000, (int) Budget::withoutGlobalScopes()->where('company_id', $c1->id)->where('category', 'Alimentação')->value('amount_cents'));
        $this->assertSame(350000, (int) Budget::withoutGlobalScopes()->where('company_id', $c1->id)->where('category', '')->value('amount_cents'));
        $this->assertStringContainsString('Alimentação', $this->ask('mercado só 600'));

        // "quais foram as despesas do mês?" não procura a palavra "mes"
        $r = $this->ask('quais foram as despesas do mês?');
        $this->assertStringNotContainsString('"mes"', $r);
        $this->assertStringContainsString('Mercado', $r);

        // relatório de um mês "agrupado por categoria" com várias entidades: o detalhado da entidade padrão
        $r = $this->ask('Quero meu relatório mensal de novembro, agrupado por categoria');
        $this->assertStringContainsString('novembro', mb_strtolower($r));
        $this->assertStringNotContainsString('Resumo por entidade', $r);
        $this->assertSame($n, $this->live());
    }

    public function test_reversao_para_1_1_11_sem_perda_e_reaplicacao(): void
    {
        [$a, , [$c]] = $this->client();
        $this->lancar($a, $c, [['2026-12-02', 'Mercado', 30000, 'Outros', 'despesa', true]]);
        $this->inAccount($a, function () use ($c) {
            Entry::query()->first()->forceFill(['payment_method' => 'Pix'])->save();
            Budget::query()->create(['company_id' => $c->id, 'period' => 'mes', 'category' => '', 'amount_cents' => 100000, 'alerts_enabled' => false, 'alert_levels' => '70,90']);
            CompanySetting::savePlanning($c->id, ['due_reminders' => true]);
        });
        $migration = require database_path('migrations/2026_12_02_000100_v1112_planejamento.php');
        $migration->up();   // reaplicar não falha nem duplica
        $migration->down();
        foreach (['entries' => 'payment_method', 'budgets' => 'alerts_enabled', 'company_settings' => 'planning'] as $t => $col) {
            $this->assertFalse(Schema::hasColumn($t, $col), "$t.$col removida (esquema igual ao da 1.1.11 para os backups dela)");
        }
        foreach (['entry_payments', 'financial_goals', 'goal_contributions', 'notification_logs'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t.' mantida');
        }
        $this->assertSame(3, DB::table('preservado_1_1_12')->count());
        $migration->up();
        $this->assertFalse(Schema::hasTable('preservado_1_1_12'));
        $this->assertSame('Pix', Entry::withoutGlobalScopes()->value('payment_method'));
        $b = Budget::withoutGlobalScopes()->first();
        $this->assertFalse((bool) $b->alerts_enabled);
        $this->assertSame('70,90', $b->alert_levels);
        $this->assertTrue($this->inAccount($a, fn () => CompanySetting::planningFor($c->id)['due_reminders']));
    }

    public function test_metas_e_recursos_opcionais(): void
    {
        [$a, , [$c]] = $this->client();
        $this->ask('Quero juntar 10 mil até dezembro de 2027 para viajar');
        $this->ask('sim');
        $g = FinancialGoal::withoutGlobalScopes()->first();
        $this->assertSame([1000000, 'juntar'], [$g->target_cents, $g->kind]);
        $r = $this->ask('guardei 500 para viajar');
        $this->assertStringContainsString('Guardado: R$ 500,00 de R$ 10.000,00', $r);
        $this->assertSame(0, $this->live(), 'aporte em meta não é despesa');
        $this->assertStringContainsString('falta R$ 9.500,00', $this->ask('minhas metas'));

        $this->ask('Quero economizar 500 reais todo mês');
        $this->ask('sim');
        $this->assertSame(2, FinancialGoal::withoutGlobalScopes()->count());

        // desativar não apaga histórico
        $this->assertStringContainsString('Desativado', $this->ask('desativar avisos de limite'));
        $this->assertFalse(CompanySetting::withoutGlobalScopes()->find($c->id)->planning['budget_alerts']);
        $this->assertStringContainsString('5 dias antes', $this->ask('me avise 5 dias antes do vencimento'));
        $this->assertSame(5, CompanySetting::withoutGlobalScopes()->find($c->id)->planning['due_days']);
        $this->assertSame(2, FinancialGoal::withoutGlobalScopes()->count());
    }

    public function test_quem_so_lanca_continua_normal(): void
    {
        [$a, , [$c]] = $this->client();
        $this->ask('mercado 120');
        $r = $this->ask('almoço 45');
        $this->assertStringContainsString('Despesa registrada', $r);
        $this->assertStringNotContainsString('Meta', $r);
        $this->assertSame(0, NotificationLog::withoutGlobalScopes()->count());
        $this->assertSame(0, Budget::withoutGlobalScopes()->count());
        $this->assertStringContainsString('ainda não tem limites', $this->ask('meus limites'));
    }

    // ============================================================ 6. permissões e isolamento

    public function test_funcionario_nao_altera_limites_nem_lancamento_de_outro_centro(): void
    {
        [$a, , [$c]] = $this->client(['Loja Centro'], ['user_id' => null, 'requires_approval' => true, 'approval_limit_cents' => 10000]);
        $this->assertStringContainsString('administrador ou gestor', $this->ask('Quero gastar no máximo 3 mil por mês'));
        $this->assertSame(0, Budget::withoutGlobalScopes()->count());
    }

    public function test_isolamento_entre_entidades(): void
    {
        [$a, , [$pf, $pj]] = $this->client(['Ana', 'Loja Centro']);
        $this->lancar($a, $pf, [['2026-12-05', 'Mercado', 20000, 'Alimentação', 'despesa', true]]);
        $this->lancar($a, $pj, [['2026-12-05', 'Fornecedor X', 90000, 'Fornecedores', 'despesa', true]]);
        $r = $this->ask('Quanto ainda posso gastar?');
        $this->assertStringContainsString('Para qual entidade?', $r);
        $r = $this->ask('1');
        $this->assertStringContainsString('Ana', $r);
        $this->assertStringNotContainsString('Fornecedor', $r);
        $r = $this->ask('todas as despesas do mês da Loja Centro');
        $this->assertStringContainsString('Fornecedor X', $r);
        $this->assertStringNotContainsString('Mercado', $r);
    }
}
