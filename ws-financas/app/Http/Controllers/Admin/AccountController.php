<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Support\BusinessRule;
use App\Core\Tenancy\TenantContext;
use App\Core\Validation\Document;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountCourtesy;
use App\Models\AccountMeta;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\SubscriptionEvent;
use App\Models\UsageCounter;
use App\Services\AccountService;
use App\Services\Billing\BillingService;
use App\Services\MailDelivery;
use App\Services\PrivacyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/** Proprietário: clientes, assinaturas, suspensão/ativação/cancelamento. Não exibe lançamentos financeiros dos clientes. */
class AccountController extends Controller
{
    public function __construct(private readonly BillingService $billing) {}

    public function index(Request $request): View
    {
        $q = Account::query()->with('subscription.plan')->withCount(['companies', 'memberships'])->latest();
        if ($s = trim((string) $request->query('busca'))) {
            $q->where(fn ($w) => $w->where('name', 'like', '%'.$s.'%')->orWhere('email', 'like', '%'.$s.'%'));
        }
        if ($st = $request->query('status')) {
            $q->whereHas('subscription', fn ($w) => $w->where('status', $st));
        }

        return view('admin.accounts', ['list' => $q->paginate(30)->withQueryString(), 'plans' => Plan::query()->orderBy('sort')->get()]);
    }

    /**
     * 1.1.18 — cliente criado pelo proprietário fica "aguardando pagamento" (sem teste grátis). Cortesia só se o
     * proprietário marcar (prazo em dias ou indeterminado); nunca automática.
     */
    public function store(Request $request, AccountService $accounts): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:160'], 'person_type' => ['required', 'in:pf,pj'], 'document' => ['nullable', 'string', 'max:20', new Document],
            'email' => ['required', 'email'], 'admin_name' => ['required', 'string', 'max:160'], 'plan' => ['required', 'exists:plans,code'], 'cycle' => ['required', 'in:monthly,yearly'],
            'courtesy' => ['nullable', 'in:nao,prazo,indeterminado'], 'courtesy_days' => ['nullable', 'integer', 'min:1', 'max:3650'], 'courtesy_reason' => ['nullable', 'string', 'max:200'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:365']]);
        $plan = Plan::query()->where('code', $d['plan'])->firstOrFail();
        try {
            [$account, $user] = $accounts->registerPending(['name' => $d['name'], 'person_type' => $d['person_type'], 'document' => ! empty($d['document']) ? preg_replace('/\D/', '', $d['document']) : null,
                'email' => $d['email'], 'company_name' => $d['name'], 'admin_name' => $d['admin_name'], 'admin_email' => $d['email'], 'password' => bin2hex(random_bytes(24))],
                $plan, $d['cycle']);
        } catch (BusinessRule $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        AccountMeta::for($account->id)->update(['signup_step' => 'plano']);
        $c = $d['courtesy'] ?? 'nao';
        if ($c !== 'nao') {
            $this->billing->grantCourtesy($account, $c === 'prazo' ? (int) ($d['courtesy_days'] ?? 30) : null, (string) ($d['courtesy_reason'] ?? 'cortesia na criação'), $request->user()->id);
        }
        $mail = app(MailDelivery::class)->sendPasswordLink($user->email, 'convite_cliente');
        $redirect = redirect()->route('admin.accounts.show', $account);

        return $mail['ok']
            ? $redirect->with('ok', 'Cliente criado. Enviamos ao administrador ('.$user->email.') o e-mail para definir a senha.')
            : $redirect->with('error', 'Cliente criado, mas o e-mail de convite NÃO foi enviado — '.$mail['dica'].' Depois de corrigir (Sistema e backups → E-mail), use "Reenviar convite".');
    }

    public function show(Account $account, TenantContext $ctx): View
    {
        $account->load('subscription.plan');

        return view('admin.account', [
            'a' => $account,
            'companies' => Company::query()->where('account_id', $account->id)->get(),
            'members' => Membership::query()->with('user')->where('account_id', $account->id)->get(),
            'invoices' => Invoice::query()->where('account_id', $account->id)->latest('due_date')->limit(36)->get(),
            'events' => SubscriptionEvent::query()->where('account_id', $account->id)->latest('id')->limit(50)->get(),
            'usage' => UsageCounter::query()->where('account_id', $account->id)->latest('period')->limit(6)->get(),
            'plans' => Plan::query()->orderBy('sort')->get(),
            'courtesy' => $account->courtesy(), 'meta' => AccountMeta::query()->find($account->id),
            'courtesies' => AccountCourtesy::tableReady() ? AccountCourtesy::query()->where('account_id', $account->id)->latest('created_at')->limit(10)->get() : collect(),
            'owner' => $this->ownerAccount($account),
        ]);
    }

    public function action(Request $request, Account $account): RedirectResponse
    {
        if ($request->input('action') === 'resend_invite') {
            $email = $request->validate(['email' => ['required', 'email']])['email'];
            $isMember = Membership::query()->withoutGlobalScopes()->where('account_id', $account->id)->whereHas('user', fn ($q) => $q->where('email', $email))->exists();
            abort_unless($isMember, 404);
            $mail = app(MailDelivery::class)->sendPasswordLink($email, 'reenvio_convite');
            app(AuditLogger::class)->log('cliente.reenviar_convite', $account, ['enviado' => $mail['ok']], accountId: $account->id);

            return back()->with($mail['ok'] ? 'ok' : 'error', $mail['ok'] ? 'Convite reenviado para '.$email.'.' : 'E-mail não enviado — '.$mail['dica']);
        }
        $d = $request->validate(['action' => ['required', 'in:suspend,reactivate,cancel,extend_trial,change_plan,courtesy,revoke_courtesy,mark_test,unmark_test'], 'reason' => ['nullable', 'string', 'max:200'],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'], 'indefinite' => ['nullable', 'boolean'], 'plan' => ['nullable', 'exists:plans,code'], 'cycle' => ['nullable', 'in:monthly,yearly']]);
        $uid = $request->user()->id;
        $account->load('subscription.plan');
        match ($d['action']) {
            'suspend' => $this->billing->suspend($account, $d['reason'] ?: 'manual', $uid),
            'reactivate' => $this->billing->reactivate($account, $uid),
            'cancel' => $this->billing->cancel($account, false, $uid, $d['reason'] ?: 'cancelado pelo proprietário'),
            'extend_trial' => $this->billing->extendTrial($account, (int) ($d['days'] ?? 7), $uid),
            'courtesy' => $this->billing->grantCourtesy($account, $request->boolean('indefinite') ? null : (int) ($d['days'] ?? 30), (string) ($d['reason'] ?? 'cortesia do proprietário'), $uid),
            'revoke_courtesy' => $this->billing->revokeCourtesy($account, $uid),
            'mark_test', 'unmark_test' => $this->markTest($account, $d['action'] === 'mark_test', $uid),
            'change_plan' => $this->billing->changePlan($account, Plan::query()->where('code', $d['plan'])->firstOrFail(), $d['cycle'] ?? $account->subscription->cycle, true),
        };

        return back()->with('ok', 'Ação registrada no histórico do cliente.');
    }

    private function markTest(Account $account, bool $on, string $uid): void
    {
        if ($on && $this->ownerAccount($account)) {
            throw new BusinessRule('Esta é a conta do proprietário da plataforma e não pode ser marcada como teste.');
        }
        AccountMeta::for($account->id)->update(['is_test' => $on, 'test_marked_by' => $on ? $uid : null, 'test_marked_at' => $on ? now() : null]);
        app(AuditLogger::class)->log($on ? 'cliente.marcar_teste' : 'cliente.desmarcar_teste', $account, [], accountId: $account->id);
    }

    /** A conta tem como membro um usuário proprietário da plataforma? (nunca pode ser excluída por aqui) */
    private function ownerAccount(Account $account): bool
    {
        return Membership::query()->withoutGlobalScopes()->where('account_id', $account->id)->whereHas('user', fn ($q) => $q->where('is_platform_admin', true))->exists();
    }

    /**
     * 1.1.18 — exclusão DEFINITIVA de conta de TESTE. Travas:
     *  - a conta precisa estar marcada como teste pelo proprietário (contas reais nunca são excluídas por aqui);
     *  - senha do proprietário + frase de confirmação;
     *  - não pode ser a conta do proprietário;
     *  - no Asaas de PRODUÇÃO, não pode haver pagamento recebido (aí o caminho é cancelar/estornar no Asaas);
     *  - a assinatura no Asaas é cancelada antes (sem novas cobranças).
     * Remove os dados da conta respeitando as relações (as tabelas filhas caem por cascata) e libera CPF/CNPJ, e-mail e
     * WhatsApp para novo cadastro. A auditoria é preservada (só ganha o registro da exclusão).
     */
    public function destroyTest(Request $request, Account $account, PrivacyService $privacy, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password'], 'confirm' => ['required', 'in:EXCLUIR CONTA DE TESTE']],
            ['password.current_password' => 'Senha incorreta.', 'confirm.in' => 'Digite EXCLUIR CONTA DE TESTE para confirmar.']);
        $meta = AccountMeta::query()->find($account->id);
        if (! $meta?->is_test) {
            return back()->with('error', 'Só contas marcadas como TESTE podem ser excluídas. Contas reais devem ser canceladas.');
        }
        if ($this->ownerAccount($account)) {
            return back()->with('error', 'A conta do proprietário da plataforma não pode ser excluída.');
        }
        $account->load('subscription');
        $sub = $account->subscription;
        $gw = $this->billing->gateway();
        if ($sub && $sub->gateway === 'asaas' && $sub->gateway_subscription_id) {
            try {
                if (! config('services.asaas.sandbox') && $gw->name() === 'asaas' && $gw->hasReceivedPayments($sub)) {
                    return back()->with('error', 'Esta conta tem pagamento recebido no Asaas de produção. Não é uma conta de teste: cancele a assinatura e trate o estorno no Asaas.');
                }
                if ($gw->name() === 'asaas') {
                    $gw->cancelSubscription($sub);
                }
            } catch (\Throwable $e) {
                report($e);

                return back()->with('error', 'Não foi possível consultar/cancelar a assinatura no Asaas agora. Nada foi excluído. Tente de novo em instantes.');
            }
        }
        $name = $account->name;
        $id = $account->id;
        DB::transaction(function () use ($account, $privacy, $id) {
            $privacy->purge($account);
            foreach (['account_courtesies', 'account_meta', 'whatsapp_activations', 'whatsapp_consents', 'legal_acceptances', 'whatsapp_contact_prefs', 'whatsapp_messages',
                'invoices', 'subscription_events', 'usage_counters', 'subscriptions'] as $t) {
                if (Schema::hasTable($t) && Schema::hasColumn($t, 'account_id')) {
                    DB::table($t)->where('account_id', $id)->delete();
                }
            }
            DB::table('accounts')->where('id', $id)->delete();
        });
        $audit->log('cliente.excluir_teste', null, ['conta' => $id, 'nome_hash' => hash('sha256', $name)]);

        return redirect()->route('admin.accounts.index')->with('ok', 'Conta de teste excluída. CPF/CNPJ, e-mail e WhatsApp liberados para novo cadastro.');
    }
}
