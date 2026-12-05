<?php

namespace App\Http\Controllers;

use App\Core\Support\BusinessRule;
use App\Core\Tenancy\TenantContext;
use App\Models\Account;
use App\Models\AccountMeta;
use App\Models\Invoice;
use App\Models\Plan;
use App\Services\Billing\BillingService;
use App\Services\WhatsApp\Activation;
use App\Services\WhatsApp\InboundProcessor;
use App\Services\WhatsApp\OfficialNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 1.1.18 — contratação em etapas, retomável: plano → WhatsApp → pagamento → liberação automática.
 * Acessível ANTES do pagamento (é a única área liberada, com assinatura, privacidade e suporte).
 */
class OnboardingController extends Controller
{
    public function __construct(private readonly BillingService $billing, private readonly Activation $activation) {}

    /** Etapa atual da conta. */
    public function step(Account $account): string
    {
        if (! $account->awaitingPayment()) {
            return 'concluido';
        }
        $meta = AccountMeta::for($account->id);
        $saved = $meta->signup_step ?: 'plano';
        if ($saved === 'plano') {
            return 'plano';
        }
        if ($saved === 'whatsapp' && ! $this->activation->confirmed($account)) {
            return 'whatsapp';
        }

        return 'pagamento';
    }

    public function show(Request $request): View|RedirectResponse
    {
        $account = $request->attributes->get('account')->load('subscription.plan');
        $step = $this->step($account);
        if ($step === 'concluido' && ! $request->boolean('ok')) {
            // acabou de ser liberado (até 15 min): mostra a confirmação; depois disso, vai direto ao painel
            $done = AccountMeta::query()->find($account->id)?->onboarding_done_at;

            return $done && $done->gt(now()->subMinutes(15)) ? redirect()->route('onboarding', ['ok' => 1]) : redirect()->route('app');
        }
        if ($step !== 'concluido' && $request->boolean('trocar')) {
            $step = 'plano';
        } elseif ($step === 'pagamento' && $request->boolean('whatsapp') && ! $this->activation->confirmed($account)) {
            $step = 'whatsapp';
        }
        $act = $this->activation->current($account);
        $sub = $account->subscription;
        $invoice = $sub ? Invoice::query()->where('subscription_id', $sub->id)->whereIn('status', ['pending', 'overdue'])->latest('due_date')->first() : null;
        $mock = $this->billing->gateway()->name() === 'mock';

        return view('onboarding.show', [
            'account' => $account, 'step' => $step, 'sub' => $sub, 'plans' => Plan::forSignup($account->person_type ?: 'pj'),
            'activation' => $act, 'confirmed' => $this->activation->confirmed($account),
            'waLink' => $act && ! $act->confirmed_at ? OfficialNumber::link($act->message()) : null, 'official' => OfficialNumber::display(),
            'phone' => $act?->phone ?? $request->session()->get('signup_phone') ?? $account->phone,
            'invoice' => $invoice, 'mock' => $mock, 'canSimulate' => $mock && ! app()->isProduction(),
            'canManage' => $request->user()->can('assinatura.gerenciar') || $this->isAdmin($request),
        ]);
    }

    /** Situação (consultada pela tela a cada poucos segundos: WhatsApp ativado? pagamento confirmado?). */
    public function status(Request $request): JsonResponse
    {
        $account = $request->attributes->get('account');
        $account->unsetRelation('subscription');
        $account->forgetCourtesy();
        $act = $this->activation->current($account);

        return response()->json([
            'etapa' => $this->step($account),
            'whatsapp' => $act?->confirmed_at ? 'ativado' : ($act ? ($act->expired() ? 'expirado' : 'aguardando') : 'nao_iniciado'),
            'pago' => ! $account->awaitingPayment(),
        ])->header('Cache-Control', 'no-store');
    }

    public function plan(Request $request): RedirectResponse
    {
        $d = $request->validate(['plan' => ['required', 'string', 'max:50'], 'cycle' => ['required', 'in:monthly,yearly']]);
        $account = $request->attributes->get('account')->load('subscription.plan');
        if (! $account->awaitingPayment()) {
            return redirect()->route('billing.show');
        }
        [$code, $opt] = array_pad(explode('|', $d['plan'], 2), 2, '');
        $plan = Plan::forSignup($account->person_type ?: 'pj')->firstWhere('code', $code);
        $withAi = $opt === 'ia' && $plan?->sellsAi();
        if (! $plan || ! $plan->sellsCycle($d['cycle'], (bool) $withAi)) {
            return back()->with('error', $plan ? 'A modalidade '.($d['cycle'] === 'yearly' ? 'anual' : 'mensal').' não está disponível para este plano. Escolha outra.' : 'Plano indisponível para contratação. Escolha outro.');
        }
        try {
            $this->billing->choosePending($account, $plan, $d['cycle'], (bool) $withAi);
        } catch (BusinessRule $e) {
            return back()->with('error', $e->getMessage());
        }
        $account->unsetRelation('subscription');
        $meta = AccountMeta::for($account->id);
        if ($meta->signup_step === 'plano' || ! $meta->signup_step) {
            $meta->update(['signup_step' => 'whatsapp']);
        }
        if (! $account->awaitingPayment()) {   // plano gratuito: sem cobrança
            $meta->update(['signup_step' => 'concluido', 'onboarding_done_at' => now()]);

            return redirect()->route('app')->with('ok', 'Plano gratuito ativado. Bem-vindo!');
        }

        return redirect()->route('onboarding')->with('ok', 'Plano escolhido: '.$plan->name.'. Agora ative o seu WhatsApp.');
    }

    public function whatsapp(Request $request): RedirectResponse
    {
        $d = $request->validate(['phone' => ['required', 'string', 'max:20'], 'auto_messages' => ['nullable', 'boolean']]);
        $account = $request->attributes->get('account');
        try {
            $this->activation->start($account, $request->user()->id, $d['phone'], $request->boolean('auto_messages'));
        } catch (BusinessRule $e) {
            return back()->withInput()->withErrors(['phone' => $e->getMessage()]);
        }

        return redirect()->route('onboarding')->with('ok', 'Código gerado. Toque em "Ativar meu WhatsApp" e envie a mensagem.');
    }

    public function newCode(Request $request): RedirectResponse
    {
        try {
            $this->activation->regenerate($request->attributes->get('account'), $request->user()->id);
        } catch (BusinessRule $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('onboarding')->with('ok', 'Novo código gerado. O anterior não vale mais.');
    }

    /** O cliente pode ativar o WhatsApp depois (menu WhatsApp); o pagamento continua obrigatório. */
    public function skipWhatsapp(Request $request): RedirectResponse
    {
        $account = $request->attributes->get('account');
        AccountMeta::for($account->id)->update(['signup_step' => 'pagamento']);

        return redirect()->route('onboarding')->with('ok', 'Tudo bem — você pode ativar o WhatsApp depois, no menu WhatsApp.');
    }

    /** Só no modo simulado fora de produção: simula o cliente enviando a mensagem com o código. */
    public function simulateWhatsapp(Request $request): RedirectResponse
    {
        abort_unless(config('services.whatsapp.mode', 'mock') === 'mock' && ! app()->isProduction(), 404);
        $act = $this->activation->current($request->attributes->get('account'));
        abort_unless($act && ! $act->confirmed_at, 404);
        app(TenantContext::class)->clear();
        app(InboundProcessor::class)->process(['from' => $act->phone, 'type' => 'text', 'text' => $act->message(),
            'wamid' => 'wamid.simulado.'.bin2hex(random_bytes(8)), 'timestamp' => time()]);

        return redirect()->route('onboarding')->with('ok', 'Mensagem simulada enviada.');
    }

    public function pay(Request $request): RedirectResponse
    {
        $account = $request->attributes->get('account');
        if (! $account->awaitingPayment()) {
            return redirect()->route('app');
        }
        try {
            $invoice = $this->billing->checkout($account);
        } catch (BusinessRule $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Não foi possível gerar a cobrança agora. Tente novamente em instantes ou fale com o suporte.');
        }
        AccountMeta::for($account->id)->update(['signup_step' => 'pagamento']);
        if ($invoice?->invoice_url) {
            return redirect()->away($invoice->invoice_url);
        }

        return redirect()->route('onboarding')->with('ok', $invoice ? 'Cobrança gerada.' : 'Pagamento já confirmado.');
    }

    private function isAdmin(Request $request): bool
    {
        return $request->attributes->get('membership')?->role === 'admin';
    }
}
