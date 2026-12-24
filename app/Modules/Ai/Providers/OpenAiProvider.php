<?php

namespace App\Modules\Ai\Providers;

use App\Modules\Ai\Models\AiConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * ChatGPT (OpenAI) — Chat Completions com "function calling".
 * POST {base}/chat/completions; ferramentas como {type: function, function: {name, description, parameters}};
 * resposta com tool_calls → mensagens {role: tool, tool_call_id, content}. O modelo é escolhido
 * pela clínica (sem padrão fixo — os nomes de modelo da OpenAI mudam com frequência).
 */
class OpenAiProvider implements ContentWriter, LlmProvider
{
    public const MAX_STEPS = 8;

    public function run(AiConfig $config, string $staticSystem, string $dynamicContext, array $history, array $tools, callable $execute, callable $onRequest): AgentResult
    {
        $key = $config->apiKey();
        $model = $config->modelName();
        if (! $key || ! $model) {
            throw new AiProviderException('Chave da API da OpenAI ou modelo não configurados.');
        }

        $messages = [['role' => 'system', 'content' => $staticSystem."\n\n".$dynamicContext]];
        foreach ($history as $m) {
            $messages[] = ['role' => $m['role'], 'content' => $m['text']];
        }
        $toolDefs = array_map(fn ($t) => ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema']]], $tools);

        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            $started = microtime(true);
            try {
                $response = Http::withToken($key)->acceptJson()->asJson()->timeout(60)->retry(2, 1000, throw: false)
                    ->post(rtrim((string) config('services.openai.base_url'), '/').'/chat/completions', [
                        'model' => $model, 'messages' => $messages, 'max_completion_tokens' => 4096,
                    ] + ($toolDefs ? ['tools' => $toolDefs, 'tool_choice' => 'auto'] : []));
            } catch (ConnectionException $e) {
                $onRequest(['provider' => 'openai', 'model' => $model, 'latency_ms' => (int) ((microtime(true) - $started) * 1000), 'error' => 'conexão']);
                throw new AiProviderException('Sem conexão com a API da OpenAI.', 0, $e);
            }

            if (! $response->successful()) {
                $error = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());
                $onRequest(['provider' => 'openai', 'model' => $model, 'latency_ms' => (int) ((microtime(true) - $started) * 1000), 'error' => mb_substr($error, 0, 500)]);
                throw new AiProviderException('OpenAI recusou a chamada: '.mb_substr($error, 0, 200));
            }

            $choice = $response->json('choices.0');
            $finish = (string) ($choice['finish_reason'] ?? '');
            $onRequest([
                'provider' => 'openai', 'model' => (string) $response->json('model', $model), 'input_tokens' => (int) $response->json('usage.prompt_tokens'),
                'output_tokens' => (int) $response->json('usage.completion_tokens'), 'cache_read_tokens' => (int) $response->json('usage.prompt_tokens_details.cached_tokens'),
                'stop_reason' => $finish, 'latency_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);

            $message = $choice['message'] ?? [];
            if (! empty($message['refusal'])) {
                return new AgentResult('', 'refusal', refused: true);
            }
            if (empty($message['tool_calls'])) {
                return new AgentResult(trim((string) ($message['content'] ?? '')), $finish);
            }

            $messages[] = ['role' => 'assistant', 'content' => $message['content'] ?? null, 'tool_calls' => $message['tool_calls']];
            foreach ($message['tool_calls'] as $call) {
                $input = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                $out = is_array($input) ? $execute((string) $call['function']['name'], $input) : ['error' => 'Argumentos inválidos (JSON).'];
                $messages[] = ['role' => 'tool', 'tool_call_id' => $call['id'], 'content' => json_encode($out, JSON_UNESCAPED_UNICODE)];
            }
        }

        return new AgentResult('', 'max_steps');
    }

    /** Texto longo pela Responses API (POST {base}/responses), com a ferramenta web_search quando pedida. */
    public function compose(AiConfig $config, string $system, string $prompt, int $webSearches, callable $onRequest): array
    {
        $key = $config->apiKey();
        $model = $config->modelName();
        if (! $key || ! $model) {
            throw new AiProviderException('Chave da API da OpenAI ou modelo não configurados.');
        }
        $started = microtime(true);
        try {
            $r = Http::withToken($key)->acceptJson()->asJson()->timeout(280)
                ->post(rtrim((string) config('services.openai.base_url'), '/').'/responses', [
                    'model' => $model, 'instructions' => $system, 'input' => $prompt, 'max_output_tokens' => 16000, 'store' => false,
                ] + ($webSearches > 0 ? ['tools' => [['type' => 'web_search']]] : []));
        } catch (ConnectionException $e) {
            $onRequest(['provider' => 'openai', 'model' => $model, 'latency_ms' => (int) ((microtime(true) - $started) * 1000), 'error' => 'conexão']);
            throw new AiProviderException('Sem conexão com a API da OpenAI.', 0, $e);
        }

        $error = $r->successful() ? null : (string) ($r->json('error.message') ?? 'HTTP '.$r->status());
        $onRequest(['provider' => 'openai', 'model' => (string) $r->json('model', $model), 'input_tokens' => (int) $r->json('usage.input_tokens'), 'output_tokens' => (int) $r->json('usage.output_tokens'),
            'stop_reason' => mb_substr((string) $r->json('status'), 0, 40), 'latency_ms' => (int) ((microtime(true) - $started) * 1000), 'error' => $error ? mb_substr($error, 0, 500) : null]);
        if ($error) {
            throw new AiProviderException('OpenAI recusou a chamada: '.mb_substr($error, 0, 200));
        }

        $text = '';
        $sources = [];
        foreach ($r->json('output') ?? [] as $item) {
            foreach (($item['type'] ?? '') === 'message' ? ($item['content'] ?? []) : [] as $part) {
                $text .= ($part['type'] ?? '') === 'output_text' ? $part['text'] : '';
                foreach ($part['annotations'] ?? [] as $a) {
                    if (($a['type'] ?? '') === 'url_citation' && preg_match('#^https?://#i', (string) ($a['url'] ?? ''))) {
                        $sources[$a['url']] = ['url' => $a['url'], 'title' => mb_substr((string) (($a['title'] ?? '') ?: $a['url']), 0, 200)];
                    }
                }
            }
        }
        if ($r->json('status') !== 'completed' || trim($text) === '') {
            throw new AiProviderException('A IA não concluiu o texto.');
        }

        return ['text' => trim($text), 'sources' => array_slice(array_values($sources), 0, 20)];
    }

    /** Imagem (image_url em data URL) ou PDF (file) + response_format json_schema estrito. */
    public function extractDocument(AiConfig $config, string $instructions, string $bytes, string $mime, array $schema, callable $onRequest): array
    {
        $key = $config->apiKey();
        $model = $config->modelName();
        if (! $key || ! $model) {
            throw new AiProviderException('Chave da API da OpenAI ou modelo não configurados.');
        }
        $dataUrl = 'data:'.$mime.';base64,'.base64_encode($bytes);
        $part = $mime === 'application/pdf'
            ? ['type' => 'file', 'file' => ['filename' => 'documento.pdf', 'file_data' => $dataUrl]]
            : ['type' => 'image_url', 'image_url' => ['url' => $dataUrl]];
        $started = microtime(true);

        try {
            $r = Http::withToken($key)->acceptJson()->asJson()->timeout(90)->retry(2, 1000, throw: false)
                ->post(rtrim((string) config('services.openai.base_url'), '/').'/chat/completions', [
                    'model' => $model, 'max_completion_tokens' => 8000,
                    'messages' => [['role' => 'system', 'content' => $instructions], ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Transcreva e organize este documento conforme as regras.'], $part]]],
                    'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'documento', 'strict' => true, 'schema' => $schema]],
                ]);
        } catch (ConnectionException $e) {
            $onRequest(['provider' => 'openai', 'model' => $model, 'latency_ms' => (int) ((microtime(true) - $started) * 1000), 'error' => 'conexão']);
            throw new AiProviderException('Sem conexão com a API da OpenAI.', 0, $e);
        }

        $error = $r->successful() ? null : (string) ($r->json('error.message') ?? 'HTTP '.$r->status());
        $onRequest(['provider' => 'openai', 'model' => (string) $r->json('model', $model), 'input_tokens' => (int) $r->json('usage.prompt_tokens'),
            'output_tokens' => (int) $r->json('usage.completion_tokens'), 'stop_reason' => (string) $r->json('choices.0.finish_reason'),
            'latency_ms' => (int) ((microtime(true) - $started) * 1000), 'error' => $error ? mb_substr($error, 0, 500) : null]);
        if ($error) {
            throw new AiProviderException('OpenAI não leu o documento: '.mb_substr($error, 0, 200));
        }
        if ($r->json('choices.0.message.refusal')) {
            throw new AiProviderException('A IA recusou ler o documento.');
        }
        $data = json_decode((string) $r->json('choices.0.message.content'), true);

        return is_array($data) ? $data : throw new AiProviderException('A IA devolveu um formato inválido.');
    }
}
