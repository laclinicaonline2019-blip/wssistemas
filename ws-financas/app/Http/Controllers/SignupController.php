<?php

namespace App\Http\Controllers;

use App\Core\Security\PasswordRules;
use App\Core\Support\BusinessRule;
use App\Core\Tenancy\TenantContext;
use App\Core\Validation\Document;
use App\Models\Plan;
use App\Models\ReportPreference;
use App\Services\AccountService;
use App\Services\WhatsApp\Activation;
use App\Support\Legal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * 1.1.18 — cadastro público em etapas, sem teste grátis:
 *   1. dados (pessoa física OU jurídica) → 2. plano → 3. ativação do WhatsApp → 4. pagamento → 5. liberação automática.
 * Esta tela é a etapa 1; as demais ficam em /app/contratar (OnboardingController), retomáveis a qualquer momento.
 */
class SignupController extends Controller
{
    public function show(Request $request): View
    {
        $type = in_array($request->query('tipo'), ['pf', 'pj'], true) ? $request->query('tipo') : null;
        $selected = (string) $request->query('plano', '');
        if (! $type && $selected !== '') {
            $type = Plan::query()->where('code', explode('|', $selected)[0])->first()?->audience() === 'pf' ? 'pf' : null;
        }

        return view('auth.signup', ['type' => old('person_type', $type), 'selected' => $selected,
            'cycle' => in_array($request->query('ciclo'), ['monthly', 'yearly', 'mensal', 'anual'], true) ? (in_array($request->query('ciclo'), ['yearly', 'anual'], true) ? 'yearly' : 'monthly') : null]);
    }

    public function store(Request $request, AccountService $accounts): RedirectResponse
    {
        $pf = $request->input('person_type') === 'pf';
        $d = $request->validate([
            'person_type' => ['required', 'in:pf,pj'],
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'document' => ['required', 'string', 'max:20', new Document],
            'admin_name' => [$pf ? 'nullable' : 'required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'confirmed', PasswordRules::default()],
            'plan' => ['nullable', 'string', 'max:50'],
            'cycle' => ['nullable', 'in:monthly,yearly'],
            'accept' => ['accepted'],
            'two_factor' => ['nullable', 'boolean'],
            'report_weekly' => ['nullable', 'boolean'], 'report_monthly' => ['nullable', 'boolean'], 'report_whatsapp' => ['nullable', 'boolean'], 'report_email' => ['nullable', 'boolean'],
        ], [
            'accept.accepted' => 'É preciso aceitar os termos de uso e a política de privacidade.',
            'document.required' => $pf ? 'Informe o CPF.' : 'Informe o CNPJ.',
            'phone.required' => 'Informe o celular do WhatsApp com DDD.',
        ]);
        $doc = preg_replace('/\D/', '', $d['document']);
        if (($pf && strlen($doc) !== 11) || (! $pf && strlen($doc) !== 14)) {
            return back()->withInput()->withErrors(['document' => $pf ? 'Para pessoa física, informe um CPF (11 dígitos).' : 'Para pessoa jurídica, informe um CNPJ (14 dígitos).']);
        }
        if (! Activation::validPhone($d['phone'])) {
            return back()->withInput()->withErrors(['phone' => 'Informe o celular do WhatsApp com DDD. Ex.: (11) 98765-4321']);
        }

        // plano vindo do site (pré-selecionado) ou o primeiro disponível para o tipo de pessoa — confirmado na etapa 2
        $options = Plan::forSignup($d['person_type']);
        [$code] = array_pad(explode('|', (string) ($d['plan'] ?? ''), 2), 2, '');
        $plan = $code !== '' ? $options->firstWhere('code', $code) : $options->first();
        if ($code !== '' && ! $plan) {
            $p = Plan::query()->where('code', $code)->first();

            return back()->withInput()->withErrors(['plan' => $p && $p->active && $p->isPersonal()
                ? 'O plano '.$p->name.' é só para pessoa física (CPF). Na próxima etapa você escolhe um plano para empresas.'
                : 'O plano escolhido não está disponível para '.($pf ? 'pessoa física' : 'pessoa jurídica').'. Escolha outro na próxima etapa.']);
        }
        if (! $plan) {
            return back()->withInput()->with('error', 'Nenhum plano disponível para contratação no momento. Fale com o suporte.');
        }
        $withAi = str_ends_with((string) ($d['plan'] ?? ''), '|ia') && $plan->sellsAi();
        if (! $plan->sellsCycle($d['cycle'] ?? 'monthly', $withAi)) {
            $d['cycle'] = 'monthly';   // anual não oferecido neste plano: começa no mensal (o cliente confirma na etapa 2)
        }

        try {
            [$account, $user] = $accounts->registerPending([
                'name' => trim($d['name']), 'person_type' => $d['person_type'], 'document' => $doc, 'email' => $d['email'],
                'phone' => preg_replace('/\D/', '', $d['phone']), 'company_name' => trim($d['name']),
                'admin_name' => $pf ? trim($d['name']) : trim((string) $d['admin_name']), 'admin_email' => $d['email'], 'password' => $d['password'],
            ], $plan, $d['cycle'] ?? 'monthly', $withAi);
        } catch (BusinessRule $e) {
            return back()->withInput()->withErrors([in_array($e->reason, ['email', 'document'], true) ? $e->reason : 'email' => $e->getMessage()]);
        }
        Legal::recordAcceptance($account->id, $user->id, $request);

        // relatórios automáticos: padrão semanal e mensal por e-mail; pelo WhatsApp só com a autorização da etapa 3
        $pick = fn (string $k, bool $default) => $request->has($k) ? $request->boolean($k) : $default;
        app(TenantContext::class)->runFor($account->id, fn () => ReportPreference::query()->create([
            'weekly' => $pick('report_weekly', true), 'monthly' => $pick('report_monthly', true), 'via_whatsapp' => $pick('report_whatsapp', false) && $plan->has('whatsapp'),
            'via_email' => $pick('report_email', true),
        ]));

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('signup_phone', preg_replace('/\D/', '', $d['phone']));
        // verificação em duas etapas: obrigatória só se a plataforma exigir; para o cliente é escolha dele
        if ($user->requiresTwoFactor() || $request->boolean('two_factor')) {
            return redirect()->route('security.2fa')->with('ok', 'Conta criada! Ative a verificação em duas etapas e depois continue a contratação.');
        }

        return redirect()->route('onboarding')->with('ok', 'Conta criada! Agora escolha o plano.');
    }
}
