<?php

namespace App\Modules\Ai\Providers;

use App\Modules\Ai\Models\AiConfig;

/** Geração de texto longo numa única entrega, com pesquisa na web opcional (agentes de marketing). */
interface ContentWriter
{
    /**
     * @param  int  $webSearches  máximo de buscas na web (0 = sem busca)
     * @param  callable(array $usage): void  $onRequest
     * @return array{text: string, sources: list<array{url: string, title: string}>}
     *
     * @throws AiProviderException
     */
    public function compose(AiConfig $config, string $system, string $prompt, int $webSearches, callable $onRequest): array;
}
