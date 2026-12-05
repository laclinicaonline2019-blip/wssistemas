<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountCourtesy;
use App\Models\AccountMeta;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\UsageCounter;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $subs = Subscription::query()->with('plan')->get();
        $mrr = $subs->whereIn('status', ['active', 'past_due'])->sum(fn ($s) => $s->cycle === 'yearly' ? intdiv($s->price_cents, 12) : $s->price_cents);
        $month = now()->format('Y-m');

        return view('admin.dashboard', [
            'kpi' => $this->indicators($subs),
            'counts' => $subs->countBy('status'),
            'mrr' => $mrr,
            'received' => (int) Invoice::query()->where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->sum('amount_cents'),
            'overdue' => (int) Invoice::query()->where('status', 'overdue')->sum('amount_cents'),
            'overdueCount' => Invoice::query()->where('status', 'overdue')->count(),
            'trialsEnding' => Subscription::query()->with('account')->where('status', 'trialing')->where('trial_ends_at', '<=', now()->addDays(3))->get(),
            'byPlan' => $subs->whereIn('status', ['trialing', 'active', 'past_due'])->groupBy(fn ($s) => $s->plan->name)->map->count(),
            'usage' => UsageCounter::query()->where('period', $month)->selectRaw('SUM(whatsapp_in) wa_in, SUM(whatsapp_out) wa_out, SUM(ai_calls) ai, SUM(ai_input_tokens) tin, SUM(ai_output_tokens) tout')->first(),
            'recent' => Account::query()->with('subscription.plan')->latest()->limit(8)->get(),
            'revenue' => Invoice::query()->where('status', 'paid')->where('paid_at', '>=', now()->subMonths(11)->startOfMonth())->get()
                ->groupBy(fn ($i) => $i->paid_at->format('Y-m'))->map(fn ($g) => $g->sum('amount_cents'))->sortKeys(),
        ]);
    }

    /**
     * 1.1.18 — indicadores de clientes. PF/PJ pelo tipo da conta (person_type). Contas marcadas como teste ficam de fora.
     * Inadimplentes = em atraso (past_due) ou suspensas por falta de pagamento/estorno.
     */
    private function indicators($subs): array
    {
        $test = AccountMeta::query()->where('is_test', true)->pluck('account_id')->flip();
        $accounts = Account::query()->get(['id', 'person_type', 'status', 'status_reason'])->reject(fn ($a) => isset($test[$a->id]))->keyBy('id');
        $subs = $subs->filter(fn ($s) => $accounts->has($s->account_id));
        $courtesy = AccountCourtesy::tableReady()
            ? AccountCourtesy::query()->current()->pluck('account_id')->unique()->filter(fn ($id) => $accounts->has($id))->count() : 0;
        $delinquent = $subs->filter(fn ($s) => $s->status === 'past_due' || ($s->status === 'suspended' && in_array($accounts[$s->account_id]->status_reason ?? null, ['inadimplencia', 'estorno'], true))
            || (($accounts[$s->account_id]->status ?? null) === 'suspended' && in_array($accounts[$s->account_id]->status_reason ?? null, ['inadimplencia', 'estorno'], true)))->count();
        $paid = fn ($from) => (int) Invoice::query()->where('status', 'paid')->where('billing_type', '!=', 'MANUAL')->where('paid_at', '>=', $from)
            ->whereNotIn('account_id', $test->keys()->all() ?: [''])->sum('amount_cents');
        $wa = UsageCounter::query()->where('period', now()->format('Y-m'))->selectRaw('SUM(whatsapp_in) wa_in, SUM(whatsapp_out) wa_out')->first();

        return [
            'pf' => $accounts->where('person_type', 'pf')->count(),
            'pj' => $accounts->where('person_type', '!=', 'pf')->count(),
            'ativos' => $subs->where('status', 'active')->count(),
            'aguardando' => $subs->where('status', 'pending')->count(),
            'inadimplentes' => $delinquent,
            'cancelados' => $subs->where('status', 'canceled')->count(),
            'cortesia' => $courtesy,
            'teste_antigo' => $subs->where('status', 'trialing')->count(),
            'receita_mes' => $paid(now()->startOfMonth()),
            'receita_ano' => $paid(now()->startOfYear()),
            'mrr' => $subs->whereIn('status', ['active', 'past_due'])->sum(fn ($s) => $s->cycle === 'yearly' ? intdiv($s->price_cents, 12) : $s->price_cents),
            'wa_in' => (int) ($wa->wa_in ?? 0), 'wa_out' => (int) ($wa->wa_out ?? 0),
        ];
    }

    public function usage(): View
    {
        $period = request()->query('mes', now()->format('Y-m'));
        $rows = UsageCounter::query()->where('period', $period)->orderByDesc('whatsapp_in')->get();
        $accounts = Account::query()->with('subscription.plan')->whereIn('id', $rows->pluck('account_id'))->get()->keyBy('id');

        return view('admin.usage', ['rows' => $rows, 'accounts' => $accounts, 'period' => $period]);
    }
}
