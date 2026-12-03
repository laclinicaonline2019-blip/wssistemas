<?php

namespace App\Modules\Platform\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\TenantContext;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\SubscriptionService;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Mail\SignupWelcomeMail;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\SaasPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Contratação online (Fase 21): a própria clínica se cadastra em /contratar.
 * Mesmo provisionamento do Super Admin (empresa + matriz + perfis + admin),
 * em TESTE GRÁTIS no plano/ciclo escolhido. A régua de cobrança (billing:run)
 * emite a primeira fatura antes do fim do teste e bloqueia se não houver pagamento.
 */
class SignupService
{
    public function __construct(
        private readonly CompanyProvisioningService $provisioning,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{plan: string, cycle: string, legal_name: string, trade_name: string, document: string, phone: string, city?: string|null, state?: string|null, admin_name: string, admin_email: string, admin_password: string}  $data
     * @return array{company: Company, admin: User}
     */
    public function register(array $data, ?string $ip): array
    {
        $plan = SaasPlan::query()->where('code', $data['plan'])->where('is_active', true)->firstOrFail();

        $result = $this->context->runAsSystem(fn () => DB::transaction(function () use ($data, $plan, $ip) {
            $r = $this->provisioning->provision(
                company: [
                    'legal_name' => $data['legal_name'], 'trade_name' => $data['trade_name'], 'document' => $data['document'],
                    'email' => $data['admin_email'], 'phone' => $data['phone'],
                    'saas_plan_id' => $plan->id, 'status' => Company::STATUS_TRIAL,
                ],
                headquarters: ['name' => $data['trade_name'].' — Matriz', 'city' => $data['city'] ?? null, 'state' => isset($data['state']) ? strtoupper($data['state']) : null],
                admin: ['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => $data['admin_password'], 'must_change_password' => false],
            );

            $r['company']->forceFill([
                'signup_source' => 'online',
                'terms_version' => (string) config('wsfacilitsaude.legal.terms_version'),
                'terms_accepted_at' => now(),
                'terms_accepted_ip' => $ip,
            ])->save();

            $cycle = array_key_exists($data['cycle'], Subscription::CYCLES) ? $data['cycle'] : 'monthly';
            app(SubscriptionService::class)->for($r['company'])->forceFill(['cycle' => $cycle])->save();

            $this->audit->record('company.signup_online', $r['company'], new: [
                'plan' => $plan->code, 'cycle' => $cycle, 'terms_version' => $r['company']->terms_version,
            ], companyId: $r['company']->id, actorType: 'system');

            return $r;
        }));

        $this->sendWelcome($result['company'], $result['admin'], $plan);

        return ['company' => $result['company'], 'admin' => $result['admin']];
    }

    private function sendWelcome(Company $company, User $admin, SaasPlan $plan): void
    {
        try {
            Mail::to($admin->email)->send(new SignupWelcomeMail($company->trade_name, $admin->name, $plan->name, $company->trial_ends_at?->timezone(SubscriptionService::TZ)->format('d/m/Y')));

            if ($notify = config('wsfacilitsaude.signup.notify_email')) {
                Mail::to($notify)->send(new SignupWelcomeMail($company->trade_name, 'equipe', $plan->name, $company->trial_ends_at?->timezone(SubscriptionService::TZ)->format('d/m/Y'), forPlatform: true));
            }
        } catch (Throwable $e) {
            // O cadastro já foi concluído; e-mail é só aviso.
            Log::warning('signup.welcome_mail_failed', ['company_id' => $company->id, 'error' => $e->getMessage()]);
        }
    }
}
