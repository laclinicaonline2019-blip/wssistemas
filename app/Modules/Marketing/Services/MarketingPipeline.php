<?php

namespace App\Modules\Marketing\Services;

use App\Core\Support\BusinessRuleViolation;
use App\Core\Tenancy\TenantContext;
use App\Modules\Ai\Models\AiConfig;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Providers\AiProviderException;
use App\Modules\Ai\Providers\ClaudeProvider;
use App\Modules\Ai\Providers\ContentWriter;
use App\Modules\Ai\Providers\MockLlmProvider;
use App\Modules\Ai\Providers\OpenAiProvider;
use App\Modules\Marketing\Jobs\RunMarketingAgent;
use App\Modules\Marketing\Models\MarketingCampaign;
use App\Modules\Marketing\Models\MarketingProfile;
use App\Modules\Marketing\Models\MarketingStep;
use App\Modules\Messaging\Services\NotificationCenter;
use App\Modules\Platform\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Conduz os agentes de uma campanha, um por vez, sempre com a IA e o limite diário da própria empresa. */
class MarketingPipeline
{
    public function __construct(private readonly TenantContext $context, private readonly MarketingAgents $agents, private readonly NotificationCenter $notifications) {}

    /** Configuração de IA da empresa (a mesma do Atendimento IA) ou, se não houver, o padrão com a chave da plataforma. */
    public function config(): AiConfig
    {
        return AiConfig::query()->first() ?? new AiConfig;
    }

    public function assertReady(): void
    {
        $config = $this->config();
        if ($config->provider !== 'mock' && ! $config->apiKey()) {
            throw new BusinessRuleViolation('A IA ainda não tem chave configurada. Informe a chave em Atendimento IA.', 'ai_not_configured');
        }
    }

    public function dispatch(MarketingCampaign $campaign): void
    {
        RunMarketingAgent::dispatch($campaign->company_id, $campaign->id)->afterCommit();
    }

    public function runNext(string $campaignId): void
    {
        $step = $this->claim($campaignId);
        if (! $step) {
            return;
        }
        $campaign = MarketingCampaign::query()->findOrFail($campaignId);

        try {
            $result = $this->generate($campaign, $step);
            // Só grava se a etapa ainda for desta execução (não foi refeita nesse meio-tempo).
            $saved = MarketingStep::query()->whereKey($step->id)->where('status', 'running')->where('started_at', $step->started_at)
                ->update(['status' => 'done', 'content' => $result['text'], 'sources' => json_encode($result['sources']), 'feedback' => null, 'error' => null, 'finished_at' => now()]);
            if (! $saved) {
                return;
            }
        } catch (Throwable $e) {
            if (! $e instanceof AiProviderException && ! $e instanceof BusinessRuleViolation) {
                report($e);
            }
            $message = $e instanceof AiProviderException || $e instanceof BusinessRuleViolation ? $e->getMessage() : 'Erro inesperado. Tente novamente.';
            $this->fail($campaign, $step, $message);

            return;
        }

        if ($step->agent === 'resultados') {
            $this->notify($campaign, 'Análise dos resultados pronta', 'marketing.visualizar');

            return;
        }
        if ($campaign->steps()->where('status', '!=', 'done')->where('agent', '!=', 'resultados')->exists()) {
            $this->dispatch($campaign);

            return;
        }
        if (MarketingCampaign::query()->whereKey($campaign->id)->where('status', 'generating')->update(['status' => 'review', 'updated_at' => now()])) {
            $this->notify($campaign, 'Campanha aguardando aprovação', 'marketing.aprovar', 'warning');
        }
    }

    /** Processo interrompido (tempo esgotado): a etapa em andamento vira falha e pode ser refeita. */
    public function abort(string $campaignId): void
    {
        $campaign = MarketingCampaign::query()->find($campaignId);
        $step = $campaign?->steps()->where('status', 'running')->first();
        if ($step) {
            $this->fail($campaign, $step, 'A IA demorou mais que o permitido. Tente novamente.');
        }
    }

    /** Conta uma chamada no limite diário da empresa. */
    public function consumeQuota(): void
    {
        $key = 'marketing-ai:'.$this->context->companyId().':'.now('America/Sao_Paulo')->toDateString();
        if (! RateLimiter::attempt($key, max(1, (int) config('marketing.daily_ai_calls')), fn () => true, 86400)) {
            throw new BusinessRuleViolation('Limite diário de uso da IA em marketing atingido. Tente novamente amanhã.', 'marketing_daily_limit');
        }
    }

    /** @param array<string, mixed> $usage */
    public function recordUsage(array $usage): void
    {
        AiRequest::create(array_intersect_key($usage, array_flip(['provider', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'stop_reason', 'latency_ms', 'error'])));
    }

    private function claim(string $campaignId): ?MarketingStep
    {
        return DB::transaction(function () use ($campaignId) {
            $campaign = MarketingCampaign::query()->whereKey($campaignId)->lockForUpdate()->first();
            if (! $campaign) {
                return null;
            }
            $steps = $campaign->steps()->get();
            if ($steps->contains(fn ($s) => $s->status === 'running' && ! $s->isStale())) {
                return null;
            }
            $step = $steps->first(fn ($s) => in_array($s->status, ['pending', 'running'], true));
            // Conteúdo da campanha só muda enquanto ela está em geração — nunca depois de aprovada.
            if (! $step || ($step->agent !== 'resultados' && $campaign->status !== 'generating')) {
                return null;
            }
            $step->forceFill(['status' => 'running', 'started_at' => now()->startOfSecond(), 'finished_at' => null, 'error' => null])->save();

            return $step;
        });
    }

    /** @return array{text: string, sources: array} */
    private function generate(MarketingCampaign $campaign, MarketingStep $step): array
    {
        $profile = MarketingProfile::query()->first() ?? throw new BusinessRuleViolation('Preencha o perfil de marketing da empresa.', 'marketing_profile');
        $this->assertReady();
        $this->consumeQuota();
        $config = $this->config();

        $result = $this->writer($config)->compose($config, $this->agents->system($step->agent),
            $this->agents->prompt($step->agent, Company::query()->findOrFail($campaign->company_id), $profile, $campaign, $step->feedback, $step->asText()),
            $step->agent === 'concorrentes' ? max(0, (int) config('marketing.web_searches')) : 0, fn (array $u) => $this->recordUsage($u));

        if ($step->agent === 'video') {
            $video = VideoScript::parse($result['text']) ?? throw new AiProviderException('A IA devolveu um roteiro de vídeo inválido. Tente novamente.');
            $result['text'] = json_encode($video, JSON_UNESCAPED_UNICODE);
        }

        return $result;
    }

    private function writer(AiConfig $config): ContentWriter
    {
        return match ($config->provider) {
            'claude' => app(ClaudeProvider::class),
            'openai' => app(OpenAiProvider::class),
            default => app(MockLlmProvider::class),
        };
    }

    private function fail(MarketingCampaign $campaign, MarketingStep $step, string $message): void
    {
        MarketingStep::query()->whereKey($step->id)->where('status', 'running')->update(['status' => 'failed', 'error' => mb_substr($message, 0, 500), 'finished_at' => now()]);
        if ($step->agent !== 'resultados') {
            MarketingCampaign::query()->whereKey($campaign->id)->where('status', 'generating')->update(['status' => 'failed', 'updated_at' => now()]);
        }
        $this->notify($campaign, 'Agente de marketing parou: '.MarketingAgents::LABELS[$step->agent], 'marketing.gerenciar', 'warning');
    }

    private function notify(MarketingCampaign $campaign, string $title, string $permission, string $level = 'info'): void
    {
        $this->notifications->notify('marketing', $title, $campaign->title, route('marketing.show', $campaign, false), permission: $permission, level: $level);
    }
}
