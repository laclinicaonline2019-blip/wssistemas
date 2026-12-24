<?php

namespace App\Modules\Marketing\Jobs;

use App\Core\Tenancy\TenantContext;
use App\Modules\Marketing\Services\MarketingPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Executa UM agente e agenda o próximo (cada entrega cabe numa rodada do cron da hospedagem).
 * Erros da IA são tratados no pipeline; a reserva da etapa no banco impede execução em dobro.
 */
class RunMarketingAgent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly string $companyId, public readonly string $campaignId) {}

    public function handle(TenantContext $context, MarketingPipeline $pipeline): void
    {
        @set_time_limit($this->timeout);
        $context->runFor($this->companyId, fn () => $pipeline->runNext($this->campaignId));
    }

    public function failed(?Throwable $e): void
    {
        app(TenantContext::class)->runFor($this->companyId, fn () => app(MarketingPipeline::class)->abort($this->campaignId));
    }
}
