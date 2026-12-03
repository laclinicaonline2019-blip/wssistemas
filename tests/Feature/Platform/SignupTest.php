<?php

namespace Tests\Feature\Platform;

use App\Core\Tenancy\TenantContext;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Mail\SignupWelcomeMail;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\SaasPlan;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Fase 21 — contratação online: página de planos, cadastro da clínica, aceite dos termos e proteções. */
class SignupTest extends TestCase
{
    private SaasPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->plan = SaasPlan::create(['code' => 'pro', 'name' => 'Profissional', 'price_monthly_cents' => 49900, 'price_yearly_cents' => 499000, 'trial_days' => 14,
            'limits' => ['max_users' => 20, 'ai_enabled' => true, 'whatsapp_enabled' => true]]);
        SaasPlan::create(['code' => 'antigo', 'name' => 'Plano Antigo', 'price_monthly_cents' => 100, 'price_yearly_cents' => 1000, 'trial_days' => 0, 'is_active' => false]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'plan' => 'pro', 'cycle' => 'yearly',
            'legal_name' => 'Clínica Sorriso Ltda', 'trade_name' => 'Clínica Sorriso', 'document' => '11.222.333/0001-81',
            'phone' => '(11) 98888-7777', 'city' => 'Campinas', 'state' => 'sp',
            'admin_name' => 'Marina Dona', 'admin_email' => 'Marina@Sorriso.test',
            'admin_password' => self::PASSWORD, 'admin_password_confirmation' => self::PASSWORD,
            'accept_terms' => '1', 'website' => '',
            'form_token' => Crypt::encryptString((string) (now()->timestamp - 30)),
        ], $overrides);
    }

    public function test_pricing_page_is_public_and_lists_only_active_plans(): void
    {
        $this->get('/planos')->assertOk()
            ->assertSee('Profissional')->assertSee('R$ 499,00')->assertSee('14 dias grátis')
            ->assertDontSee('Plano Antigo')
            ->assertSee(route('public.signup', ['plano' => 'pro']), false);

        $this->get('/contratar?plano=pro&ciclo=yearly')->assertOk()->assertSee('Crie a conta da sua clínica')->assertSee('name="form_token"', false);
        $this->get('/termos-de-uso')->assertOk()->assertSee('Termos de Uso');
        $this->get('/politica-de-privacidade')->assertOk()->assertSee('operadora');
    }

    public function test_clinic_signs_up_online_and_lands_in_its_own_isolated_account(): void
    {
        $this->post('/contratar', $this->payload(), ['REMOTE_ADDR' => '203.0.113.7'])
            ->assertRedirect(route('home'))->assertSessionHas('success');

        $company = Company::query()->where('document', '11222333000181')->firstOrFail();
        $this->assertSame(Company::STATUS_TRIAL, $company->status);
        $this->assertSame($this->plan->id, $company->saas_plan_id);
        $this->assertSame('online', $company->signup_source);
        $this->assertSame(config('wsfacilitsaude.legal.terms_version'), $company->terms_version);
        $this->assertNotNull($company->terms_accepted_at);
        $this->assertSame('203.0.113.7', $company->terms_accepted_ip);
        $this->assertSame('SP', DB::table('branches')->where('company_id', $company->id)->value('state'));

        $sub = Subscription::query()->where('company_id', $company->id)->firstOrFail();
        $this->assertSame('trialing', $sub->status);
        $this->assertSame('yearly', $sub->cycle);

        $admin = User::query()->where('email', 'marina@sorriso.test')->firstOrFail();
        $this->assertSame($company->id, $admin->company_id);
        $this->assertFalse((bool) $admin->must_change_password);
        $this->assertTrue(app(TenantContext::class)->runFor($company->id, fn () => $admin->hasPermission('usuario.criar', '__company_wide__')));
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('audit_logs', ['action' => 'company.signup_online', 'company_id' => $company->id]);
        Mail::assertSent(SignupWelcomeMail::class, fn ($m) => $m->hasTo('marina@sorriso.test') && ! $m->forPlatform);

        // Entra direto no painel da própria clínica e não vê dados de nenhuma outra.
        $other = $this->createClinic('Clínica Vizinha');
        $this->get('/')->assertOk()->assertSee('Clínica Sorriso')->assertDontSee('Clínica Vizinha');
        $this->assertNotSame($other['company']->id, $company->id);
    }

    public function test_platform_team_is_notified_when_configured(): void
    {
        config(['wsfacilitsaude.signup.notify_email' => 'vendas@plataforma.test']);
        $this->post('/contratar', $this->payload())->assertRedirect(route('home'));
        Mail::assertSent(SignupWelcomeMail::class, fn ($m) => $m->hasTo('vendas@plataforma.test') && $m->forPlatform);
    }

    public function test_terms_must_be_accepted(): void
    {
        $this->from('/contratar')->post('/contratar', $this->payload(['accept_terms' => null]))
            ->assertRedirect('/contratar')->assertSessionHasErrors('accept_terms');
        $this->assertSame(0, Company::query()->count());
    }

    public function test_duplicate_cnpj_or_email_and_inactive_plan_are_rejected(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $existing = $this->createClinic('Clínica Existente');
        $this->post('/contratar', $this->payload(['document' => $existing['company']->document]))->assertSessionHasErrors('document');
        $this->post('/contratar', $this->payload(['admin_email' => $existing['admin']->email]))->assertSessionHasErrors('admin_email');
        $this->post('/contratar', $this->payload(['plan' => 'antigo']))->assertSessionHasErrors('plan');
        $this->post('/contratar', $this->payload(['document' => '11.222.333/0001-82']))->assertSessionHasErrors('document');
        $this->post('/contratar', $this->payload(['admin_password_confirmation' => 'outra']))->assertSessionHasErrors('admin_password');
        $this->assertSame(1, Company::query()->count());
    }

    public function test_bots_are_blocked_by_honeypot_and_minimum_time(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->post('/contratar', $this->payload(['website' => 'http://spam.test']))->assertSessionHasErrors('website');
        $this->post('/contratar', $this->payload(['form_token' => Crypt::encryptString((string) now()->timestamp)]))->assertSessionHasErrors('form_token');
        $this->post('/contratar', $this->payload(['form_token' => 'forjado']))->assertSessionHasErrors('form_token');
        $this->assertSame(0, Company::query()->count());
    }

    public function test_signup_is_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/contratar', $this->payload(['accept_terms' => null]), ['REMOTE_ADDR' => '198.51.100.9']);
        }
        $this->post('/contratar', $this->payload(), ['REMOTE_ADDR' => '198.51.100.9'])->assertStatus(429);
    }

    public function test_signup_can_be_disabled(): void
    {
        config(['wsfacilitsaude.signup.enabled' => false]);
        $this->get('/contratar')->assertRedirect(route('public.plans'));
        $this->get('/planos')->assertOk()->assertDontSee('Começar teste grátis');
        $this->post('/contratar', $this->payload())->assertNotFound();
        $this->assertSame(0, Company::query()->count());
    }

    public function test_logged_in_users_are_not_sent_to_signup(): void
    {
        ['admin' => $admin] = $this->createClinic();
        $this->actingAs($admin)->get('/contratar')->assertRedirect();
    }

    public function test_super_admin_sees_signup_origin_and_terms_acceptance(): void
    {
        $this->post('/contratar', $this->payload())->assertRedirect(route('home'));
        auth()->logout();
        $company = Company::query()->firstOrFail();

        $super = $this->context()->runAsSystem(function () {
            $u = new User(['name' => 'Root', 'email' => 'root@example.test', 'password' => self::PASSWORD]);
            $u->is_super_admin = true;
            $u->save();

            return $u;
        });
        config(['wsfacilitsaude.security.super_admin_requires_2fa' => false]);

        $this->actingAs($super)->get(route('platform.companies.show', $company))->assertOk()
            ->assertSee('contratação online')->assertSee('Termos v'.config('wsfacilitsaude.legal.terms_version'));
    }
}
