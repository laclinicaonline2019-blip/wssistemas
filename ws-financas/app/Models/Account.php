<?php

namespace App\Models;

use App\Services\Ai\AiGateway;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Cliente da plataforma (pessoa física ou jurídica) — fronteira de isolamento dos dados. */
class Account extends Model
{
    use HasUlids;

    protected $fillable = ['name', 'person_type', 'document', 'email', 'phone', 'status', 'status_reason', 'canceled_at', 'purge_after'];

    protected function casts(): array
    {
        return ['document' => 'encrypted', 'phone' => 'encrypted', 'canceled_at' => 'datetime', 'purge_after' => 'datetime'];
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function plan(): ?Plan
    {
        return $this->subscription?->plan;
    }

    public function feature(string $feature): bool
    {
        return (bool) $this->plan()?->has($feature);
    }

    /**
     * Inteligência artificial liberada para este cliente (1.1.9): se o plano vende "com IA" e "sem IA", vale a escolha da
     * assinatura; senão, vale o recurso "IA incluída" do plano. Sem limite de uso por cliente (consumo acompanhado no painel).
     */
    public function aiEnabled(): bool
    {
        $plan = $this->plan();
        if (! $plan) {
            return false;
        }
        if ($plan->aiOffer()) {
            return $this->subscription && (bool) SubscriptionAi::query()->whereKey($this->subscription->id)->value('with_ai');
        }

        return $plan->has('ai');
    }

    public function subscriptionWithAi(): bool
    {
        return $this->subscription && AiGateway::tablesReady()
            && (bool) SubscriptionAi::query()->whereKey($this->subscription->id)->value('with_ai');
    }

    /** Pode registrar novos lançamentos? (suspenso/cancelado = só leitura; dados preservados; 1.1.18: cortesia libera) */
    public function canWrite(): bool
    {
        $s = $this->subscription;
        if ($this->status !== 'active') {
            return false;
        }

        return $this->courtesy() !== null || ($s !== null && in_array($s->status, ['trialing', 'active', 'past_due'], true));
    }

    private ?AccountCourtesy $courtesyCache = null;

    private bool $courtesyLoaded = false;

    /** 1.1.18 — cortesia vigente concedida pelo proprietário (null = nenhuma). */
    public function courtesy(): ?AccountCourtesy
    {
        if (! $this->courtesyLoaded) {
            $this->courtesyLoaded = true;
            $this->courtesyCache = AccountCourtesy::tableReady() && $this->exists
                ? AccountCourtesy::query()->where('account_id', $this->id)->current()->latest('created_at')->first() : null;
        }

        return $this->courtesyCache;
    }

    public function forgetCourtesy(): void
    {
        $this->courtesyLoaded = false;
        $this->courtesyCache = null;
    }

    /**
     * 1.1.18 — aguardando o PRIMEIRO pagamento: sem acesso às funções do sistema (painel, API e WhatsApp); só contratação,
     * pagamento, privacidade e suporte. Cortesia vigente libera.
     */
    public function awaitingPayment(): bool
    {
        $s = $this->subscription;

        return ($s === null || $s->status === 'pending') && $this->courtesy() === null;
    }

    /** Situação de acesso para telas e indicadores. */
    public function accessLabel(): string
    {
        return match (true) {
            $this->courtesy() !== null => 'Cortesia ('.$this->courtesy()->label().')',
            $this->awaitingPayment() => 'Aguardando pagamento',
            default => Subscription::STATUS[$this->subscription?->status] ?? '—',
        };
    }

    public function meta(): HasOne
    {
        return $this->hasOne(AccountMeta::class, 'account_id');
    }

    public function isTest(): bool
    {
        return (bool) AccountMeta::query()->whereKey($this->id)->value('is_test');
    }
}
