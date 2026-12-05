<?php

namespace App\Models;

use App\Services\Ai\AiGateway;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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
        if (! AiGateway::tablesReady()) {
            return null;
        }
        $o = PlanAiPrice::query()->find($this->id);

        return $o && $o->offered ? $o : null;
    }

    /** Texto do preço para a modalidade escolhida (1.1.17): "R$ 69,90/mês", "R$ 699,00/ano" ou "grátis" — sempre do banco. */
    public function priceLabel(string $cycle, bool $withAi = false): string
    {
        $cents = $this->priceFor($cycle, $withAi);

        return $cents ? brl($cents).($cycle === 'yearly' ? '/ano' : '/mês') : 'grátis';
    }

    /** 1.1.18 — público do plano: pessoal = pessoa física; empresas (faixa) = pessoa jurídica; personalizado = sob consulta. */
    public function audience(): string
    {
        return match ($this->kind) {
            'personal' => 'pf',
            'custom' => 'consulta',
            default => 'pj',
        };
    }

    /**
     * Pode ser contratado direto no cadastro público? Ativo, não "sob consulta" e PAGO: sem teste grátis (1.1.18), um
     * plano de preço zero não é vendido no cadastro nem no site — só o proprietário o atribui, pelo painel.
     */
    public function purchasable(): bool
    {
        return $this->active && ! $this->isCustom() && (int) $this->price_monthly_cents > 0;
    }

    /** Modalidade contratável no cadastro público (preço > 0; anual com preço zero = modalidade não oferecida). */
    public function sellsCycle(string $cycle, bool $withAi = false): bool
    {
        return $this->purchasable() && $this->priceFor($cycle, $withAi) > 0;
    }

    /** Opção "com IA" à venda agora (oferta cadastrada E IA externa ligada no painel). */
    public function sellsAi(): bool
    {
        return AiGateway::externalEnabled() && $this->aiOffer() !== null;
    }

    /**
     * Planos oferecidos no cadastro para o tipo de pessoa. PF vê os planos pessoais; se não houver nenhum ativo, vê os de
     * empresas (que incluem o CPF do titular). PJ vê os planos de empresas.
     *
     * @return Collection<int, Plan>
     */
    public static function forSignup(string $personType)
    {
        $all = static::query()->where('active', true)->orderBy('sort')->get()->filter->purchasable()->values();
        $pf = $all->filter(fn ($p) => $p->audience() === 'pf')->values();

        return $personType === 'pf' && $pf->isNotEmpty() ? $pf : $all->filter(fn ($p) => $p->audience() === 'pj')->values();
    }

    public function isFree(string $cycle = 'monthly', bool $withAi = false): bool
    {
        return $this->priceFor($cycle, $withAi) === 0;
    }
}
