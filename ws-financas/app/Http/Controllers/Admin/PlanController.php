<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Support\Money;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanAiPrice;
use App\Models\PlanChangeRequest;
use App\Services\Ai\AiGateway;
use Database\Seeders\PlanSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Planos configuráveis: preços, limites e recursos editáveis pelo proprietário. */
class PlanController extends Controller
{
    public function index(): View
    {
        PlanSeeder::tiers();   // 1.1.7: garante os planos por faixa (inativos, preço zero) sem alterar os existentes

        return view('admin.plans', [
            'plans' => Plan::query()->withCount(['subscriptions' => fn ($q) => $q->whereIn('status', ['trialing', 'active', 'past_due'])])->orderBy('sort')->get(),
            'requests' => app(TenantContext::class)->runAsSystem(fn () => PlanChangeRequest::query()->with('account', 'fromPlan', 'toPlan')->latest()->limit(50)->get()),
        ]);
    }

    /** Pedido de mudança de plano (ex.: personalizado): registro do atendimento — a troca em si é feita na tela do cliente. */
    public function decideRequest(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', 'in:atendido,recusado']]);
        $r = app(TenantContext::class)->runAsSystem(function () use ($id, $d, $request) {
            $r = PlanChangeRequest::query()->findOrFail($id);
            $r->update(['status' => $d['status'], 'decided_by' => $request->user()->id, 'decided_at' => now()]);

            return $r;
        });
        $audit->log('plano.pedido_'.$d['status'], $r, ['cliente' => $r->account_id], accountId: $r->account_id);

        return back()->with('ok', 'Pedido marcado como '.$d['status'].'.');
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $plan = Plan::query()->create($this->data($request, null));
        $audit->log('plano.criar', $plan, $plan->only(['code', 'price_monthly_cents', 'price_yearly_cents']));
        $this->saveAi($request, $plan, $audit);

        return back()->with('ok', 'Plano criado.');
    }

    public function update(Request $request, Plan $plan, AuditLogger $audit): RedirectResponse
    {
        $before = $plan->only(['price_monthly_cents', 'price_yearly_cents', 'max_companies', 'max_users', 'features', 'active']);
        $plan->update($this->data($request, $plan));
        $audit->log('plano.editar', $plan, ['antes' => $before, 'depois' => $plan->only(array_keys($before))]);
        $this->saveAi($request, $plan, $audit);

        return back()->with('ok', 'Plano atualizado. Assinaturas existentes mantêm o preço contratado até a troca de plano.');
    }

    /** Preço COM IA (1.1.9). Vazio/0 = grátis; desmarcado = plano sem opção de IA separada. */
    private function saveAi(Request $request, Plan $plan, AuditLogger $audit): void
    {
        if (! AiGateway::tablesReady() || ! $request->has('ai_offered')) {
            return;
        }
        $row = PlanAiPrice::query()->firstOrNew(['plan_id' => $plan->id]);
        $row->fill(['offered' => $request->boolean('ai_offered'), 'price_monthly_cents' => Money::parse((string) $request->input('ai_price_monthly')) ?? 0,
            'price_yearly_cents' => Money::parse((string) $request->input('ai_price_yearly')) ?? 0])->save();
        $audit->log('plano.preco_ia', $plan, ['oferece' => $row->offered, 'mensal' => $row->price_monthly_cents, 'anual' => $row->price_yearly_cents]);
    }

    private function data(Request $request, ?Plan $plan): array
    {
        $d = $request->validate([
            'code' => [$plan ? 'nullable' : 'required', 'alpha_dash', 'max:40', Rule::unique('plans', 'code')->ignore($plan?->id)],
            'name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:500'],
            'price_monthly' => ['required', 'string', 'max:20'], 'price_yearly' => ['required', 'string', 'max:20'],
            'max_companies' => ['required', 'integer', 'min:0', 'max:10000'], 'kind' => ['nullable', Rule::in(array_keys(Plan::KINDS))], 'max_users' => ['required', 'integer', 'min:1', 'max:1000'],
            'whatsapp_messages_month' => ['required', 'integer', 'min:0'], 'ai_calls_month' => ['nullable', 'integer', 'min:0'],
            'ai_offered' => ['nullable', 'boolean'], 'ai_price_monthly' => ['nullable', 'string', 'max:20'], 'ai_price_yearly' => ['nullable', 'string', 'max:20'],
            'features' => ['array'], 'features.*' => [Rule::in(array_keys(Plan::FEATURES))], 'active' => ['boolean'], 'sort' => ['nullable', 'integer'],
        ]);
        $out = [
            'name' => $d['name'], 'description' => $d['description'] ?? null,
            'price_monthly_cents' => Money::parse($d['price_monthly']) ?? 0, 'price_yearly_cents' => Money::parse($d['price_yearly']) ?? 0,
            'max_companies' => $d['max_companies'], 'max_users' => $d['max_users'], 'whatsapp_messages_month' => $d['whatsapp_messages_month'], 'ai_calls_month' => (int) ($d['ai_calls_month'] ?? $plan?->ai_calls_month ?? 0),
            'features' => array_fill_keys($d['features'] ?? [], true), 'active' => $request->boolean('active'), 'sort' => (int) ($d['sort'] ?? 0),
            'kind' => $d['kind'] ?? ($plan?->kind ?? 'business'),
        ];
        if (! $plan) {
            $out['code'] = $d['code'];
        }

        return $out;
    }
}
