<?php

namespace App\Models;

use App\Core\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Meta financeira opcional (1.1.12). O valor "guardado" é SÓ o que o cliente informou ter separado (aportes) —
 * a economia estimada pelo sistema nunca é tratada como dinheiro reservado.
 */
class FinancialGoal extends Model
{
    use BelongsToAccount, HasUlids;

    public const KINDS = ['economia_mensal' => 'Economizar por mês', 'juntar' => 'Juntar dinheiro', 'quitar_dividas' => 'Quitar dívidas', 'reserva' => 'Reserva de emergência', 'outro' => 'Outro objetivo'];

    protected $fillable = ['company_id', 'name', 'kind', 'target_cents', 'deadline', 'active'];

    protected function casts(): array
    {
        return ['target_cents' => 'integer', 'deadline' => 'date', 'active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(GoalContribution::class, 'goal_id');
    }

    public function savedCents(): int
    {
        return max(0, (int) $this->contributions()->sum('amount_cents'));
    }
}
