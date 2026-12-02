<?php

namespace App\Models;

use App\Core\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    use BelongsToAccount;

    protected $primaryKey = 'company_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['company_id', 'debt_budget_cents', 'debt_strategy', 'planning'];

    /**
     * Preferências de planejamento (1.1.12) — tudo OPCIONAL. Padrão: só o que não incomoda fica ligado
     * (aviso de orçamento na resposta, quando o cliente criou um limite; consultor ao perguntar). Alertas
     * automáticos ficam desligados até o cliente ativar.
     */
    public const PLANNING_DEFAULTS = [
        'budget_alerts' => true,        // avisos de limite (80/100/acima) — só existem se houver limite
        'alert_levels' => [80, 100],
        'consultant' => true,           // consultoria personalizada ao perguntar
        'due_reminders' => false,       // lembrete N dias antes do vencimento
        'due_days' => 3,
        'due_today' => false,
        'overdue_alerts' => false,
        'debt_summary' => false,        // resumo de dívidas de meses anteriores
        'receivable_alerts' => false,
        'risk_alerts' => false,         // saldo insuficiente / renda muito comprometida
        'goal_alerts' => false,
        'notify_hour' => 8,
        'frequency' => 'diario',        // diario | semanal (segunda)
    ];

    protected function casts(): array
    {
        return ['debt_budget_cents' => 'integer', 'planning' => 'array'];
    }

    public static function planningFor(string $companyId): array
    {
        $s = static::query()->find($companyId);

        return array_merge(self::PLANNING_DEFAULTS, array_intersect_key((array) ($s?->planning ?? []), self::PLANNING_DEFAULTS));
    }

    public static function savePlanning(string $companyId, array $changes): array
    {
        $s = static::query()->find($companyId) ?? new static(['company_id' => $companyId]);
        $cur = array_merge(self::PLANNING_DEFAULTS, array_intersect_key((array) ($s->planning ?? []), self::PLANNING_DEFAULTS));
        $new = array_merge($cur, array_intersect_key($changes, self::PLANNING_DEFAULTS));
        $new['due_days'] = max(0, min(30, (int) $new['due_days']));
        $new['notify_hour'] = max(0, min(23, (int) $new['notify_hour']));
        $new['frequency'] = in_array($new['frequency'], ['diario', 'semanal'], true) ? $new['frequency'] : 'diario';
        $lv = array_values(array_unique(array_filter(array_map('intval', (array) $new['alert_levels']), fn ($v) => $v >= 10 && $v <= 300)));
        sort($lv);
        $new['alert_levels'] = $lv ?: [80, 100];
        $s->planning = $new;
        $s->save();

        return $new;
    }
}
