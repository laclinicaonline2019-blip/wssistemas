<?php

namespace App\Services\Planning;

use App\Core\Support\Money;
use App\Core\Support\Months;
use App\Models\Budget;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Debt;
use App\Models\Entry;
use App\Models\FinancialGoal;
use App\Models\GoalContribution;
use App\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * 1.1.12 — números do planejamento (orçamentos, quanto ainda posso gastar, dívidas, metas). TODOS os cálculos são
 * feitos aqui, a partir dos lançamentos efetivos (pendentes de aprovação não entram); a IA só redige a partir deles.
 *
 * Regras para não contar nada em dobro:
 *  - o mês é a COMPETÊNCIA (AAAA-MM), igual ao painel e ao saldo do WhatsApp — exceto o PAGO, que desde a 1.1.14 segue o
 *    regime de caixa (Entry::scopePaidInMonth): conta antiga quitada em dezembro sai do caixa de dezembro;
 *  - despesas do mês = pagas + pendentes daquele mês; dívidas de meses anteriores ficam separadas (nunca são copiadas);
 *  - pagamento parcial vira uma parte paga + o saldo em aberto, que somam o valor devido (ver FinanceService::pay).
 */
class Planner
{
    /** Posição do mês (competência) para as entidades informadas. */
    public function position(array $companyIds, CarbonImmutable $today, ?string $month = null): array
    {
        $m = $month ?? $today->format('Y-m');
        $q = fn () => Entry::query()->whereIn('company_id', $companyIds);
        $limit = $m === $today->format('Y-m') ? $today->toDateString() : CarbonImmutable::parse($m.'-01')->endOfMonth()->toDateString();
        $received = (int) $q()->where('type', 'receita')->where('competence', $m)->where('due_date', '<=', $limit)->sum('amount_cents');
        $forecast = (int) $q()->where('type', 'receita')->where('competence', $m)->where('due_date', '>', $limit)->sum('amount_cents');
        // 1.1.14: regime de caixa — pago = o que SAIU neste mês (inclui contas de meses anteriores quitadas agora)
        $paid = (int) $q()->paidInMonth($m)->sum('amount_cents');
        $paidPrev = (int) $q()->paidInMonth($m)->where('competence', '<', $m)->sum('amount_cents');
        $pending = (int) $q()->where('type', 'despesa')->where('competence', $m)->where('paid', false)->sum('amount_cents');
        $overduePrev = (int) $q()->where('type', 'despesa')->where('paid', false)->where('competence', '<', $m)->sum('amount_cents');
        $end = CarbonImmutable::parse($m.'-01')->endOfMonth();
        $daysLeft = $m === $today->format('Y-m') ? (int) $today->diffInDays($end->startOfDay()) + 1 : ($m > $today->format('Y-m') ? $end->day : 0);

        return [
            'month' => $m, 'label' => Months::label($m),
            'received' => $received, 'forecast_income' => $forecast, 'income' => $received + $forecast,
            'paid' => $paid, 'paid_prev' => $paidPrev, 'pending' => $pending, 'expenses' => $paid + $pending, 'overdue_prev' => $overduePrev,
            'realized_balance' => $received - $paid,
            'forecast_balance' => $received + $forecast - $paid - $pending - $overduePrev,
            'days_left' => $daysLeft,
            'commitment_pct' => $received + $forecast > 0 ? round(($paid + $pending + $overduePrev) * 100 / ($received + $forecast), 1) : null,
        ];
    }

    /** Limites que valem no mês, com o usado, o disponível e o percentual. @return list<array> */
    public function budgets(Company $company, CarbonImmutable $today, ?string $month = null): array
    {
        $m = $month ?? $today->format('Y-m');
        $exp = Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->where('competence', $m)->get(['category', 'amount_cents', 'paid']);
        $out = [];
        foreach (Budget::effective($company->id, $m)->sortKeys() as $cat => $b) {
            $rows = $cat === '' ? $exp : $exp->where('category', $cat);
            $spent = (int) $rows->sum('amount_cents');
            $paid = (int) $rows->where('paid', true)->sum('amount_cents');
            $out[] = ['id' => $b->id, 'category' => (string) $cat, 'label' => $cat === '' ? 'Orçamento geral' : $cat, 'limit' => $b->amount_cents,
                'spent' => $spent, 'paid' => $paid, 'committed' => $spent - $paid, 'available' => $b->amount_cents - $spent,
                'pct' => $b->amount_cents > 0 ? round($spent * 100 / $b->amount_cents, 2) : 0, 'specific' => $b->period !== 'mes',
                'alerts' => (bool) ($b->alerts_enabled ?? true), 'levels' => $b->levels(CompanySetting::planningFor($company->id)['alert_levels'])];
        }
        usort($out, fn ($a, $b) => [$a['category'] === '' ? 0 : 1, $a['label']] <=> [$b['category'] === '' ? 0 : 1, $b['label']]);

        return $out;
    }

    /** "Quanto ainda posso gastar?" / "Posso gastar 200 numa festa?" — só números do sistema. */
    public function canSpend(Company $company, CarbonImmutable $today, ?int $amount = null, ?string $category = null): array
    {
        $pos = $this->position([$company->id], $today);
        $budgets = collect($this->budgets($company, $today));
        $general = $budgets->firstWhere('category', '');
        $cat = $category ? $budgets->firstWhere('category', $category) : null;
        $saving = $this->monthlySavingGoal($company);
        $cash = $pos['forecast_balance'] - $saving;
        $limits = array_filter([$general ? $general['available'] : null, $cat ? $cat['available'] : null, $pos['income'] > 0 ? $cash : null], fn ($v) => $v !== null);
        $free = $limits ? min($limits) : null;
        $openNow = (int) Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->where('paid', false)->where('competence', '<=', $pos['month'])->sum('amount_cents');

        return [
            'position' => $pos, 'general' => $general, 'category' => $cat, 'category_name' => $category, 'saving_goal' => $saving, 'cash_available' => $cash,
            'free' => $free, 'per_day' => $free !== null && $pos['days_left'] > 0 ? intdiv(max(0, $free), $pos['days_left']) : null,
            'amount' => $amount, 'after' => $amount !== null && $free !== null ? $free - $amount : null,
            'category_after' => $amount !== null && $cat ? $cat['available'] - $amount : null,
            'open_bills' => $openNow, 'has_income' => $pos['income'] > 0, 'has_budget' => (bool) $general || (bool) $cat,
        ];
    }

    /** Soma mensal das metas "economizar por mês" ativas (reservada antes de dizer quanto dá para gastar). */
    public function monthlySavingGoal(Company $company): int
    {
        return (int) FinancialGoal::query()->where('company_id', $company->id)->where('active', true)->where('kind', 'economia_mensal')->sum('target_cents');
    }

    /** Contas em aberto: atrasadas (por mês de competência, sem cópias) e as do mês atual ainda não vencidas. */
    public function debts(array $companyIds, CarbonImmutable $today): array
    {
        $open = Entry::query()->with('company')->whereIn('company_id', $companyIds)->where('type', 'despesa')->where('paid', false)
            ->where('competence', '<=', $today->format('Y-m'))->orderBy('due_date')->get();
        $overdue = $open->filter(fn ($e) => $e->due_date->lt($today));
        $upcoming = $open->reject(fn ($e) => $e->due_date->lt($today));
        $prev = $open->where('competence', '<', $today->format('Y-m'));
        $months = $overdue->groupBy('competence')->sortKeys()->map(fn ($g, $m) => ['month' => $m, 'label' => Months::label($m), 'total' => (int) $g->sum('amount_cents'), 'count' => $g->count()])->values()->all();

        return ['open' => $open, 'overdue' => $overdue, 'upcoming' => $upcoming, 'previous_months' => $prev,
            'overdue_total' => (int) $overdue->sum('amount_cents'), 'upcoming_total' => (int) $upcoming->sum('amount_cents'),
            'previous_total' => (int) $prev->sum('amount_cents'), 'total' => (int) $open->sum('amount_cents'), 'by_month' => $months,
            'debts_registered' => (int) Debt::query()->whereIn('company_id', $companyIds)->sum('balance_cents')];
    }

    /** Situação das metas financeiras: guardado (só aportes informados), falta, %, contribuição necessária por mês. */
    public function goals(Company $company, CarbonImmutable $today): array
    {
        return FinancialGoal::query()->where('company_id', $company->id)->where('active', true)->orderBy('created_at')->get()->map(function (FinancialGoal $g) use ($today) {
            $saved = $g->savedCents();
            if ($g->kind === 'economia_mensal') {
                $pos = $this->position([$g->company_id], $today);
                $done = (int) GoalContribution::query()->where('goal_id', $g->id)->whereBetween('date', [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()])->sum('amount_cents');

                return ['goal' => $g, 'name' => $g->name, 'kind' => $g->kind, 'target' => $g->target_cents, 'saved' => max(0, $done), 'remaining' => max(0, $g->target_cents - $done),
                    'pct' => $g->target_cents ? round(max(0, $done) * 100 / $g->target_cents, 1) : 0, 'monthly' => $g->target_cents,
                    'estimated' => max(0, $pos['forecast_balance']), 'deadline' => null, 'months_left' => null];
            }
            $monthsLeft = $g->deadline ? max(1, (int) ceil($today->diffInMonths(CarbonImmutable::parse($g->deadline->toDateString()), false)) + 0) : null;
            $remaining = max(0, $g->target_cents - $saved);

            return ['goal' => $g, 'name' => $g->name, 'kind' => $g->kind, 'target' => $g->target_cents, 'saved' => $saved, 'remaining' => $remaining,
                'pct' => $g->target_cents ? round($saved * 100 / $g->target_cents, 1) : 0, 'deadline' => $g->deadline?->format('d/m/Y'),
                'months_left' => $monthsLeft, 'monthly' => $monthsLeft ? (int) ceil($remaining / $monthsLeft) : null, 'estimated' => null];
        })->all();
    }

    /**
     * Registra um alerta só se ainda não foi registrado (chave única) — sem repetição mesmo com mensagens simultâneas.
     *
     * @return bool true = primeira vez
     */
    public function once(Company $company, string $kind, string $key, string $channel, string $detail, string $status = 'enviado'): bool
    {
        if (NotificationLog::query()->where('dedupe_key', $key)->exists()) {
            return false;
        }
        try {
            NotificationLog::query()->create(['company_id' => $company->id, 'kind' => $kind, 'dedupe_key' => mb_substr($key, 0, 160), 'channel' => $channel,
                'status' => $status, 'attempts' => 1, 'detail' => mb_substr($detail, 0, 250), 'sent_at' => now()]);
        } catch (QueryException) {
            return false;   // outra mensagem registrou o mesmo alerta ao mesmo tempo
        }

        return true;
    }

    /**
     * 1.1.13/1.1.14 — ao criar/alterar um limite, confere na hora os gastos que já existem no mês. Se algum nível de aviso
     * já foi atingido, SEMPRE mostra a situação atual (limite, gastos, disponível e percentual), mesmo que esse nível já
     * tenha sido avisado antes com o limite antigo. Os níveis atingidos ficam registrados com a mesma chave dos avisos dos
     * lançamentos (orc:{limite}:{mês}:{nível}), então os próximos lançamentos não repetem o mesmo nível.
     */
    public function immediateAlert(Company $company, Budget $budget, CarbonImmutable $today, string $channel = 'resposta'): ?string
    {
        $prefs = CompanySetting::planningFor($company->id);
        if (! $prefs['budget_alerts'] || ! ($budget->alerts_enabled ?? true) || $budget->amount_cents <= 0 || $budget->period === 'semana') {
            return null;
        }
        $m = $today->format('Y-m');
        $this->resyncAlerts($company, $m);
        $row = collect($this->budgets($company, $today))->firstWhere('id', $budget->id);
        if (! $row) {
            return null;   // limite de outro mês
        }
        $reached = array_values(array_filter($row['levels'], fn ($l) => $row['pct'] >= $l));
        $over = $row['spent'] > $row['limit'];
        if (! $reached && ! $over) {
            return null;
        }
        foreach ([...$reached, ...($over ? ['acima'] : [])] as $level) {
            $this->once($company, 'orcamento', 'orc:'.$budget->id.':'.$m.':'.$level, $channel, 'mensal'.($budget->category === '' ? '' : ' de '.$budget->category).' '.$level.' (ao definir)');
        }
        $what = $budget->category === '' ? 'Orçamento geral' : 'Limite de '.$budget->category;
        $head = match (true) {
            $over => '🚨 Atenção: '.$what.' já ultrapassado em '.Months::label($m).'.',
            $row['pct'] >= 100 => '🚨 Atenção: '.$what.' já atingido em '.Months::label($m).'.',
            default => '⚠️ Atenção: '.$what.' está perto do fim em '.Months::label($m).'.',
        };

        return $head
            ."\nLimite: ".Money::brl($row['limit'])
            ."\nGastos: ".Money::brl($row['spent'])
            ."\n".($row['available'] >= 0 ? 'Disponível: '.Money::brl($row['available']) : 'Acima do limite: '.Money::brl(-$row['available']))
            ."\nPercentual utilizado: ".self::pct2($row['pct'])
            .($over ? "\nNovos gastos continuam sendo registrados normalmente." : '');
    }

    /**
     * 1.1.14 — depois de mudar um limite, excluir/desfazer/corrigir um gasto, apaga o registro dos níveis de aviso que
     * DEIXARAM de ser atingidos no mês (ex.: limite subiu de 800 para 900 com 850 gastos → 100% e "acima" saem). Assim um
     * novo cruzamento real volta a avisar uma vez, e os níveis ainda atingidos não são repetidos.
     */
    public function resyncAlerts(Company $company, string $month): void
    {
        $today = CarbonImmutable::parse($month.'-01');
        $rows = collect($this->budgets($company, $today, $month))->keyBy('id');
        $logs = NotificationLog::query()->where('company_id', $company->id)->where('kind', 'orcamento')
            ->where('dedupe_key', 'like', 'orc:%:'.$month.':%')->get(['id', 'dedupe_key']);
        foreach ($logs as $log) {
            [, $id, , $level] = array_pad(explode(':', $log->dedupe_key), 4, null);
            $row = $rows->get($id);
            if (! $row) {
                continue;   // limite semanal ou de outro mês: não mexe
            }
            $still = $level === 'acima' ? $row['spent'] > $row['limit'] : $row['pct'] >= (float) $level;
            if (! $still) {
                $log->delete();
            }
        }
    }

    /** 94,44% — duas casas, sem zeros sobrando (85% / 87,5% / 94,44%). */
    public static function pct2(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',').'%';
    }

    public static function pct(float $v): string
    {
        return str_replace('.', ',', (string) round($v, $v < 10 && $v != (int) $v ? 1 : 0)).'%';
    }

    /** Lista simples dos limites (texto do WhatsApp). */
    public function budgetsText(Company $company, CarbonImmutable $today, ?string $category = null): ?string
    {
        $rows = collect($this->budgets($company, $today));
        if ($category) {
            $rows = $rows->where('category', $category);
        }
        if ($rows->isEmpty()) {
            return null;
        }
        $lines = ['🎯 *Limites de '.Months::label($today->format('Y-m')).'*'.' — '.$company->name];
        foreach ($rows as $b) {
            $lines[] = '';
            $lines[] = '*'.$b['label'].'*'.($b['specific'] ? ' (só este mês)' : '');
            $lines[] = 'Limite mensal: '.Money::brl($b['limit']);
            $lines[] = 'Gastos realizados: '.Money::brl($b['spent']).($b['committed'] > 0 ? ' (pago '.Money::brl($b['paid']).' · a pagar '.Money::brl($b['committed']).')' : '');
            $lines[] = $b['available'] >= 0 ? 'Disponível: '.Money::brl($b['available']) : 'Acima do limite: '.Money::brl(-$b['available']);
            $lines[] = 'Percentual utilizado: '.self::pct2($b['pct']).($b['alerts'] ? '' : ' · alertas desligados');
        }

        return implode("\n", $lines);
    }

    /** @return Collection<int, Entry> */
    public static function overdue(array $companyIds, CarbonImmutable $today): Collection
    {
        return Entry::query()->whereIn('company_id', $companyIds)->where('type', 'despesa')->where('paid', false)->where('due_date', '<', $today->toDateString())->orderBy('due_date')->get();
    }
}
