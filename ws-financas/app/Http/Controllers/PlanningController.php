<?php

namespace App\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Support\Money;
use App\Models\Budget;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Entry;
use App\Models\FinancialGoal;
use App\Models\GoalContribution;
use App\Models\NotificationLog;
use App\Services\Planning\Planner;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 1.1.12 — Planejamento (tudo opcional) por entidade: orçamento geral e por categoria com indicadores, metas
 * financeiras, contas atrasadas e dívidas acumuladas, a pagar/receber, alertas e consultor, histórico de notificações.
 * Ver: financeiro.ver · alterar: empresas.gerenciar (administrador/gestor), como as metas da 1.1.7.
 */
class PlanningController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly Planner $planner) {}

    public function show(Request $request): View
    {
        $companies = Company::query()->where('active', true)->orderByRaw("CASE WHEN person_type = 'pf' THEN 0 ELSE 1 END")->orderBy('name')->get();
        $company = $companies->firstWhere('id', (string) $request->query('empresa')) ?? $companies->first();
        $today = CarbonImmutable::today();
        $data = ['companies' => $companies, 'company' => $company, 'today' => $today];
        if ($company) {
            $data += [
                'position' => $this->planner->position([$company->id], $today),
                'budgets' => $this->planner->budgets($company, $today),
                'debts' => $this->planner->debts([$company->id], $today),
                'goals' => $this->planner->goals($company, $today),
                'prefs' => CompanySetting::planningFor($company->id),
                'receivables' => Entry::query()->where('company_id', $company->id)->where('type', 'receita')->whereBetween('due_date', [$today->addDay()->toDateString(), $today->addDays(30)->toDateString()])->orderBy('due_date')->get(),
                'payables' => Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->where('paid', false)->whereBetween('due_date', [$today->toDateString(), $today->addDays(30)->toDateString()])->orderBy('due_date')->get(),
                'logs' => NotificationLog::query()->where('company_id', $company->id)->latest()->limit(30)->get(),
                'categories' => $company->categories('despesa'),
                'canEdit' => can_do('empresas.gerenciar'),
            ];
        }

        return view('app.planning', $data);
    }

    public function budget(Request $request, Company $company): RedirectResponse
    {
        $d = $request->validate(['categoria' => ['nullable', 'string', 'max:60'], 'valor' => ['required', 'string', 'max:20'], 'quando' => ['required', Rule::in(['sempre', 'mes'])],
            'avisos' => ['nullable', 'boolean'], 'niveis' => ['nullable', 'string', 'max:40']]);
        $cat = (string) ($d['categoria'] ?? '');
        if ($cat !== '' && ! in_array($cat, $company->categories('despesa'), true)) {
            return back()->with('error', 'Categoria inválida para esta entidade.');
        }
        $cents = Money::parse(trim($d['valor']));
        if (! $cents) {
            return back()->with('error', 'Informe um valor maior que zero.');
        }
        $period = $d['quando'] === 'mes' ? Budget::monthKey(CarbonImmutable::today()->format('Y-m')) : 'mes';
        $b = Budget::query()->firstOrNew(['company_id' => $company->id, 'period' => $period, 'category' => $cat]);
        $b->amount_cents = $cents;
        $b->alerts_enabled = $request->boolean('avisos', true);
        $levels = array_values(array_filter(array_map('intval', preg_split('/[^\d]+/', (string) ($d['niveis'] ?? '')) ?: []), fn ($v) => $v >= 10 && $v <= 300));
        $b->alert_levels = $levels ? implode(',', $levels) : null;
        $b->save();
        $this->logBudgets($company);
        // 1.1.13: o limite já nasce comprometido? avisa na hora (e o mesmo nível não é repetido nos lançamentos)
        $alert = $this->planner->immediateAlert($company, $b, CarbonImmutable::today(), 'painel');

        return back()->with('ok', 'Limite salvo.'.($alert ? ' '.$alert : ''));
    }

    public function budgetRemove(Budget $budget): RedirectResponse
    {
        $company = Company::query()->findOrFail($budget->company_id);
        $budget->delete();
        $this->logBudgets($company);

        return back()->with('ok', 'Limite retirado. O histórico de lançamentos não muda.');
    }

    public function goal(Request $request, Company $company): RedirectResponse
    {
        $d = $request->validate(['nome' => ['required', 'string', 'max:80'], 'tipo' => ['required', Rule::in(array_keys(FinancialGoal::KINDS))], 'valor' => ['required', 'string', 'max:20'],
            'prazo' => ['nullable', 'date', 'after:today']]);
        $cents = Money::parse(trim($d['valor']));
        if (! $cents) {
            return back()->with('error', 'Informe um valor maior que zero.');
        }
        $g = FinancialGoal::query()->create(['company_id' => $company->id, 'name' => strip_tags($d['nome']), 'kind' => $d['tipo'], 'target_cents' => $cents, 'deadline' => $d['prazo'] ?? null, 'active' => true]);
        $this->audit->log('meta_financeira.criar', $g, ['nome' => $g->name, 'tipo' => $g->kind, 'valor' => $cents, 'prazo' => $d['prazo'] ?? null]);

        return back()->with('ok', 'Meta criada.');
    }

    public function contribute(Request $request, FinancialGoal $goal): RedirectResponse
    {
        $d = $request->validate(['valor' => ['required', 'string', 'max:20'], 'retirada' => ['nullable', 'boolean']]);
        $cents = Money::parse(trim($d['valor']));
        if (! $cents) {
            return back()->with('error', 'Informe um valor maior que zero.');
        }
        $cents *= $request->boolean('retirada') ? -1 : 1;
        GoalContribution::query()->create(['company_id' => $goal->company_id, 'goal_id' => $goal->id, 'amount_cents' => $cents, 'date' => CarbonImmutable::today()->toDateString(), 'channel' => 'web']);
        $this->audit->log('meta_financeira.aporte', $goal, ['valor' => $cents]);

        return back()->with('ok', 'Valor registrado na meta (não cria despesa nem receita).');
    }

    public function goalToggle(FinancialGoal $goal): RedirectResponse
    {
        $goal->active = ! $goal->active;
        $goal->save();
        $this->audit->log('meta_financeira.'.($goal->active ? 'reativar' : 'encerrar'), $goal, ['nome' => $goal->name]);

        return back()->with('ok', $goal->active ? 'Meta reativada.' : 'Meta encerrada (o histórico fica guardado).');
    }

    public function preferences(Request $request, Company $company): RedirectResponse
    {
        $d = $request->validate(['due_days' => ['required', 'integer', 'min:0', 'max:30'], 'notify_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'frequency' => ['required', Rule::in(['diario', 'semanal'])], 'alert_levels' => ['nullable', 'string', 'max:40']]);
        $changes = ['due_days' => (int) $d['due_days'], 'notify_hour' => (int) $d['notify_hour'], 'frequency' => $d['frequency'],
            'alert_levels' => array_map('intval', preg_split('/[^\d]+/', (string) ($d['alert_levels'] ?? '80,100')) ?: [])];
        foreach (['budget_alerts', 'consultant', 'due_reminders', 'due_today', 'overdue_alerts', 'debt_summary', 'receivable_alerts', 'risk_alerts', 'goal_alerts'] as $k) {
            $changes[$k] = $request->boolean($k);
        }
        CompanySetting::savePlanning($company->id, $changes);
        $this->audit->log('preferencia.planejamento', $company, ['alterado' => array_keys(array_filter($changes, fn ($v) => $v === true))]);

        return back()->with('ok', 'Preferências salvas. Desativar um recurso não apaga o histórico.');
    }

    private function logBudgets(Company $company): void
    {
        $this->audit->log('meta.salvar', $company, ['metas' => Budget::query()->where('company_id', $company->id)->get(['period', 'category', 'amount_cents'])->toArray()]);
    }
}
