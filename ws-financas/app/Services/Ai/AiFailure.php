<?php

namespace App\Services\Ai;

use RuntimeException;

/** Falha de um fornecedor de IA, já classificada (a mensagem nunca contém a chave). */
class AiFailure extends RuntimeException
{
    public int $retryAfter = 0;

    public function __construct(string $message, public readonly string $status, public readonly string $codeName, public readonly ?int $http)
    {
        parent::__construct($message);
    }

    public static function fromHttp(int $http, string $detail): self
    {
        [$status, $code, $text] = match (true) {
            in_array($http, [401, 403], true) => ['erro', 'chave_recusada', 'chave recusada ou sem permissão'],
            $http === 429 => ['limite', 'limite_taxa', 'limite de uso do fornecedor atingido (429)'],
            $http === 404 => ['erro', 'modelo_inexistente', 'modelo não encontrado ou sem acesso'],
            $http >= 500 => ['erro', 'indisponivel', 'fornecedor indisponível'],
            default => ['erro', 'requisicao', 'requisição recusada'],
        };

        return new self('HTTP '.$http.': '.$text.($detail !== '' ? ' — '.self::safe($detail) : ''), $status, $code, $http);
    }

    /** Remove qualquer coisa com cara de chave da mensagem do fornecedor. */
    private static function safe(string $s): string
    {
        return preg_replace('/(sk|gsk|AIza|sk-ant)[-_A-Za-z0-9]{8,}/', '[chave]', $s) ?? '';
    }
}
