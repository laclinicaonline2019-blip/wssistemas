<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasUlids;

    public const FEATURES = [
        'whatsapp' => 'Assistente no WhatsApp',
        'consolidated' => 'Visão consolidada das empresas',
        'advanced_reports' => 'Relatórios avançados e exportação',
        'advanced_permissions' => 'Permissões avançadas (gestor, financeiro, consulta)',
        'accountant' => 'Acesso do contador',
        'ai' => 'Inteligência artificial incluída (quando o plano não tem preço separado com IA)',
    ];

    protected $fillable = ['code', 'name', 'description', 'price_monthly_cents', 'price_yearly_cents', 'max_companies', 'max_users',
        'whatsapp_messages_month', 'ai_calls_month', 'features', 'active', 'sort', 'kind'];

    public const KINDS = ['business' => 'Empresas (faixa)', 'personal' => 'Pessoal (só CPF)', 'custom' => 'Personalizado (sob consulta)'];

    public function isPersonal(): bool
    {
        return $this->kind === 'personal';
    }

    public function isCustom(): bool
    {
        return $this->kind === 'custom';
    }

    protected function casts(): array
    {
        return ['features' => 'array', 'active' => 'boolean'];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function has(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    /** Preço do ciclo — sem IA (padrão) ou com IA, quando o plano oferece essa opção. */
    public function priceFor(string $cycle, bool $withAi = false): int
    {
        $offer = $withAi ? $this->aiOffer() : null;
        if ($offer) {
            return $cycle === 'yearly' ? (int) $offer->price_yearly_cents : (int) $offer->price_monthly_cents;
        }

        return $cycle === 'yearly' ? (int) $this->price_yearly_cents : (int) $this->price_monthly_cents;
    }

    /** Opção "com IA" do plano (1.1.9); null = o plano não vende IA separada (vale o recurso "IA incluída"). */
    public function aiOffer(): ?PlanAiPrice
    {
        if (! \App\Services\Ai\AiGateway::tablesReady()) {
            return null;
        }
        $o = PlanAiPrice::query()->find($this->id);

        return $o && $o->offered ? $o : null;
    }

    public function isFree(string $cycle = 'monthly', bool $withAi = false): bool
    {
        return $this->priceFor($cycle, $withAi) === 0;
    }
}
