<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\PlatformSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Ponto ÚNICO de acesso aos fornecedores de IA (Groq, OpenAI, Gemini, Anthropic, DeepSeek).
 *
 *  - fornecedor principal → secundário quando o principal falha (fora do ar, limite 429, demora, chave recusada);
 *  - pausa automática de um fornecedor após falhas seguidas (ou pelo tempo pedido pelo 429) — evita requisições
 *    e cobranças em excesso; sem nenhum fornecedor disponível o sistema segue só com as regras (sem erro ao cliente);
 *  - tempo máximo de espera por chamada, sem novas tentativas no mesmo fornecedor;
 *  - registro de tokens, custo estimado, situação e código de erro — NUNCA o texto enviado/recebido nem a chave;
 *  - texto livre mascarado (documentos, e-mails, telefones) antes de sair (LGPD).
 * Sem configuração no painel, usa a chave da Anthropic do .env (compatibilidade com a 1.1.8).
 */
class AiGateway
{
    public const ON = 'ai.enabled';

    public const PRIMARY = 'ai.primary';

    public const SECONDARY = 'ai.secondary';

    public const USD_BRL = 'ai.usd_brl';

    public const DAILY_CAP = 'ai.daily_cap_brl';

    private static ?bool $tables = null;

    /** Chamadas desta requisição (para o simulador do painel). @var list<array> */
    public static array $trace = [];

    /** 1.1.18: chave geral da IA EXTERNA (painel do proprietário → Inteligência Artificial). Padrão: DESLIGADA. */
    public const EXTERNAL_KEY = 'ia.externa_ativa';

    private static ?bool $external = null;

    public static function externalEnabled(): bool
    {
        if (self::$external === null) {
            try {
                self::$external = self::tablesReady() && PlatformSetting::get(self::EXTERNAL_KEY, false) === true;
            } catch (\Throwable) {
                self::$external = false;
            }
        }

        return self::$external;
    }

    public static function setExternal(bool $on): void
    {
        PlatformSetting::put(self::EXTERNAL_KEY, $on);
        self::$external = null;
    }

    /** Há algum fornecedor utilizável agora? (1.1.18: só com a IA externa ligada no painel) */
    public function available(): bool
    {
        return config('wsf.ai.mode') !== 'off' && self::externalEnabled() && $this->chain() !== [];
    }

    /**
     * @return array{text:string, input_tokens:int, output_tokens:int, stop_reason:?string, provider:string, model:string}|null
     */
    public function chat(string $feature, ?string $accountId, ?string $system, string $user, int $maxTokens, ?array $schema = null): ?array
    {
        if (config('wsf.ai.mode') === 'off' || ! self::externalEnabled() || $this->overDailyCap()) {
            return null;   // 1.1.18: IA externa desligada → o assistente funciona só com as regras próprias
        }
        $user = AiPrivacy::mask($user);
        $fallback = false;
        foreach ($this->chain() as $p) {
            $r = $this->callProvider($p, $feature, $accountId, $system, $user, $maxTokens, $schema, $fallback);
            if ($r !== null) {
                return $r;
            }
            $fallback = true;
        }

        return null;
    }

    /** Teste de conexão do painel: chamada mínima ("responda OK") a UM fornecedor, com o resultado legível. */
    public function test(string $code): array
    {
        $p = $this->provider($code);
        if (! $p || ! $p['key']) {
            return ['ok' => false, 'info' => 'Chave não cadastrada (ou ilegível após troca da APP_KEY — cadastre de novo).'];
        }
        Cache::forget('ai:pause:'.$code);
        Cache::forget('ai:fails:'.$code);
        $t0 = microtime(true);
        $r = $this->callProvider($p, 'teste', null, 'Responda apenas com a palavra OK.', 'Teste de conexão.', 256, null, false, $err);
        $ms = (int) round((microtime(true) - $t0) * 1000);
        $info = $r ? 'OK — '.$p['model'].' respondeu em '.$ms.' ms ('.$r['input_tokens'].'+'.$r['output_tokens'].' tokens).' : 'Falhou — '.($err ?? 'sem resposta').'.';
        if (self::tablesReady()) {
            AiProvider::query()->whereKey($code)->update(['last_test_at' => now(), 'last_test_ok' => (bool) $r, 'last_test_info' => mb_substr($info, 0, 190)]);
        }

        return ['ok' => (bool) $r, 'info' => $info];
    }

    /**
     * Ordem de uso: principal e secundário ativos, com chave e fora de pausa.
     *
     * @return list<array{code:string, key:string, model:string, price_in:float, price_out:float}>
     */
    public function chain(): array
    {
        if (! self::tablesReady() || ! $this->hasPanelConfig()) {
            return $this->legacy();
        }
        if (! (bool) PlatformSetting::get(self::ON, true)) {
            return [];
        }
        $out = [];
        foreach (array_unique(array_filter([PlatformSetting::get(self::PRIMARY), PlatformSetting::get(self::SECONDARY)])) as $code) {
            $p = $this->provider((string) $code);
            if ($p && $p['enabled'] && $p['key'] && ! Cache::has('ai:pause:'.$code)) {
                $out[] = $p;
            }
        }

        return $out;
    }

    /** Configuração de um fornecedor (chave já decifrada, só em memória). */
    public function provider(string $code): ?array
    {
        if (! AiCatalog::has($code) || ! self::tablesReady()) {
            return null;
        }
        $row = AiProvider::query()->find($code);
        if (! $row) {
            return null;
        }

        return ['code' => $code, 'enabled' => $row->enabled, 'key' => $row->keyOrNull(), 'model' => $row->model ?: AiCatalog::get($code)['default_model'],
            'price_in' => (float) $row->price_in_usd, 'price_out' => (float) $row->price_out_usd];
    }

    public static function paused(string $code): bool
    {
        return Cache::has('ai:pause:'.$code);
    }

    public static function tablesReady(): bool
    {
        try {
            return self::$tables ??= Schema::hasTable('ai_providers') && Schema::hasTable('ai_usage_logs') && Schema::hasTable('plan_ai_prices') && Schema::hasTable('subscription_ai');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function resetCache(): void
    {
        self::$tables = null;
        self::$external = null;
    }

    // ------------------------------------------------------------------ interno

    private function hasPanelConfig(): bool
    {
        return PlatformSetting::get(self::PRIMARY) !== null;
    }

    /** Compatibilidade: sem fornecedor escolhido no painel, a chave da Anthropic do .env (como até a 1.1.8). */
    private function legacy(): array
    {
        $key = (string) config('services.anthropic.key');

        return $key === '' ? [] : [['code' => 'anthropic', 'enabled' => true, 'key' => $key, 'model' => (string) config('services.anthropic.model'), 'price_in' => 0.0, 'price_out' => 0.0, 'legacy' => true]];
    }

    private function callProvider(array $p, string $feature, ?string $accountId, ?string $system, string $user, int $maxTokens, ?array $schema, bool $fallback, ?string &$err = null): ?array
    {
        $t0 = microtime(true);
        $driver = AiCatalog::get($p['code'])['driver'];
        try {
            $r = match ($driver) {
                'openai' => $this->openAi($p, $system, $user, $maxTokens, $schema),
                'gemini' => $this->gemini($p, $system, $user, $maxTokens, $schema),
                'anthropic' => $this->anthropic($p, $system, $user, $maxTokens, $schema),
            };
        } catch (AiFailure $e) {
            $err = $e->getMessage();
            $this->failed($p['code'], $e);
            $this->log($p, $feature, $accountId, $e->status, $e->codeName, $e->http, 0, 0, $t0, $fallback);

            return null;
        }
        if ($schema && json_decode($r['text'], true) === null) {
            $err = 'resposta fora do formato pedido';
            $this->log($p, $feature, $accountId, 'invalido', 'json_invalido', 200, $r['input_tokens'], $r['output_tokens'], $t0, $fallback);

            return null;
        }
        Cache::forget('ai:fails:'.$p['code']);
        $this->log($p, $feature, $accountId, 'ok', null, 200, $r['input_tokens'], $r['output_tokens'], $t0, $fallback);

        return $r + ['provider' => $p['code'], 'model' => $p['model']];
    }

    /** OpenAI, Groq e DeepSeek (mesmo formato "chat/completions"). */
    private function openAi(array $p, ?string $system, string $user, int $maxTokens, ?array $schema): array
    {
        $cat = AiCatalog::get($p['code']);
        $messages = [];
        if ($system || $schema) {
            $messages[] = ['role' => 'system', 'content' => trim(($system ?? '').($schema ? "\n\nResponda SOMENTE com um objeto JSON válido neste esquema:\n".json_encode($schema, JSON_UNESCAPED_UNICODE) : ''))];
        }
        $messages[] = ['role' => 'user', 'content' => $user];
        $body = ['model' => $p['model'], 'messages' => $messages, $cat['tokens_param'] => $maxTokens];
        if ($schema) {
            $body['response_format'] = $cat['json'] === 'schema' ? ['type' => 'json_schema', 'json_schema' => ['name' => 'resposta', 'schema' => $schema]] : ['type' => 'json_object'];
        }
        if (str_starts_with($p['model'], 'openai/gpt-oss') || preg_match('/^(gpt-5|o\d)/', $p['model'])) {
            $body['reasoning_effort'] = 'low';   // modelos com raciocínio: menos tokens e menos demora
            $body[$cat['tokens_param']] = max($maxTokens, 1024);
        }
        $j = $this->post(AiCatalog::baseUrl($p['code']).'/chat/completions', ['Authorization' => 'Bearer '.$p['key']], $body);
        $text = (string) ($j['choices'][0]['message']['content'] ?? '');

        return ['text' => self::stripFences($text), 'input_tokens' => (int) ($j['usage']['prompt_tokens'] ?? 0), 'output_tokens' => (int) ($j['usage']['completion_tokens'] ?? 0),
            'stop_reason' => match ($j['choices'][0]['finish_reason'] ?? null) {
                'length' => 'max_tokens', 'content_filter' => 'refusal', default => 'end_turn'
            }];
    }

    private function gemini(array $p, ?string $system, string $user, int $maxTokens, ?array $schema): array
    {
        $body = ['contents' => [['role' => 'user', 'parts' => [['text' => $user]]]], 'generationConfig' => ['maxOutputTokens' => $maxTokens]];
        $sys = trim(($system ?? '').($schema ? "\n\nResponda SOMENTE com um objeto JSON válido neste esquema:\n".json_encode($schema, JSON_UNESCAPED_UNICODE) : ''));
        if ($sys !== '') {
            $body['systemInstruction'] = ['parts' => [['text' => $sys]]];
        }
        if ($schema) {
            $body['generationConfig']['responseMimeType'] = 'application/json';
        }
        if (str_contains($p['model'], 'flash')) {
            $body['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
        }
        $j = $this->post(AiCatalog::baseUrl('gemini').'/models/'.rawurlencode($p['model']).':generateContent', ['x-goog-api-key' => $p['key']], $body);
        $text = implode('', array_map(fn ($part) => (string) ($part['text'] ?? ''), (array) ($j['candidates'][0]['content']['parts'] ?? [])));
        $u = $j['usageMetadata'] ?? [];

        return ['text' => self::stripFences($text), 'input_tokens' => (int) ($u['promptTokenCount'] ?? 0), 'output_tokens' => (int) ($u['candidatesTokenCount'] ?? 0) + (int) ($u['thoughtsTokenCount'] ?? 0),
            'stop_reason' => match ($j['candidates'][0]['finishReason'] ?? null) {
                'MAX_TOKENS' => 'max_tokens', 'SAFETY', 'PROHIBITED_CONTENT' => 'refusal', default => 'end_turn'
            }];
    }

    private function anthropic(array $p, ?string $system, string $user, int $maxTokens, ?array $schema): array
    {
        $client = new Client(apiKey: $p['key'], authToken: '', baseUrl: AiCatalog::baseUrl('anthropic'),
            requestOptions: ['timeout' => (float) config('wsf.ai.timeout', 20), 'maxRetries' => 0]);
        try {
            $outputConfig = ['effort' => (string) config('wsf.ai.effort', 'low')];
            if ($schema) {
                $outputConfig['format'] = ['type' => 'json_schema', 'schema' => $schema];
            }
            $response = $client->beta->messages->create(maxTokens: $maxTokens, messages: [['role' => 'user', 'content' => $user]], model: $p['model'],
                outputConfig: $outputConfig, system: $system);
        } catch (APIStatusException $e) {
            throw AiFailure::fromHttp((int) $e->status, mb_substr($e->getMessage(), 0, 200));
        } catch (APIConnectionException) {
            throw new AiFailure('sem resposta do fornecedor (tempo esgotado ou sem conexão)', 'erro', 'tempo_esgotado', null);
        }
        $text = '';
        foreach ($response->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return ['text' => $text, 'input_tokens' => (int) $response->usage->inputTokens, 'output_tokens' => (int) $response->usage->outputTokens, 'stop_reason' => $response->stopReason];
    }

    private function post(string $url, array $headers, array $body): array
    {
        try {
            $r = Http::withHeaders($headers)->acceptJson()->asJson()->timeout((int) config('wsf.ai.timeout', 20))->connectTimeout(8)->post($url, $body);
        } catch (ConnectionException) {
            throw new AiFailure('sem resposta do fornecedor (tempo esgotado ou sem conexão)', 'erro', 'tempo_esgotado', null);
        }
        if (! $r->successful()) {
            $msg = (string) ($r->json('error.message') ?? $r->json('message') ?? $r->json('0.error.message') ?? '');
            $f = AiFailure::fromHttp($r->status(), mb_substr($msg, 0, 200));
            if ($r->status() === 429) {
                $f->retryAfter = (int) ($r->header('Retry-After') ?: 0);
            }
            throw $f;
        }

        return (array) $r->json();
    }

    /** Pausa automática: 429 → pelo tempo pedido (30 s a 10 min); chave recusada → 10 min; N falhas seguidas → alguns minutos. */
    private function failed(string $code, AiFailure $e): void
    {
        if ($e->codeName === 'limite_taxa') {
            Cache::put('ai:pause:'.$code, 1, now()->addSeconds(max(30, min(600, $e->retryAfter ?: 60))));

            return;
        }
        if ($e->codeName === 'chave_recusada') {
            Cache::put('ai:pause:'.$code, 1, now()->addMinutes(10));

            return;
        }
        $n = (int) Cache::get('ai:fails:'.$code, 0) + 1;
        Cache::put('ai:fails:'.$code, $n, now()->addMinutes(30));
        if ($n >= (int) config('wsf.ai.pause_after_failures', 3)) {
            Cache::put('ai:pause:'.$code, 1, now()->addMinutes((int) config('wsf.ai.pause_minutes', 5)));
            Cache::forget('ai:fails:'.$code);
            Log::warning('IA: fornecedor pausado após falhas seguidas', ['fornecedor' => $code]);
        }
    }

    private function log(array $p, string $feature, ?string $accountId, string $status, ?string $code, ?int $http, int $in, int $out, float $t0, bool $fallback): void
    {
        if (! self::tablesReady()) {
            return;
        }
        self::$trace[] = ['provider' => $p['code'], 'model' => $p['model'], 'feature' => $feature, 'status' => $status, 'error_code' => $code, 'http' => $http,
            'input_tokens' => $in, 'output_tokens' => $out, 'cost_usd_micros' => (int) round(($in * $p['price_in'] + $out * $p['price_out'])), 'ms' => (int) round((microtime(true) - $t0) * 1000), 'fallback' => $fallback];
        try {
            $cost = (int) round(($in * $p['price_in'] + $out * $p['price_out']));   // US$/1M tokens × tokens = micro-US$
            AiUsageLog::query()->create(['account_id' => $accountId, 'provider' => $p['code'], 'model' => mb_substr($p['model'], 0, 120), 'feature' => $feature,
                'status' => $status, 'error_code' => $code, 'http' => $http, 'input_tokens' => $in, 'output_tokens' => $out, 'cost_usd_micros' => $cost,
                'ms' => (int) round((microtime(true) - $t0) * 1000), 'fallback' => $fallback]);
        } catch (\Throwable $e) {
            Log::warning('IA: registro de uso não gravado', ['erro' => class_basename($e)]);
        }
    }

    /** Teto diário opcional (R$ estimados, todos os clientes). 0 = sem teto. */
    private function overDailyCap(): bool
    {
        if (! self::tablesReady()) {
            return false;
        }
        $cap = (float) PlatformSetting::get(self::DAILY_CAP, 0);
        if ($cap <= 0) {
            return false;
        }
        $usd = AiUsageLog::query()->where('created_at', '>=', today())->sum('cost_usd_micros') / 1_000_000;

        return $usd * (float) PlatformSetting::get(self::USD_BRL, 5.5) >= $cap;
    }

    public static function stripFences(string $text): string
    {
        $t = trim($text);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $t, $m)) {
            return $m[1];
        }

        return $t;
    }
}
