<?php

namespace App\Models;

use App\Core\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Limite (meta) de gasto de uma entidade; category '' = total de despesas (orçamento geral).
 * period: "mes" (vale todo mês), "semana", ou "MAAAA-MM" (1.1.12: só aquele mês — tem prioridade sobre o mensal;
 * valor 0 = sem limite naquele mês).
 */
class Budget extends Model
{
    use BelongsToAccount, HasUlids;

    public const PERIODS = ['mes' => 'Mensal', 'semana' => 'Semanal'];

    protected $fillable = ['company_id', 'period', 'category', 'amount_cents', 'alerts_enabled', 'alert_levels'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'alerts_enabled' => 'boolean'];
    }

    public static function monthKey(string $month): string
    {
        return 'M'.$month;
    }

    /** Limite que vale no mês (específico do mês > mensal). @return \Illuminate\Support\Collection<string, Budget> por categoria */
    public static function effective(string $companyId, string $month): Collection
    {
        $rows = static::query()->where('company_id', $companyId)->whereIn('period', ['mes', self::monthKey($month)])->get();

        return $rows->groupBy('category')->map(fn ($g) => $g->firstWhere('period', self::monthKey($month)) ?? $g->first())
            ->filter(fn ($b) => $b->amount_cents > 0);
    }

    /** @return list<int> */
    public function levels(array $default = [80, 100]): array
    {
        $l = array_values(array_filter(array_map('intval', explode(',', (string) $this->alert_levels)), fn ($v) => $v >= 10 && $v <= 300));
        sort($l);

        return $l ?: $default;
    }
}
