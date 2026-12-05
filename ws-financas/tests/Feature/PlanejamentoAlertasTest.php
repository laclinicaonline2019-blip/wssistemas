<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\CompanySetting;
use App\Models\Entry;
use App\Models\FinancialGoal;
use App\Models\GoalContribution;
use App\Models\NotificationLog;
use App\Models\Plan;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use App\Services\FinanceService;
use App\Services\Planning\Alerts;
use App\Services\Reminders;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 1.1.12 — tela Planejamento (orçamentos, metas, dívidas, preferências, histórico) e alertas proativos pelo WhatsApp
 * (sem repetição, janela de 24 h, modelo da Meta ausente → "ignorado", novas tentativas só para falhas, opt-in).
 */
class PlanejamentoAlertasTest extends TestCase
{
    private const PHONE = '5582987882398';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.alert_template' => '', 'wsf.ai.mode' => 'off', 'services.whatsapp.app_secret' => 'segredo-de-teste']);
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
    }

    private function client(bool $optIn = true, string $phone = self::PHONE): array
    {
        Plan::query()->where('code', 'basico')->update(['features' => json_encode(['whatsapp' => true])]);
        [$a, $u, $list] = $this->makeClient('profissional', ['Pessoal']);
        $contact = $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Dono', 'phone' => $phone, 'phone_hash' => WhatsappContact::hashPhone($phone),
            'phone_last4' => substr($phone, -4), 'user_id' => $u->id, 'can_write' => true, 'active' => true, 'verified_at' => now(), 'reminders_opt_in' => $optIn]));

        return [$a, $u, $list[0], $contact];
    }

    private function bill($a, $c, string $date, int $cents, string $desc = 'Energia', bool $paid = false): void
    {
        $this->inAccount($a, fn () => app(FinanceService::class)->create($c, ['tipo' => 'despesa', 'desc' => $desc, 'valor_cents' => $cents, 'cat' => 'Outros', 'data' => $date, 'pago' => $paid,
            'source' => 'web', 'regras' => ['requires_approval' => false, 'limit' => null, 'cost_center_ids' => null, 'responsible' => null]]));
    }

    private function inWindow($a, $contact): void
    {
        $this->inAccount($a, fn () => WhatsappMessage::query()->create(['account_id' => $a->id, 'direction' => 'in', 'phone_hash' => $contact->phone_hash, 'body' => 'oi', 'intent' => 'outro', 'status' => 'received']));
    }

    /** Mensagem do cliente pelo webhook (o processamento é síncrono nos testes). */
    private function send(string $text): void
    {
        $m = ['id' => 'wamid.'.uniqid('', true), 'from' => self::PHONE, 'type' => 'text', 'text' => ['body' => $text]];
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [$m]]]]]]]);
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'segredo-de-teste')], $body)->assertOk();
    }

    private function bodies(): string
    {
        return implode("\n", array_column(WhatsAppClient::$sent, 'body'));
    }

    public function test_sem_preferencias_nada_e_enviado(): void
    {
        [$a, , $c] = $this->client();
        $this->bill($a, $c, '2026-12-13', 25000);
        $r = app(Alerts::class)->run(CarbonImmutable::now());
        $this->assertSame(0, $r['enviados']);
        $this->assertSame(0, $r['aguardando']);
        $this->assertSame([], WhatsAppClient::$sent);
        $this->send('qual meu saldo?');
        $this->assertStringNotContainsString('Avisos do dia', $this->bodies());
        $this->assertSame(0, NotificationLog::withoutGlobalScopes()->count());
    }

    /** 1.1.15: o agendamento NÃO dispara mais nada; os avisos seguem junto com a resposta à primeira pergunta do dia, sem repetição. */
    public function test_alertas_so_seguem_com_a_resposta_a_primeira_pergunta_sem_repeticao(): void
    {
        [$a, , $c, $contact] = $this->client();
        $this->bill($a, $c, '2026-12-13', 25000, 'Energia');
        $this->bill($a, $c, '2026-10-10', 25000, 'Energia outubro');
        $this->bill($a, $c, '2026-11-10', 28000, 'Energia novembro');
        $this->inAccount($a, fn () => CompanySetting::savePlanning($c->id, ['due_reminders' => true, 'due_days' => 3, 'overdue_alerts' => true, 'debt_summary' => true]));
        $this->inWindow($a, $contact);

        $r = app(Alerts::class)->run(CarbonImmutable::now());
        $this->assertSame(0, $r['enviados']);
        $this->assertSame(3, $r['aguardando']);
        $this->assertSame([], WhatsAppClient::$sent);   // nenhuma mensagem espontânea
        $this->assertSame(0, NotificationLog::withoutGlobalScopes()->count());

        $this->send('qual meu saldo?');
        $all = $this->bodies();
        $this->assertStringContainsString('Avisos do dia', $all);
        $this->assertStringContainsString('vencem em 13/12', $all);
        $this->assertStringContainsString('R$ 530,00', $all);   // outubro 250 + novembro 280 — não somem
        $this->assertSame(3, NotificationLog::withoutGlobalScopes()->where('status', 'enviado')->where('channel', 'resumo')->count());

        // segunda pergunta no mesmo dia: só a resposta, sem repetir os avisos
        WhatsAppClient::$sent = [];
        $this->send('qual meu saldo?');
        $this->assertNotEmpty(WhatsAppClient::$sent);
        $this->assertStringNotContainsString('Avisos do dia', $this->bodies());
    }

    public function test_saudacao_e_ajuda_nao_disparam_e_opt_in_e_respeitado(): void
    {
        [$a, , $c] = $this->client(optIn: false);
        $this->bill($a, $c, '2026-12-01', 10000);
        $this->inAccount($a, fn () => CompanySetting::savePlanning($c->id, ['overdue_alerts' => true]));
        $this->send('qual meu saldo?');
        $this->assertStringNotContainsString('Avisos do dia', $this->bodies());   // sem "Aceita lembretes"

        WhatsappContact::withoutGlobalScopes()->update(['reminders_opt_in' => true]);
        WhatsAppClient::$sent = [];
        $this->send('ajuda');
        $this->assertStringNotContainsString('Avisos do dia', $this->bodies());   // ajuda não é pergunta financeira
        $this->send('100 almoço');
        $this->assertStringContainsString('Avisos do dia', $this->bodies());     // primeiro lançamento do dia
    }

    public function test_contas_a_pagar_do_dia_seguem_com_o_primeiro_lancamento(): void
    {
        [$a, , $c] = $this->client();
        $this->bill($a, $c, '2026-12-10', 15000, 'Internet');
        $this->assertSame(0, app(Reminders::class)->send());
        $this->assertSame([], WhatsAppClient::$sent);
        $this->send('50 padaria');
        $this->assertStringContainsString('Contas a pagar hoje', $this->bodies());
        $this->assertStringContainsString('Internet', $this->bodies());
    }

    public function test_falha_no_envio_tenta_de_novo_na_proxima_interacao_ate_3_vezes(): void
    {
        [$a, , $c, $contact] = $this->client();
        $this->bill($a, $c, '2026-12-01', 10000);
        $this->inAccount($a, fn () => CompanySetting::savePlanning($c->id, ['overdue_alerts' => true]));
        $this->app->instance(WhatsAppClient::class, new class extends WhatsAppClient
        {
            public function sendText(string $to, string $text, string $purpose = self::PURPOSE_REPLY): ?string
            {
                if (str_contains($text, 'Avisos do dia')) {
                    $this->lastResult = ['erro' => 'sem_conexao'];

                    return null;
                }

                return parent::sendText($to, $text, $purpose);
            }
        });
        for ($i = 0; $i < 5; $i++) {
            $this->send('qual meu saldo?');
        }
        $log = NotificationLog::withoutGlobalScopes()->first();
        $this->assertSame('falha', $log->status);
        $this->assertSame(3, $log->attempts);
    }

    public function test_tela_planejamento_orcamento_metas_preferencias(): void
    {
        [$a, $u, $c] = $this->client();
        $this->bill($a, $c, '2026-10-10', 25000, 'Energia outubro');
        $this->bill($a, $c, '2026-12-05', 60000, 'Mercado do mês');
        $entries = $this->inAccount($a, fn () => Entry::query()->count());

        $this->actingAs($u)->get('/app/planejamento')->assertOk()->assertSee('Planejamento')->assertSee('Energia outubro')->assertSee('Nenhum limite definido');

        $r = $this->actingAs($u)->post("/app/planejamento/{$c->id}/orcamento", ['categoria' => 'Outros', 'valor' => '800,00', 'quando' => 'sempre', 'avisos' => 1, 'niveis' => '70, 90'])->assertSessionHas('ok');
        $this->actingAs($u)->post("/app/planejamento/{$c->id}/orcamento", ['categoria' => '', 'valor' => '3000', 'quando' => 'mes', 'avisos' => 0])->assertSessionHas('ok');
        $this->actingAs($u)->post("/app/planejamento/{$c->id}/orcamento", ['categoria' => 'Inexistente', 'valor' => '10', 'quando' => 'sempre'])->assertSessionHas('error');
        $b = $this->inAccount($a, fn () => Budget::query()->where('category', 'Outros')->first());
        $this->assertSame('mes', $b->period);
        $this->assertSame('70,90', $b->alert_levels);
        $this->assertTrue($this->inAccount($a, fn () => Budget::query()->where('period', 'M2026-12')->where('category', '')->exists()));
        $this->actingAs($u)->get('/app/planejamento')->assertSee('R$ 600,00 de R$ 800,00')->assertSee('só este mês');

        $this->actingAs($u)->post("/app/planejamento/{$c->id}/metas", ['nome' => 'Viagem', 'tipo' => 'juntar', 'valor' => '5.000,00', 'prazo' => '2027-06-30'])->assertSessionHas('ok');
        $g = $this->inAccount($a, fn () => FinancialGoal::query()->first());
        $this->actingAs($u)->post("/app/planejamento/metas/{$g->id}/valor", ['valor' => '500'])->assertSessionHas('ok');
        $this->assertSame(50000, $this->inAccount($a, fn () => $g->fresh()->savedCents()));
        $this->actingAs($u)->get('/app/planejamento')->assertSee('R$ 500,00 de R$ 5.000,00');

        $this->actingAs($u)->put("/app/planejamento/{$c->id}/preferencias", ['due_days' => 5, 'notify_hour' => 9, 'frequency' => 'semanal', 'alert_levels' => '80,100',
            'due_reminders' => 1, 'consultant' => 0, 'budget_alerts' => 1])->assertSessionHas('ok');
        $prefs = $this->inAccount($a, fn () => CompanySetting::planningFor($c->id));
        $this->assertTrue($prefs['due_reminders']);
        $this->assertFalse($prefs['consultant']);
        $this->assertSame(5, $prefs['due_days']);

        $this->actingAs($u)->delete("/app/planejamento/orcamento/{$b->id}")->assertSessionHas('ok');
        $this->assertSame($entries, $this->inAccount($a, fn () => Entry::query()->count()));   // nada muda nos lançamentos
        $this->assertTrue($this->inAccount($a, fn () => AuditLog::query()->where('action', 'meta_financeira.criar')->exists()));
        $this->assertSame(1, $this->inAccount($a, fn () => GoalContribution::query()->count()));
    }

    public function test_tela_permissoes_e_isolamento(): void
    {
        [$a, , $c] = $this->client();
        $viewer = $this->addMember($a, 'consulta', [$c->id]);
        $this->actingAs($viewer)->get('/app/planejamento')->assertOk()->assertDontSee('Salvar limite');
        $this->actingAs($viewer)->post("/app/planejamento/{$c->id}/orcamento", ['valor' => '100', 'quando' => 'sempre'])->assertForbidden();

        [$b, $ub, $cb] = $this->client(true, '5511999990000');
        $this->actingAs($ub)->post("/app/planejamento/{$c->id}/orcamento", ['valor' => '100', 'quando' => 'sempre'])->assertNotFound();
        $this->assertSame(0, Budget::withoutGlobalScopes()->count());
    }
}
