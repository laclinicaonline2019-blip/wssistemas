<?php

namespace App\Modules\Marketing\Services;

use App\Core\Support\BusinessRuleViolation;
use App\Modules\Ai\Models\AiConfig;
use App\Modules\Marketing\Models\MarketingCampaign;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Narração das cenas por voz de IA (OpenAI: POST {base}/audio/speech → MP3). O áudio fica guardado
 * na pasta privada da campanha: a mesma fala não é cobrada duas vezes.
 */
class Narrator
{
    public function __construct(private readonly MarketingPipeline $pipeline) {}

    public function available(AiConfig $config): bool
    {
        return $config->provider !== 'mock' && (bool) $config->transcriptionKey();
    }

    public function speak(MarketingCampaign $campaign, string $text): string
    {
        $config = $this->pipeline->config();
        if (! $this->available($config)) {
            throw new BusinessRuleViolation('A narração precisa de uma chave da OpenAI (Atendimento IA → Chave da OpenAI para áudio).', 'narration_not_configured');
        }
        $model = (string) config('marketing.tts_model');
        $voice = (string) config('marketing.tts_voice');
        $path = "companies/{$campaign->company_id}/marketing/{$campaign->id}/voz-".hash('sha256', "{$model}|{$voice}|{$text}").'.mp3';
        $disk = Storage::disk(CampaignService::DISK);
        if ($disk->exists($path)) {
            return (string) $disk->get($path);
        }

        $this->pipeline->consumeQuota();
        $started = microtime(true);
        try {
            $r = Http::withToken($config->transcriptionKey())->asJson()->timeout(60)
                ->post(rtrim((string) config('services.openai.base_url'), '/').'/audio/speech', ['model' => $model, 'voice' => $voice, 'input' => $text, 'response_format' => 'mp3']);
        } catch (ConnectionException) {
            throw new BusinessRuleViolation('Sem conexão com a OpenAI (narração).', 'narration_failed');
        }
        $error = $r->successful() ? null : mb_substr((string) ($r->json('error.message') ?? 'HTTP '.$r->status()), 0, 500);
        $this->pipeline->recordUsage(['provider' => 'openai', 'model' => $model, 'stop_reason' => 'speech', 'latency_ms' => (int) ((microtime(true) - $started) * 1000), 'error' => $error]);
        if ($error) {
            throw new BusinessRuleViolation('A OpenAI recusou a narração: '.mb_substr($error, 0, 200), 'narration_failed');
        }
        $disk->put($path, $r->body());

        return $r->body();
    }
}
