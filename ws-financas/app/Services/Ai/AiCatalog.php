<?php

namespace App\Services\Ai;

/**
 * Fornecedores suportados. Endereços fixos no código (a chave nunca vai para outro destino); modelos sugeridos podem ser
 * trocados por qualquer nome que o fornecedor aceite. Preços: o proprietário informa no painel (variam com o tempo).
 */
final class AiCatalog
{
    public const PROVIDERS = [
        'groq' => ['name' => 'Groq', 'driver' => 'openai', 'base_url' => 'https://api.groq.com/openai/v1', 'tokens_param' => 'max_completion_tokens', 'json' => 'schema',
            'models' => ['openai/gpt-oss-20b', 'openai/gpt-oss-120b', 'llama-3.3-70b-versatile', 'llama-3.1-8b-instant'], 'default_model' => 'openai/gpt-oss-20b',
            'keys_url' => 'https://console.groq.com/keys', 'prices_url' => 'https://groq.com/pricing', 'region' => 'Estados Unidos'],
        'openai' => ['name' => 'OpenAI', 'driver' => 'openai', 'base_url' => 'https://api.openai.com/v1', 'tokens_param' => 'max_completion_tokens', 'json' => 'schema',
            'models' => ['gpt-5-mini', 'gpt-5-nano', 'gpt-4.1-mini', 'gpt-4o-mini'], 'default_model' => 'gpt-5-mini',
            'keys_url' => 'https://platform.openai.com/api-keys', 'prices_url' => 'https://openai.com/api/pricing', 'region' => 'Estados Unidos'],
        'gemini' => ['name' => 'Google Gemini', 'driver' => 'gemini', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta', 'tokens_param' => null, 'json' => 'mime',
            'models' => ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.5-pro'], 'default_model' => 'gemini-2.5-flash',
            'keys_url' => 'https://aistudio.google.com/apikey', 'prices_url' => 'https://ai.google.dev/pricing', 'region' => 'Estados Unidos'],
        'anthropic' => ['name' => 'Anthropic Claude', 'driver' => 'anthropic', 'base_url' => 'https://api.anthropic.com', 'tokens_param' => null, 'json' => 'schema',
            'models' => ['claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5'], 'default_model' => 'claude-haiku-5-5',
            'keys_url' => 'https://console.anthropic.com/settings/keys', 'prices_url' => 'https://www.anthropic.com/pricing', 'region' => 'Estados Unidos'],
        'deepseek' => ['name' => 'DeepSeek', 'driver' => 'openai', 'base_url' => 'https://api.deepseek.com', 'tokens_param' => 'max_tokens', 'json' => 'object',
            'models' => ['deepseek-chat', 'deepseek-reasoner'], 'default_model' => 'deepseek-chat',
            'keys_url' => 'https://platform.deepseek.com/api_keys', 'prices_url' => 'https://api-docs.deepseek.com/quick_start/pricing', 'region' => 'China'],
    ];

    public static function has(string $code): bool
    {
        return isset(self::PROVIDERS[$code]);
    }

    public static function get(string $code): array
    {
        return self::PROVIDERS[$code];
    }

    public static function name(string $code): string
    {
        return self::PROVIDERS[$code]['name'] ?? $code;
    }

    /** Endereço da API (em testes/homologação pode ser apontado para um simulador por WSF_IA_URL_<FORNECEDOR> no .env). */
    public static function baseUrl(string $code): string
    {
        $override = (string) config('wsf.ai.url_override.'.$code, '');

        return rtrim($override !== '' && ! app()->isProduction() ? $override : self::PROVIDERS[$code]['base_url'], '/');
    }
}
