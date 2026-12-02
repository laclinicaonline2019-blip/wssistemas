<?php

namespace App\Models;

use App\Core\Finance\EffectiveScope;
use App\Core\Support\DateOnly;
use App\Core\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Lançamento: receita ou despesa de uma empresa. */
class Entry extends Model
{
    use BelongsToAccount, HasUlids, SoftDeletes;

    protected $fillable = ['company_id', 'type', 'description', 'amount_cents', 'category', 'competence', 'due_date', 'paid', 'paid_at', 'bank_account_id',
        'recurrence_group', 'recurrence_kind', 'installment_no', 'installments_total', 'source', 'is_sample', 'external_ref', 'created_by',
        'cost_center_id', 'approval_status', 'approved_by', 'approved_at', 'responsible', 'payment_method'];

    public const PENDING = 'pendente';

    public const REJECTED = 'rejeitada';

    protected static function booted(): void
    {
        static::addGlobalScope(new EffectiveScope);
    }

    /** Inclui despesas pendentes/rejeitadas (telas e rotinas de aprovação). */
    public static function withPending(): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->withoutGlobalScope(EffectiveScope::class);
    }

    /**
     * 1.1.14 — REGIME DE CAIXA: despesas PAGAS cujo dinheiro saiu no mês $month (AAAA-MM).
     *  - conta paga depois (há registro em entry_payments: "paguei…", pagamento parcial, quitação, painel a partir da 1.1.14)
     *    → conta no mês da DATA EFETIVA do pagamento (paid_at), qualquer que seja a competência;
     *  - despesa já lançada como paga (sem registro de pagamento — inclusive todo o histórico anterior) → mês da competência,
     *    exatamente como antes. Assim nada do histórico muda de mês, e nada é contado duas vezes.
     * Competência (o mês a que a conta pertence) e vencimento continuam guardados e usados nos relatórios por categoria.
     */
    public function scopePaidInMonth(\Illuminate\Database\Eloquent\Builder $q, string $month): \Illuminate\Database\Eloquent\Builder
    {
        $from = $month.'-01';
        $to = \Carbon\CarbonImmutable::parse($from)->endOfMonth()->toDateString();
        $paidLater = function ($sub) {
            $sub->selectRaw('1')->from('entry_payments')
                ->where(fn ($w) => $w->whereColumn('entry_payments.entry_id', 'entries.id')->orWhereColumn('entry_payments.paid_entry_id', 'entries.id'));
        };

        return $q->where('entries.type', 'despesa')->where('entries.paid', true)
            ->where(fn ($w) => $w->where(fn ($a) => $a->whereNotExists($paidLater)->where('entries.competence', $month))
                ->orWhere(fn ($b) => $b->whereExists($paidLater)->whereBetween('entries.paid_at', [$from, $to])));
    }

    /** Mês (AAAA-MM) em que o dinheiro desta despesa paga saiu — mesma regra de scopePaidInMonth. */
    public function cashMonth(?bool $hasPayment = null): ?string
    {
        if ($this->type !== 'despesa' || ! $this->paid) {
            return null;
        }
        $hasPayment ??= \Illuminate\Support\Facades\DB::table('entry_payments')->where('entry_id', $this->id)->orWhere('paid_entry_id', $this->id)->exists();

        return $hasPayment && $this->paid_at ? $this->paid_at->format('Y-m') : $this->competence;
    }

    public function isPending(): bool
    {
        return $this->approval_status === self::PENDING;
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    protected function casts(): array
    {
        return ['due_date' => DateOnly::class, 'paid_at' => DateOnly::class, 'paid' => 'boolean', 'is_sample' => 'boolean', 'amount_cents' => 'integer', 'approved_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** paga | vencida | aberta (mesma regra do painel original) */
    public function status(?string $today = null): string
    {
        if ($this->type === 'receita' || $this->paid) {
            return 'paga';
        }

        return $this->due_date->toDateString() < ($today ?? today()->toDateString()) ? 'vencida' : 'aberta';
    }
}
