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
 * 1.1.11 — economia desde a primeira despesa: análise preliminar com estimativas em R$ e % calculadas pelo sistema,
 * período pedido (hoje, semana, mês, personalizado), continuidade ("me dê uma estimativa atual"), funcionamento sem IA,
 * isolamento entre clientes/entidades e relatório mensal com os gastos agrupados. Fluxo real: webhook → regras → IA (HTTP simulado).
 */
class EconomiaPreliminarTest extends TestCase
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
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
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


    /** As 10 despesas do teste em homologação, somando R$ 1.950,00, todas em dezembro (cliente começando: nada em novembro). */
    private function seedDecember($account, $company): void
    {
        $this->inAccount($account, function () use ($company) {
            $f = app(FinanceService::class);
            foreach ([['01', 'Posto', 25000, 'Combustível'], ['02', 'Almoço', 10000, 'Refeições'], ['03', 'Mercado', 40000, 'Alimentação'], ['04', 'Almoço', 10000, 'Refeições'],
                ['05', 'iFood pizza', 8000, 'Delivery e lanches'], ['06', 'Uber', 7000, 'Transporte'], ['07', 'Almoço', 10000, 'Refeições'], ['08', 'Conta de luz', 30000, 'Moradia'],
                ['09', 'Cinema', 15000, 'Lazer'], ['10', 'Farmácia', 40000, 'Saúde']] as [$d, $desc, $v, $cat]) {
                $f->create($company, ['tipo' => 'despesa', 'desc' => $desc, 'valor_cents' => $v, 'data' => '2026-12-'.$d, 'pago' => true, 'cat' => $cat]);
            }
        });
    }

    public function test_dez_despesas_sem_historico_ja_tem_analise_preliminar_com_estimativas_sem_ia(): void
    {
        [$a, , [$loja]] = $this->client(false);
        $this->seedDecember($a, $loja);
        $this->send('Onde posso economizar?');
        $r = $this->reply_();
        $this->assertStringNotContainsString('não há despesas suficientes', $r);
        foreach (['Onde economizar — Loja Centro', 'Análise preliminar', 'dezembro de 2026', '10 despesas lançadas', 'Despesas: R$ 1.950,00', 'Gastos por categoria',
            'Refeições: R$ 300,00', '3 lançamentos', 'Reduzir 20%', 'R$ 80,00', 'Economia estimada:* cerca de R$ 190,00 (9,7% das despesas do período)',
            'Projeção do mês, se o ritmo continuar: cerca de R$ 6.045,00 (média de R$ 195,00 por dia × 31 dias)', 'Histórico curto'] as $e) {
            $this->assertStringContainsString($e, $r, $e);
        }
        $this->assertStringNotContainsString('🤖', $r);
        $this->assertCount(0, $this->calls, 'plano sem IA: nenhuma chamada ao fornecedor');
    }

    public function test_primeira_despesa_ja_gera_orientacao_e_avisa_que_projecao_ainda_nao_e_confiavel(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));
        [$a, , [$loja]] = $this->client(false);
        $this->inAccount($a, fn () => app(FinanceService::class)->create($loja, ['tipo' => 'despesa', 'desc' => 'Posto', 'valor_cents' => 25000, 'data' => '2026-12-02', 'pago' => true, 'cat' => 'Combustível']));
        $this->send('onde posso economizar?');
        $r = $this->reply_();
        $this->assertStringContainsString('1 despesa lançada', $r);
        $this->assertStringContainsString('Reduzir 20% economizaria cerca de R$ 50,00 (20% das despesas do período', $r);
        $this->assertStringContainsString('ainda não dá para estimar com segurança (menos de 7 dias', $r);
        $this->assertStringContainsString('Histórico curto', $r);
    }

    public function test_periodo_pedido_hoje_semana_e_personalizado(): void
    {
        [$a, , [$loja]] = $this->client(false);
        $this->seedDecember($a, $loja);
        $this->send('onde posso economizar hoje?');
        $this->assertStringContainsString('Período: hoje · 1 despesa lançada', $this->reply_());
        $this->assertStringContainsString('Despesas: R$ 400,00', $this->reply_());
        $this->assertStringContainsString('Reduzir 10% economizaria cerca de R$ 40,00', $this->reply_());   // Saúde não é "flexível": sugestão menor
        $this->send('como reduzir meus gastos desta semana?');
        $this->assertStringContainsString('Período: nesta semana · 4 despesas lançadas', $this->reply_());
        $this->assertStringContainsString('Despesas: R$ 950,00', $this->reply_());
        $this->send('sugestões de economia de 01/12 a 05/12');
        $this->assertStringContainsString('Período: de 01/12 a 05/12 · 5 despesas lançadas', $this->reply_());
        $this->assertStringContainsString('Despesas: R$ 930,00', $this->reply_());
        $this->send('onde economizar em novembro?');
        $this->assertStringContainsString('Nenhuma despesa registrada em novembro/2026', $this->reply_());
        // período personalizado em consulta não vira lançamento
        $this->send('quanto gastei de 01/12 a 03/12?');
        $this->assertStringContainsString('R$ 750,00', $this->reply_());
        $this->send('gastos dos últimos 3 dias');
        $this->assertStringContainsString('R$ 850,00', $this->reply_());
        $this->assertCount(10, $this->entries(), 'nenhuma pergunta virou lançamento');
    }

    public function test_com_ia_sugestoes_personalizadas_so_com_numeros_do_sistema_e_continuidade_da_conversa(): void
    {
        [$a, , [$loja, $filial]] = $this->client(true, ['Loja Centro', 'Filial Bairro']);
        $this->seedDecember($a, $loja);
        $this->inAccount($a, fn () => app(FinanceService::class)->create($filial, ['tipo' => 'despesa', 'desc' => 'Material', 'valor_cents' => 99900, 'data' => '2026-12-05', 'pago' => true, 'cat' => 'Compras']));
        $this->composeText = 'Comece por Alimentação e Refeições: com as reduções sugeridas, a economia estimada é de R$ 190,00 (9,7% das despesas). A análise ainda é preliminar.';
        $this->send('Onde posso economizar?');
        $this->assertStringContainsString('De qual entidade?', $this->reply_());
        $this->send('1');   // Filial Bairro, Loja Centro em ordem alfabética
        $this->assertStringContainsString('Onde economizar — Filial Bairro', $this->reply_());
        $this->send('onde posso economizar na Loja Centro?');
        $r = $this->reply_();
        $this->assertStringContainsString('Onde economizar — Loja Centro', $r);
        $this->assertStringContainsString('🤖 *Orientação*', $r);
        $this->assertStringContainsString('R$ 190,00 (9,7% das despesas)', $r);
        // a IA recebeu só agregados calculados pelo sistema: totais, reduções e percentuais — sem descrições nem a outra empresa
        $sent = collect(end($this->calls)['body']['messages'])->pluck('content')->implode("\n");
        foreach (['R$ 1.950,00', 'R$ 190,00', '9,7%', 'preliminar'] as $e) {
            $this->assertStringContainsString($e, $sent, $e);
        }
        foreach (['iFood', 'Cinema', 'Farmácia', 'Filial', '999,00', 'Loja Centro'] as $e) {
            $this->assertStringNotContainsString($e, $sent, $e);
        }
        // pergunta complementar: continua na mesma entidade, sem perguntar de novo e sem gastar IA para interpretar
        $before = count($this->calls);
        $this->send('me dê uma estimativa atual');
        $r = $this->reply_();
        $this->assertStringContainsString('Onde economizar — Loja Centro', $r);
        $this->assertStringContainsString('Período: neste mês', $r);
        $this->assertStringContainsString('Projeção do mês', $r);
        $this->assertStringNotContainsString('De qual entidade', $r);
        $this->assertSame(1, count($this->calls) - $before, 'só a orientação (sem chamada para interpretar)');
        // e o período muda na conversa
        $this->send('e nesta semana?');
        $this->assertStringContainsString('Período: nesta semana', $this->reply_());
        $this->assertStringContainsString('Loja Centro', $this->reply_());
        // nova pergunta de consultoria: mesma entidade da conversa, sem perguntar de novo
        $this->send('quais são meus maiores gastos?');
        $this->assertStringContainsString('Maiores gastos', $this->reply_());
        $this->assertStringContainsString('Loja Centro', $this->reply_());
        $this->assertStringNotContainsString('De qual entidade', $this->reply_());
        $this->send('e no mês passado?');   // continua a última pergunta (maiores gastos), na mesma entidade
        $this->assertStringContainsString('Nenhuma despesa no mês passado em Loja Centro', $this->reply_());
        // relatório e depois conversa: a entidade do relatório continua na conversa
        $this->interpret['gastando demais'] = ['intent' => 'conversa'];
        $this->composeText = 'A análise ainda é preliminar: a economia estimada é de R$ 190,00 (9,7% das despesas).';
        $this->send('relatório mensal da empresa Loja Centro');
        $this->assertStringContainsString('Relatório mensal — Loja Centro', $this->reply_());
        $this->send('Será que estou gastando demais?');
        $this->assertStringContainsString('💬 A análise ainda é preliminar', $this->reply_());
        $this->assertStringContainsString('(Loja Centro · com base nos seus lançamentos)', $this->reply_());
        // texto da IA com número que o sistema não calculou → descartado
        $this->composeText = 'Corte R$ 1.234,56 e economize garantido.';
        $this->send('onde posso economizar na Loja Centro?');
        $this->assertStringNotContainsString('1.234,56', $this->reply_());
        $this->assertStringContainsString('Economia estimada', $this->reply_());
        // consumo contado para o cliente
        $this->assertGreaterThanOrEqual(4, AiUsageLog::query()->where('feature', 'orientar')->where('account_id', $a->id)->count());
        $this->assertSame(0, AiUsageLog::query()->where('feature', 'orientar')->where('account_id', '!=', $a->id)->count());
    }

    public function test_sem_ia_ou_fornecedor_fora_do_ar_as_regras_continuam_orientando(): void
    {
        [$a, , [$loja]] = $this->client(false);
        $this->seedDecember($a, $loja);
        $this->send('Será que estou gastando demais?');
        $this->assertStringContainsString('Onde economizar', $this->reply_());
        $this->assertStringNotContainsString('para pagar', $this->reply_());
        $this->send('e uma estimativa de economia?');
        $this->assertStringContainsString('Economia estimada', $this->reply_());
        $this->assertCount(0, $this->calls);
    }

    public function test_fornecedor_fora_do_ar_cai_nas_regras(): void
    {
        [$a, , [$loja]] = $this->client(true);
        $this->seedDecember($a, $loja);
        $this->groqDown = true;
        $this->send('Será que estou gastando demais esse mês?');
        $r = $this->reply_();
        $this->assertStringContainsString('Onde economizar', $r);
        $this->assertStringContainsString('Período: neste mês', $r);
        $this->assertStringNotContainsString('🤖', $r);
    }

    public function test_isolamento_entre_clientes_e_entidades(): void
    {
        [$a, , [$loja, $filial]] = $this->client(false, ['Loja Centro', 'Filial Bairro']);
        $this->seedDecember($a, $loja);
        $this->inAccount($a, fn () => app(FinanceService::class)->create($filial, ['tipo' => 'despesa', 'desc' => 'Material', 'valor_cents' => 99900, 'data' => '2026-12-05', 'pago' => true, 'cat' => 'Compras']));
        // outro cliente com despesas: não entra na conta
        [$b, , [$outra]] = $this->makeClient('basico', ['Outra Empresa']);
        $this->inAccount($b, fn () => app(FinanceService::class)->create($outra, ['tipo' => 'despesa', 'desc' => 'Mercado', 'valor_cents' => 777700, 'data' => '2026-12-03', 'pago' => true, 'cat' => 'Alimentação']));
        // funcionário só da filial
        $emp = '5511912345678';
        $this->inAccount($a, fn () => WhatsappContact::query()->create(['label' => 'Carlos', 'phone' => $emp, 'phone_hash' => WhatsappContact::hashPhone($emp),
            'phone_last4' => '5678', 'can_write' => true, 'active' => true, 'verified_at' => now(), 'company_ids' => [$filial->id]]));
        $this->send('onde posso economizar?', $emp);
        $r = $this->reply_();
        $this->assertStringContainsString('Filial Bairro', $r);
        $this->assertStringContainsString('Despesas: R$ 999,00', $r);
        $this->assertStringNotContainsString('1.950', $r);
        $this->send('onde posso economizar na Loja Centro?', $emp);
        $this->assertStringNotContainsString('1.950', $this->reply_(), 'entidade não autorizada não aparece');
        $this->send('2');
        $this->send('onde posso economizar na Loja Centro?');
        $this->assertStringContainsString('Despesas: R$ 1.950,00', $this->reply_());
        $this->assertStringNotContainsString('7.777', $this->reply_());
    }

    public function test_relatorio_mensal_agrupa_os_gastos_e_mostra_o_mes_em_andamento_para_quem_esta_comecando(): void
    {
        [$a, , [$loja]] = $this->client(false);
        $this->seedDecember($a, $loja);
        $this->send('relatório mensal');
        $r = $this->reply_();
        $this->assertStringContainsString('Relatório mensal — Loja Centro', $r);
        $this->assertStringContainsString('Despesas: R$ 1.950,00', $r);
        $this->assertStringContainsString('não tem lançamentos; este é o período em andamento', $r);
        $this->assertStringContainsString('*Gastos por categoria*', $r);
        $this->assertStringContainsString('Refeições: R$ 300,00 (15%) · 3 lançamentos', $r);
        $this->assertStringContainsString('Transporte: R$ 70,00', $r);   // todas as categorias, não só as 5 maiores
        $this->assertStringContainsString('• Almoço — 3× — R$ 300,00', $r);
        $this->send('Será que estou gastando demais?');   // sem IA: as regras orientam
        $this->assertStringContainsString('Onde economizar — Loja Centro', $this->reply_());
        $this->send('relatório de dezembro');
        $this->assertStringContainsString('dezembro de 2026', $this->reply_());
        $this->assertStringContainsString('Gastos por categoria', $this->reply_());
        $this->send('relatório de novembro');
        $this->assertStringContainsString('novembro de 2026', $this->reply_());
        $this->assertStringContainsString('Despesas: R$ 0,00', $this->reply_());
        // semanal continua como antes
        $this->send('relatório desta semana');
        $this->assertStringContainsString('Principais categorias', $this->reply_());
        $this->assertCount(10, $this->entries());
    }
}
