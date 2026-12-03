<?php

namespace App\Modules\Platform\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Platform\Http\Requests\SignupRequest;
use App\Modules\Platform\Models\SaasPlan;
use App\Modules\Platform\Services\SignupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

/** Venda online (Fase 21): página pública de planos e cadastro da clínica. */
class SignupController extends Controller
{
    public function plans(): View
    {
        return view('public.plans', ['plans' => $this->activePlans(), 'signupEnabled' => $this->enabled()]);
    }

    public function show(Request $request): View|RedirectResponse
    {
        if (! $this->enabled()) {
            return redirect()->route('public.plans');
        }

        $plans = $this->activePlans();
        abort_if($plans->isEmpty(), 404);

        $selected = $plans->firstWhere('code', $request->query('plano', old('plan'))) ?? $plans->first();
        $cycle = $request->query('ciclo', old('cycle', 'monthly'));

        return view('public.signup', [
            'plans' => $plans, 'selected' => $selected,
            'cycle' => array_key_exists($cycle, Subscription::CYCLES) ? $cycle : 'monthly',
            'formToken' => Crypt::encryptString((string) now()->timestamp),
        ]);
    }

    public function store(SignupRequest $request, SignupService $signup): RedirectResponse
    {
        abort_unless($this->enabled(), 404);

        ['admin' => $admin, 'company' => $company] = $signup->register($request->validated(), $request->ip());

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', "Bem-vindo! A clínica {$company->trade_name} está pronta. Comece cadastrando os médicos e montando a agenda — os vídeos em \"Ajuda e tutoriais\" mostram o passo a passo.");
    }

    private function enabled(): bool
    {
        return (bool) config('wsfacilitsaude.signup.enabled');
    }

    private function activePlans()
    {
        return SaasPlan::query()->where('is_active', true)->orderBy('price_monthly_cents')->get();
    }
}
