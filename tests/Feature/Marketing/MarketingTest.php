<?php

namespace Tests\Feature\Marketing;

use App\Modules\Ai\Models\AiConfig;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Providers\AiProviderException;
use App\Modules\Ai\Providers\ClaudeProvider;
use App\Modules\Ai\Providers\ContentWriter;
use App\Modules\Ai\Providers\OpenAiProvider;
use App\Modules\Marketing\Jobs\RunMarketingAgent;
use App\Modules\Marketing\Models\MarketingCampaign;
use App\Modules\Marketing\Models\MarketingProfile;
use App\Modules\Marketing\Services\ComplianceChecker;
use App\Modules\Marketing\Services\MarketingAgents;
use App\Modules\Marketing\Services\VideoScript;
use App\Modules\Messaging\Models\StaffNotification;
use App\Modules\Patients\Models\Patient;
use Closure;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Marketing com agentes de IA: por empresa, com aprovação do conteúdo exato e vídeo sem apresentador. */
class MarketingTest extends TestCase
{
    private const VIDEO = '{"cenas":[{"texto":"Cuide do coração","narracao":"Cuide do seu coração.","segundos":4},{"texto":"Agende","narracao":"","segundos":3}],"legenda":"Agende #saude"}';

    private array $clinic;

    private object $writer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->clinic = $this->createClinic();
        $this->writer = new class(self::VIDEO) implements ContentWriter
        {
            public array $calls = [];

            public ?Closure $reply = null;

            public function __construct(private readonly string $video) {}

            public function compose(AiConfig $config, string $system, string $prompt, int $webSearches, callable $onRequest): array
            {
                $this->calls[] = compact('system', 'prompt', 'webSearches') + ['key' => $config->apiKey()];
                $onRequest(['provider' => 'claude', 'model' => 'claude-opus-5-5', 'input_tokens' => 10, 'output_tokens' => 5, 'stop_reason' => 'end_turn']);
                if ($this->reply && ($r = ($this->reply)($system, $prompt)) !== null) {
                    return ['text' => $r, 'sources' => []];
                }

                return ['text' => str_contains($system, '{"cenas"') ? "```json\n{$this->video}\n```" : 'Entrega '.count($this->calls),
                    'sources' => $webSearches ? [['url' => 'https://concorrente.example', 'title' => 'Concorrente']] : []];
            }
        };
        $this->app->instance(ClaudeProvider::class, $this->writer);
        $this->setUpCompany($this->clinic, 'sk-ant-chave-da-alfa-123456', 'Consultas de cardiologia');
    }

    private function in(array $clinic, Closure $fn): mixed
    {
        return $this->context()->runFor($clinic['company']->id, $fn);
    }

    private function setUpCompany(array $clinic, string $key, string $offer): void
    {
        $this->in($clinic, function () use ($key, $offer) {
            AiConfig::create(['provider' => 'claude', 'api_key' => $key]);
            MarketingProfile::create(['offer' => $offer, 'region' => 'Campinas/SP']);
        });
    }

    private function campaign(?array $clinic = null): MarketingCampaign
    {
        $clinic ??= $this->clinic;
        $this->actingAs($clinic['admin'])->post(route('marketing.store'), ['title' => 'Check-up', 'objective' => 'Agendar consultas', 'channels' => ['instagram', 'google'], 'budget' => '1.500,00'])
            ->assertSessionHasNoErrors()->assertRedirect();

        return $this->in($clinic, fn () => MarketingCampaign::query()->latest('id')->firstOrFail());
    }

    private function approve(MarketingCampaign $c): void
    {
        $hash = $this->in($this->clinic, fn () => $c->fresh()->contentHash());
        $this->post(route('marketing.approve', $c), ['hash' => $hash, 'reviewed' => '1'])->assertSessionHas('success');
    }

    public function test_six_agents_work_in_order_and_stop_for_approval(): void
    {
        $this->in($this->clinic, fn () => Patient::forceCreate(['record_number' => 1, 'name' => 'Paciente Sigiloso', 'birth_date' => '1980-01-01']));
        $c = $this->campaign();

        $this->assertSame('review', $c->status);
        $this->assertSame(150000, $c->budget_cents);
        $this->in($this->clinic, function () use ($c) {
            $this->assertSame(MarketingAgents::PIPELINE, $c->steps->pluck('agent')->all());
            $this->assertTrue($c->steps->every(fn ($s) => $s->status === 'done'));
            $this->assertSame(6, AiRequest::query()->count());
            $this->assertSame(1, StaffNotification::query()->where('permission', 'marketing.aprovar')->count());
        });
        $this->assertSame([6, 0, 0, 0, 0, 0], array_column($this->writer->calls, 'webSearches'));
        $this->assertStringContainsString('Entrega 1', $this->writer->calls[1]['prompt']);
        $this->assertStringContainsString('Consultas de cardiologia', $this->writer->calls[0]['prompt']);
        $this->assertStringNotContainsString('Sigiloso', json_encode($this->writer->calls, JSON_UNESCAPED_UNICODE));

        $this->get(route('marketing.index'))->assertOk()->assertSee('Check-up');
        $this->get(route('marketing.profile'))->assertOk()->assertSee('Campinas/SP');
        $this->get(route('marketing.show', $c))->assertOk()->assertSee('Aprovar divulgação')->assertSee('https://concorrente.example')
            ->assertSee('Cuide do coração')->assertDontSee('Gerar e baixar vídeo');
    }

    public function test_nothing_leaves_without_approval_of_the_exact_content(): void
    {
        $c = $this->campaign();
        $seen = $this->in($this->clinic, fn () => $c->contentHash());

        $this->getJson(route('marketing.export', $c))->assertStatus(422);
        $this->postJson(route('marketing.publish', $c))->assertStatus(422);
        $this->post(route('marketing.approve', $c), ['hash' => $seen])->assertSessionHasErrors('reviewed');

        // O texto mudou depois que a tela foi aberta: a aprovação antiga não vale.
        $this->put(route('marketing.edit', [$c, 'copy']), ['content' => 'Texto novo'])->assertSessionHas('success');
        $this->postJson(route('marketing.approve', $c), ['hash' => $seen, 'reviewed' => '1'])->assertStatus(422);
        $this->assertSame('review', $this->in($this->clinic, fn () => $c->fresh()->status));

        $this->approve($c);
        $this->get(route('marketing.show', $c))->assertOk()->assertSee('Gerar e baixar vídeo');
        $this->assertStringContainsString('Texto novo', $this->get(route('marketing.export', $c))->assertOk()->getContent());

        // Depois de aprovado, o conteúdo não muda mais.
        $this->putJson(route('marketing.edit', [$c, 'copy']), ['content' => 'Trocado'])->assertStatus(422);
        $this->postJson(route('marketing.images.store', $c), ['image' => UploadedFile::fake()->image('a.jpg')])->assertStatus(422);
        $this->postJson(route('marketing.change', $c), ['agent' => 'copy', 'feedback' => 'mude tudo'])->assertStatus(422);

        // Alteração direta no banco também bloqueia a saída.
        $this->in($this->clinic, fn () => $c->steps()->where('agent', 'copy')->update(['content' => 'Adulterado']));
        $this->getJson(route('marketing.export', $c))->assertStatus(422);
        $this->postJson(route('marketing.publish', $c))->assertStatus(422);

        foreach (['marketing.content_edited', 'marketing.campaign_approved'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'company_id' => $this->clinic['company']->id]);
        }
    }

    public function test_only_approvers_approve(): void
    {
        $c = $this->campaign();
        $hash = $this->in($this->clinic, fn () => $c->contentHash());

        $this->actingAs($this->userWithRole($this->clinic['company'], 'admin_filial'));
        $this->get(route('marketing.show', $c))->assertOk()->assertDontSee('Aprovar divulgação');
        $this->post(route('marketing.approve', $c), ['hash' => $hash, 'reviewed' => '1'])->assertForbidden();

        $this->actingAs($this->userWithRole($this->clinic['company'], 'recepcao'));
        $this->get(route('marketing.index'))->assertForbidden();
        $this->assertSame('review', $this->in($this->clinic, fn () => $c->fresh()->status));
    }

    public function test_each_company_has_its_own_marketing(): void
    {
        $mine = $this->campaign();
        $other = $this->createClinic('Clínica Beta');
        $this->setUpCompany($other, 'sk-ant-chave-da-beta-123456', 'Dermatologia');
        $this->writer->calls = [];
        $this->campaign($other);

        $sent = json_encode($this->writer->calls, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Dermatologia', $sent);
        $this->assertStringNotContainsString('cardiologia', $sent);
        $this->assertSame(['sk-ant-chave-da-beta-123456'], array_values(array_unique(array_column($this->writer->calls, 'key'))));
        $this->get(route('marketing.show', $mine))->assertNotFound();
        $this->post(route('marketing.approve', $mine), ['hash' => str_repeat('a', 64), 'reviewed' => '1'])->assertNotFound();
        $this->assertSame(1, $this->in($other, fn () => MarketingCampaign::query()->count()));
    }

    public function test_failure_is_shown_and_resumes_where_it_stopped(): void
    {
        $this->writer->reply = fn ($system) => str_contains($system, '{"cenas"') ? 'sem json' : null;
        $c = $this->campaign();
        $this->assertSame('failed', $c->status);
        $this->get(route('marketing.show', $c))->assertOk()->assertSee('roteiro de vídeo inválido')->assertSee('Continuar de onde parou');

        $this->writer->reply = null;
        $this->writer->calls = [];
        $this->post(route('marketing.retry', $c))->assertSessionHas('success');
        $this->assertSame('review', $this->in($this->clinic, fn () => $c->fresh()->status));
        $this->assertCount(3, $this->writer->calls); // vídeo, tráfego e organização; os prontos não são refeitos
    }

    public function test_change_request_redoes_only_that_agent(): void
    {
        $c = $this->campaign();
        $this->writer->calls = [];
        $this->post(route('marketing.change', $c), ['agent' => 'copy', 'feedback' => 'Fale do sábado'])->assertSessionHas('success');
        $this->assertCount(1, $this->writer->calls);
        $this->assertStringContainsString('Fale do sábado', $this->writer->calls[0]['prompt']);
        $this->assertStringContainsString('Entrega 2', $this->writer->calls[0]['prompt']);
        $this->assertSame('review', $this->in($this->clinic, fn () => $c->fresh()->status));

        $this->post(route('marketing.reject', $c), ['note' => 'Não gostei'])->assertSessionHas('success');
        $this->getJson(route('marketing.export', $c))->assertStatus(422);
        $this->post(route('marketing.change', $c), ['agent' => 'video', 'feedback' => 'Mais curto'])->assertSessionHas('success');
        $this->assertSame('review', $this->in($this->clinic, fn () => $c->fresh()->status));
    }

    public function test_duplicate_and_interrupted_jobs(): void
    {
        Queue::fake();
        $c = $this->campaign();
        $job = fn () => app()->call([new RunMarketingAgent($c->company_id, $c->id), 'handle']);
        $this->in($this->clinic, fn () => $c->steps()->where('agent', 'concorrentes')->update(['status' => 'running', 'started_at' => now()]));
        $job();
        $this->assertCount(0, $this->writer->calls);

        $this->in($this->clinic, fn () => $c->steps()->where('agent', 'concorrentes')->update(['started_at' => now()->subHour()]));
        $job();
        $this->assertCount(1, $this->writer->calls);

        $this->in($this->clinic, fn () => $c->steps()->where('agent', 'copy')->update(['status' => 'running', 'started_at' => now()]));
        (new RunMarketingAgent($c->company_id, $c->id))->failed(null);
        $this->assertSame('failed', $this->in($this->clinic, fn () => $c->fresh()->status));
    }

    public function test_daily_limit_is_per_company_and_ai_must_be_configured(): void
    {
        config(['marketing.daily_ai_calls' => 2]);
        $c = $this->campaign();
        $this->assertSame('failed', $c->status);
        $this->assertCount(2, $this->writer->calls);
        $this->get(route('marketing.show', $c))->assertSee('Limite diário');

        $other = $this->createClinic('Clínica Beta');
        $this->in($other, fn () => MarketingProfile::create(['offer' => 'x', 'region' => 'y']));
        config(['services.anthropic.key' => null]);
        $this->actingAs($other['admin'])->postJson(route('marketing.store'), ['title' => 'A', 'objective' => 'B', 'channels' => ['instagram']])->assertStatus(422)->assertJsonFragment(['message' => 'A IA ainda não tem chave configurada. Informe a chave em Atendimento IA.']);
    }

    public function test_video_script_photos_and_narration(): void
    {
        $c = $this->campaign();
        $this->put(route('marketing.edit', [$c, 'video']), ['cenas' => [['texto' => 'Nova cena', 'narracao' => 'Fala nova', 'segundos' => 5], ['texto' => '', 'segundos' => 3]], 'legenda' => 'L'])->assertSessionHasNoErrors();
        $video = $this->in($this->clinic, fn () => $c->steps()->where('agent', 'video')->first()->video());
        $this->assertSame([['texto' => 'Nova cena', 'narracao' => 'Fala nova', 'segundos' => 5]], $video['cenas']);

        $this->post(route('marketing.images.store', $c), ['image' => UploadedFile::fake()->image('foto.jpg', 50, 50)])->assertSessionHas('success');
        $this->postJson(route('marketing.images.store', $c), ['image' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')])->assertStatus(422);
        $image = $this->in($this->clinic, fn () => $c->images()->firstOrFail());
        $this->get(route('marketing.images.show', [$c, $image]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        config(['services.openai.key' => null]);
        $this->postJson(route('marketing.narration', [$c, 0]))->assertStatus(422);
        config(['services.openai.key' => 'sk-openai']);
        Http::fake(['api.openai.com/v1/audio/speech' => Http::response('MP3', 200)]);
        $this->assertSame('MP3', $this->post(route('marketing.narration', [$c, 0]))->assertOk()->getContent());
        $this->post(route('marketing.narration', [$c, 0]))->assertOk();
        Http::assertSentCount(1); // a segunda vez vem do arquivo guardado
        Http::assertSent(fn ($r) => $r['input'] === 'Fala nova' && $r['response_format'] === 'mp3');
        $this->postJson(route('marketing.narration', [$c, 9]))->assertNotFound();

        $this->delete(route('marketing.images.destroy', [$c, $image]))->assertSessionHas('success');
        Storage::disk('local')->assertMissing($image->path);
    }

    public function test_results_and_analysis_do_not_touch_the_approval(): void
    {
        $c = $this->campaign();
        $row = ['channel' => 'instagram', 'period_start' => '2027-01-01', 'period_end' => '2027-01-07', 'spend' => '300,00', 'clicks' => 100, 'leads' => 10];
        $this->postJson(route('marketing.results.store', $c), $row)->assertStatus(422);
        $this->approve($c);
        $this->postJson(route('marketing.analyze', $c))->assertStatus(422);
        $this->post(route('marketing.results.store', $c), $row)->assertSessionHas('success');
        $this->post(route('marketing.analyze', $c))->assertSessionHas('success');
        $this->assertStringContainsString('"spend_cents":30000', end($this->writer->calls)['prompt']);
        $this->get(route('marketing.show', $c))->assertOk()->assertSee('R$ 30,00')->assertSee('Análise dos resultados');
        $this->post(route('marketing.publish', $c), ['published_url' => 'javascript:alert(1)'])->assertSessionHasErrors('published_url');
        $this->post(route('marketing.publish', $c), ['published_url' => 'https://instagram.com/p/1'])->assertSessionHas('success');
        $this->assertSame('published', $this->in($this->clinic, fn () => $c->fresh()->status));
    }

    public function test_ai_text_is_rendered_without_html_or_unsafe_links(): void
    {
        $this->writer->reply = fn ($system) => str_contains($system, '{"cenas"') ? null : "<script>alert(1)</script> [x](javascript:alert(1)) ![i](https://mal.example/p.png)\n\nresultado garantido";
        $c = $this->campaign();
        $html = $this->get(route('marketing.show', $c))->assertOk()->assertSee('promessa ou garantia de resultado')->getContent();
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringNotContainsString('<img src="https://mal.example', $html);
    }

    public function test_video_parser_and_compliance_rules(): void
    {
        $this->assertNull(VideoScript::parse('nada'));
        $this->assertNull(VideoScript::parse('{"cenas":"x"}'));
        $v = VideoScript::parse('{"cenas":[{"texto":["x"]},{"texto":"ok","segundos":99}]}');
        $this->assertSame([['texto' => 'ok', 'narracao' => '', 'segundos' => 15]], $v['cenas']);
        $check = new ComplianceChecker;
        $this->assertCount(3, $check->check('Somos a melhor clínica, com antes e depois e 100% de sucesso'));
        $this->assertSame([], $check->check('Agende sua consulta de cardiologia.'));
    }

    public function test_claude_web_search_resumes_paused_turn_and_collects_sources(): void
    {
        $usage = ['input_tokens' => 10, 'output_tokens' => 5, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 0];
        $msg = fn (string $stop, array $content) => new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'msg', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => $stop, 'stop_sequence' => null, 'content' => $content, 'usage' => $usage]));
        $sent = [];
        $stack = HandlerStack::create(new MockHandler([
            $msg('pause_turn', [
                ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search', 'input' => ['query' => 'cardiologia']],
                ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => [['type' => 'web_search_result', 'url' => 'https://a.example', 'title' => 'A', 'encrypted_content' => 'x', 'page_age' => null]]],
            ]),
            $msg('end_turn', [['type' => 'text', 'text' => 'Relatório', 'citations' => [['type' => 'web_search_result_location', 'url' => 'https://a.example', 'title' => 'A', 'encrypted_index' => 'e', 'cited_text' => 'c']]]]),
            $msg('max_tokens', [['type' => 'text', 'text' => 'Pela met']]),
        ]));
        $stack->push(Middleware::history($sent));
        $provider = new ClaudeProvider(new Guzzle(['handler' => $stack]));
        $config = new AiConfig(['provider' => 'claude', 'api_key' => 'sk-ant-chave-de-teste-123456']);

        $r = $provider->compose($config, 'sistema', 'pedido', 5, fn () => null);
        $this->assertSame(['text' => 'Relatório', 'sources' => [['url' => 'https://a.example', 'title' => 'A']]], $r);
        $first = json_decode((string) $sent[0]['request']->getBody(), true);
        $this->assertSame(['type' => 'web_search_20260318', 'name' => 'web_search', 'max_uses' => 5, 'allowed_callers' => ['direct']], array_replace(['type' => 0, 'name' => 0, 'max_uses' => 0, 'allowed_callers' => 0], $first['tools'][0]));
        $second = json_decode((string) $sent[1]['request']->getBody(), true);
        $this->assertSame(['user', 'assistant'], array_column($second['messages'], 'role'));
        $this->assertSame('srvtoolu_1', $second['messages'][1]['content'][0]['id']);
        $this->assertSame('x', $second['messages'][1]['content'][1]['content'][0]['encrypted_content']);

        $this->expectException(AiProviderException::class); // texto cortado nunca vira entrega
        $provider->compose($config, 'sistema', 'pedido', 0, fn () => null);
    }

    public function test_openai_and_mock_writers(): void
    {
        Http::fake(['api.openai.com/v1/responses' => Http::response(['status' => 'completed', 'model' => 'm', 'usage' => ['input_tokens' => 1, 'output_tokens' => 2],
            'output' => [['type' => 'web_search_call'], ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Texto', 'annotations' => [['type' => 'url_citation', 'url' => 'https://b.example', 'title' => 'B']]]]]]])]);
        $r = app(OpenAiProvider::class)->compose(new AiConfig(['provider' => 'openai', 'model' => 'm', 'api_key' => 'k']), 's', 'p', 3, fn () => null);
        $this->assertSame(['text' => 'Texto', 'sources' => [['url' => 'https://b.example', 'title' => 'B']]], $r);
        Http::assertSent(fn ($q) => $q['tools'] === [['type' => 'web_search']]);

        $this->in($this->clinic, fn () => AiConfig::query()->first()->update(['provider' => 'mock']));
        $c = $this->campaign();
        $this->assertSame('review', $c->status);
        $this->get(route('marketing.show', $c))->assertOk()->assertSee('[MOCK]');
    }
}
