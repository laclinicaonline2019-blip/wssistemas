<?php

namespace Tests;

use App\Core\Tenancy\TenantContext;
use App\Models\Account;
use App\Models\Company;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Ai\AiGateway;
use App\Services\Billing\BillingService;
use App\Services\WhatsApp\OfficialNumber;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\Legal;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new PlanSeeder)->run();
        config(['wsf.security.account_admin_2fa' => false, 'wsf.security.platform_admin_2fa' => false]);
        WhatsAppClient::$sent = [];
        OfficialNumber::flush();
        // 1.1.18: a IA externa vem DESLIGADA; os testes anteriores (que exercitam a IA com fornecedor simulado) ligam aqui
        AiGateway::resetCache();
        PlatformSetting::put(AiGateway::EXTERNAL_KEY, true);
        Legal::flush();
    }

    /** @return array{0: Account, 1: User, 2: list<Company>} */
    protected function makeClient(string $plan = 'empresarial', array $companies = ['Empresa A'], ?string $email = null): array
    {
        $email ??= 'admin'.uniqid().'@teste.local';
        [$account, $user, $first] = app(AccountService::class)->register([
            'name' => 'Cliente '.uniqid(), 'person_type' => 'pj', 'email' => $email, 'company_name' => $companies[0],
            'admin_name' => 'Admin', 'admin_email' => $email, 'password' => 'Senha@Forte123',
        ], Plan::query()->where('code', $plan)->firstOrFail());
        $list = [$first];
        $this->ctx()->runFor($account->id, function () use ($companies, &$list, $first) {
            $first->update(['alias' => 'A']);
            foreach (array_slice($companies, 1) as $i => $name) {
                $list[] = app(AccountService::class)->createCompany(['name' => $name, 'alias' => chr(66 + $i), 'person_type' => 'pj'], false);
            }
        });

        return [$account->fresh('subscription.plan'), $user, $list];
    }

    protected function addMember(Account $account, string $role, array $companyIds = [], bool $all = false): User
    {
        $u = User::query()->create(['name' => ucfirst($role), 'email' => $role.uniqid().'@teste.local', 'password' => 'Senha@Forte123']);
        $this->ctx()->runFor($account->id, function () use ($account, $u, $role, $companyIds, $all) {
            $m = Membership::query()->create(['account_id' => $account->id, 'user_id' => $u->id, 'role' => $role, 'all_companies' => $all, 'status' => 'active']);
            $m->companies()->sync(array_fill_keys($companyIds, ['account_id' => $account->id]));
        });

        return $u;
    }

    protected function ctx(): TenantContext
    {
        return app(TenantContext::class);
    }

    protected function inAccount(Account $account, \Closure $fn): mixed
    {
        return $this->ctx()->runFor($account->id, $fn);
    }

    /** CPF válido (dígitos verificadores corretos) a partir de uma semente. */
    protected static function cpf(int $seed): string
    {
        $b = str_pad((string) (100000000 + $seed * 7919 % 899999999), 9, '0', STR_PAD_LEFT);
        foreach ([10, 11] as $w) {
            $sum = 0;
            for ($i = 0; $i < $w - 1; $i++) {
                $sum += (int) $b[$i] * ($w - $i);
            }
            $r = ($sum * 10) % 11;
            $b .= $r === 10 ? '0' : (string) $r;
        }

        return $b;
    }

    /** CNPJ válido a partir de uma semente. */
    protected static function cnpj(int $seed): string
    {
        $b = str_pad((string) (10000000 + $seed * 7919 % 89999999), 8, '0', STR_PAD_LEFT).'0001';
        foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $w) {
            $sum = 0;
            foreach ($w as $i => $m) {
                $sum += (int) $b[$i] * $m;
            }
            $r = $sum % 11;
            $b .= $r < 2 ? '0' : (string) (11 - $r);
        }

        return $b;
    }

    private static int $seq = 0;

    /** Dados válidos do cadastro público (1.1.18: CPF/CNPJ e celular obrigatórios). */
    protected function signupData(array $over = []): array
    {
        $n = ++self::$seq + random_int(1, 50000);
        $pf = ($over['person_type'] ?? 'pj') === 'pf';

        return $over + ['person_type' => 'pj', 'name' => 'Cliente '.$n, 'admin_name' => 'Responsável', 'document' => $pf ? self::cpf($n) : self::cnpj($n),
            'phone' => '119'.str_pad((string) (10000000 + $n), 8, '0', STR_PAD_LEFT), 'email' => 'cad'.$n.'@t.local',
            'password' => 'Senha@Forte123', 'password_confirmation' => 'Senha@Forte123', 'accept' => '1'];
    }

    /** Confirma o primeiro pagamento da conta (gateway simulado) — libera o acesso. */
    protected function payFirstInvoice(Account $account): void
    {
        $billing = app(BillingService::class);
        $this->ctx()->runAsSystem(function () use ($account, $billing) {
            $inv = $billing->checkout($account->fresh());
            if ($inv) {
                $billing->markInvoicePaidManually($inv, 'pagamento de teste', null);
            }
        });
    }
}
