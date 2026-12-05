<?php

namespace App\Services\Billing;

use App\Core\Audit\AuditLogger;
use App\Core\Support\BusinessRule;
use App\Core\Support\Money;
use App\Models\Account;
use App\Models\AccountCourtesy;
use App\Models\AccountMeta;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionAi;
use App\Models\SubscriptionEvent;
use App\Services\Ai\AiGateway;
use App\Services\WhatsApp\ProactiveMessenger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ciclo de vida da assinatura:
 *   teste grátis (trialing) → assinatura no Asaas → pagamento confirmado (active)
 *   → vencida (past_due, acesso normal com aviso) → após a carência: suspended (só consulta; dados preservados)
 *   → pagou: active na hora. Cancelamento: no fim do período (ou imediato pelo proprietário) → canceled + exclusão agendada (LGPD).
 */
class BillingService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function gateway(): BillingGateway
    {
        return config('services.asaas.mode') === 'asaas' ? app(AsaasGateway::class) : app(MockGateway::class);
    }

    public function startTrial(Account $account, Plan $plan, string $cycle = 'monthly', ?int $days = null, bool $withAi = false): Subscription
    {
        $days ??= (int) config('wsf.billing.trial_days');
        $withAi = $withAi && $plan->aiOffer() !== null;
        $free = $plan->isFree($cycle, $withAi);
        if ($free) {
            $days = 0;   // plano gratuito: ativo direto, sem teste, sem cobrança
        }
        $sub = Subscription::query()->create([
            'account_id' => $account->id, 'plan_id' => $plan->id, 'cycle' => $cycle, 'status' => $days > 0 ? 'trialing' : 'active',
            'price_cents' => $plan->priceFor($cycle, $withAi), 'trial_ends_at' => $days > 0 ? now()->addDays($days) : null,
            'current_period_end' => $days > 0 || $free ? null : now()->addMonth()->toDateString(), 'gateway' => $this->gateway()->name(),
        ]);
        $this->setAi($sub, $withAi);
        $this->event($account, $free ? 'plano_gratuito' : 'teste_iniciado', null, $sub->status, ['plano' => $plan->code, 'dias' => $days, 'com_ia' => $withAi]);

        return $sub;
    }

    /**
     * 1.1.18 — cadastro sem teste grátis: a assinatura nasce "aguardando pagamento" (sem acesso às funções do sistema)
     * e só fica ativa com o pagamento confirmado. Plano de preço zero (gratuito) fica ativo direto, sem cobrança.
     */
    public function startPending(Account $account, Plan $plan, string $cycle = 'monthly', bool $withAi = false): Subscription
    {
        $withAi = $withAi && $plan->aiOffer() !== null;
        $free = $plan->isFree($cycle, $withAi);
        $sub = Subscription::query()->create([
            'account_id' => $account->id, 'plan_id' => $plan->id, 'cycle' => $cycle, 'status' => $free ? 'active' : 'pending',
            'price_cents' => $plan->priceFor($cycle, $withAi), 'trial_ends_at' => null, 'current_period_end' => null, 'gateway' => $this->gateway()->name(),
        ]);
        $this->setAi($sub, $withAi);
        $this->event($account, $free ? 'plano_gratuito' : 'aguardando_pagamento', null, $sub->status, ['plano' => $plan->code, 'ciclo' => $cycle, 'com_ia' => $withAi]);

        return $sub;
    }

    /** 1.1.18 — escolha do plano no cadastro (antes do primeiro pagamento): só ajusta a assinatura local. */
    public function choosePending(Account $account, Plan $plan, string $cycle, bool $withAi = false): Subscription
    {
        $sub = $account->subscription ?? throw new BusinessRule('Cliente sem assinatura.');
        if ($sub->status !== 'pending' || $sub->gateway_subscription_id) {
            if ($sub->gateway_subscription_id && $sub->status === 'pending') {
                // cobrança já gerada no Asaas: a troca segue a regra de alteração (valor e ciclo atualizados lá, sem nova cobrança)
                return $this->changePlan($account, $plan, $cycle, false, $withAi);
            }
            throw new BusinessRule('O plano desta conta já está contratado. Para mudar, use Assinatura.');
        }
        $this->assertFits($account, $plan);
        $withAi = $withAi && $plan->aiOffer() !== null;
        $free = $plan->isFree($cycle, $withAi);
        $sub->fill(['plan_id' => $plan->id, 'cycle' => $cycle, 'price_cents' => $plan->priceFor($cycle, $withAi), 'status' => $free ? 'active' : 'pending'])->save();
        $sub->setRelation('plan', $plan);
        $this->setAi($sub, $withAi);
        $this->event($account, $free ? 'plano_gratuito' : 'plano_escolhido', 'pending', $sub->status, ['plano' => $plan->code, 'ciclo' => $cycle, 'com_ia' => $withAi, 'valor' => $sub->price_cents]);

        return $sub;
    }

    /**
     * 1.1.18 — pagamento do cadastro: gera (uma única vez) a assinatura no Asaas e devolve a cobrança em aberto, com o
     * link de pagamento (Pix, boleto ou cartão, conforme habilitado na conta Asaas). Clique duplo, página reaberta ou
     * duas abas não geram cobrança repetida: trava por conta + reaproveitamento da assinatura/cobrança existentes.
     */
    public function checkout(Account $account): ?Invoice
    {
        $lock = Cache::lock('wsf:checkout:'.$account->id, 60);
        if (! $lock->get()) {
            throw new BusinessRule('Já estamos gerando a sua cobrança. Aguarde alguns segundos e atualize a página.');
        }
        try {
            $account->refresh()->load('subscription.plan');
            $sub = $account->subscription ?? throw new BusinessRule('Cliente sem assinatura.');
            if ($sub->status !== 'pending') {
                return null;   // já ativa (ou gratuita): nada a cobrar
            }
            $open = fn () => Invoice::query()->where('subscription_id', $sub->id)->whereIn('status', ['pending', 'overdue'])->latest('due_date')->first();
            if (! $sub->gateway_subscription_id || $sub->gateway !== $this->gateway()->name()) {
                $this->subscribe($account, $sub->plan, $sub->cycle, $account->subscriptionWithAi());
                $sub->refresh();
            }
            if (! $open() && $sub->gateway === 'asaas' && $sub->gateway_subscription_id) {
                foreach ($this->gateway()->listPayments($sub) as $p) {
                    $this->applyPayment($p);
                }
            }
            if (! $open() && $sub->gateway === 'mock') {
                $this->createLocalInvoice($sub, today()->toDateString());
            }

            return $open();
        } finally {
            $lock->release();
        }
    }

    /** Opção "com IA" da assinatura (1.1.9). */
    public function setAi(Subscription $sub, bool $withAi): void
    {
        if (AiGateway::tablesReady()) {
            SubscriptionAi::query()->updateOrCreate(['subscription_id' => $sub->id], ['account_id' => $sub->account_id, 'with_ai' => $withAi]);
        }
    }

    /** Plano gratuito (preço zero): sem cobrança — encerra a recorrência no Asaas, se existir, e deixa a assinatura ativa. */
    private function makeFree(Account $account, Subscription $sub): void
    {
        if ($sub->gateway_subscription_id) {
            try {
                $this->gateway()->cancelSubscription($sub);
            } catch (BusinessRule) {
                // sem conexão: o proprietário vê no histórico e encerra no Asaas se necessário
            }
            Invoice::query()->where('subscription_id', $sub->id)->whereIn('status', ['pending', 'overdue'])->update(['status' => 'canceled']);
        }
        $sub->fill(['status' => 'active', 'gateway_subscription_id' => null, 'trial_ends_at' => null, 'past_due_since' => null, 'current_period_end' => null, 'cancel_at_period_end' => false]);
        if ($account->status === 'suspended') {
            $account->update(['status' => 'active', 'status_reason' => null]);
        }
    }

    /** Cliente confirma a assinatura (gera a recorrência no Asaas). Durante o teste, a 1ª cobrança vence no fim do teste. */
    public function subscribe(Account $account, Plan $plan, string $cycle, bool $withAi = false): Subscription
    {
        $withAi = $withAi && $plan->aiOffer() !== null;
        $sub = $account->subscription ?? $this->startTrial($account, $plan, $cycle, 0, $withAi);
        $this->assertFits($account, $plan);

        return DB::transaction(function () use ($account, $plan, $cycle, $sub, $withAi) {
            $sub->fill(['plan_id' => $plan->id, 'cycle' => $cycle, 'price_cents' => $plan->priceFor($cycle, $withAi), 'cancel_at_period_end' => false]);
            $sub->setRelation('plan', $plan);
            $this->setAi($sub, $withAi);
            if ($sub->price_cents === 0) {
                $this->makeFree($account, $sub);
                $sub->save();
                $this->event($account, 'plano_gratuito', null, 'active', ['plano' => $plan->code, 'com_ia' => $withAi]);

                return $sub;
            }
            $this->assertChargeMatches($sub, $plan, $cycle, $withAi);
            $first = CarbonImmutable::today()->max($sub->trial_ends_at ? CarbonImmutable::parse($sub->trial_ends_at)->startOfDay() : CarbonImmutable::today());
            $gw = $this->gateway();
            if ($sub->gateway_subscription_id && $sub->gateway === $gw->name()) {
                $gw->updateSubscription($sub, $sub->price_cents, $cycle);
            } elseif (Cache::has($marker = 'wsf:asaas:criando:'.$sub->id) && ($existing = $gw->findSubscription($sub))) {
                // 1.1.18: uma tentativa anterior chegou a pedir a criação no Asaas e não terminou (resposta perdida, erro
                // depois do envio): a assinatura de lá é reaproveitada pela referência externa, sem criar outra
                [$customer, $gwSub] = $existing;
                $sub->fill(['gateway' => $gw->name(), 'gateway_customer_id' => $customer, 'gateway_subscription_id' => $gwSub]);
            } else {
                Cache::put($marker, 1, now()->addDays(2));
                [$customer, $gwSub] = $gw->createSubscription($account, $sub, $first->toDateString());
                $sub->fill(['gateway' => $gw->name(), 'gateway_customer_id' => $customer, 'gateway_subscription_id' => $gwSub]);
            }
            if (in_array($sub->status, ['canceled', 'suspended'], true)) {
                $sub->status = 'past_due';
                $sub->past_due_since ??= today();
            }
            // 1.1.18: assinatura do cadastro continua "aguardando pagamento" até a confirmação do Asaas
            $sub->save();
            DB::afterCommit(fn () => Cache::forget('wsf:asaas:criando:'.$sub->id));
            if ($gw->name() === 'mock' && ! $sub->invoices()->whereIn('status', ['pending', 'overdue'])->exists()) {
                $this->createLocalInvoice($sub, $first->toDateString());
            }
            $this->event($account, 'assinatura_confirmada', null, $sub->status, ['plano' => $plan->code, 'ciclo' => $cycle, 'valor' => $sub->price_cents]);

            return $sub;
        });
    }

    public function changePlan(Account $account, Plan $plan, string $cycle, bool $byPlatform = false, ?bool $withAi = null): Subscription
    {
        $sub = $account->subscription ?? throw new BusinessRule('Cliente sem assinatura.');
        if (! $byPlatform) {
            $this->assertFits($account, $plan);
        }
        $withAi = ($withAi ?? $account->subscriptionWithAi()) && $plan->aiOffer() !== null;
        $from = $sub->plan->code;
        $sub->fill(['plan_id' => $plan->id, 'cycle' => $cycle, 'price_cents' => $plan->priceFor($cycle, $withAi)]);
        $this->setAi($sub, $withAi);
        if ($sub->price_cents === 0) {
            $this->makeFree($account, $sub);
        } elseif ($sub->gateway_subscription_id) {
            $this->assertChargeMatches($sub, $plan, $cycle, $withAi);
            $this->gateway()->updateSubscription($sub, $sub->price_cents, $cycle);
        }
        $sub->save();
        $this->event($account, 'plano_alterado', $sub->status, $sub->status, ['de' => $from, 'para' => $plan->code, 'ciclo' => $cycle]);

        return $sub;
    }

    /**
     * 1.1.17 — trava antes de enviar ao Asaas: o valor e a modalidade da assinatura têm de ser exatamente
     * o preço cadastrado no painel do proprietário para a modalidade (mensal/anual) e a opção (com/sem IA) escolhidas.
     */
    public function assertChargeMatches(Subscription $sub, Plan $plan, string $cycle, bool $withAi): void
    {
        $expected = $plan->priceFor($cycle, $withAi);
        if (! in_array($cycle, ['monthly', 'yearly'], true) || $sub->cycle !== $cycle || (int) $sub->price_cents !== $expected || (string) $sub->plan_id !== (string) $plan->id) {
            $this->audit->log('assinatura.valor_divergente', $sub, ['plano' => $plan->code, 'ciclo' => $cycle, 'com_ia' => $withAi, 'valor' => (int) $sub->price_cents, 'esperado' => $expected], $sub->account_id);
            throw new BusinessRule('O valor da assinatura não corresponde à modalidade escolhida. Nada foi enviado ao Asaas — tente novamente.');
        }
    }

    /**
     * Pagamento vindo do webhook/sincronização (já reconsultado na API do Asaas — nunca só o corpo do webhook).
     * 1.1.18: antes de liberar o acesso confere cobrança × assinatura × cliente × valor; processamento repetido do mesmo
     * pagamento (webhook duplicado, sincronização) não ativa nem cobra duas vezes; estorno/chargeback retira o acesso.
     */
    public function applyPayment(array $p): ?Invoice
    {
        $sub = $p['subscription'] ? Subscription::query()->where('gateway_subscription_id', $p['subscription'])->first() : null;
        $invoice = Invoice::query()->where('gateway_payment_id', $p['id'])->first();
        $sub ??= $invoice?->subscription;
        if (! $sub) {
            return null;
        }

        return DB::transaction(function () use ($p, $sub, $invoice) {
            $sub = Subscription::query()->whereKey($sub->id)->lockForUpdate()->first();
            $invoice = $invoice ? Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first() : null;
            $invoice ??= new Invoice(['account_id' => $sub->account_id, 'subscription_id' => $sub->id, 'gateway_payment_id' => $p['id'],
                'description' => 'Assinatura '.$sub->plan->name.' ('.($sub->cycle === 'yearly' ? 'anual' : 'mensal').')']);
            $wasPaid = $invoice->status === 'paid';
            $problem = $this->paymentProblem($sub, $p);
            $invoice->fill(['amount_cents' => $p['amount_cents'], 'due_date' => $p['due_date'], 'status' => $p['status'], 'billing_type' => $p['billing_type'], 'invoice_url' => $p['invoice_url']]);
            if ($p['status'] === 'paid' && ! $invoice->paid_at) {
                $invoice->paid_at = $p['paid_at'] ? CarbonImmutable::parse($p['paid_at']) : now();
            }
            if ($p['status'] === 'paid' && $problem) {
                $invoice->paid_note = mb_substr('não liberado automaticamente: '.$problem, 0, 250);
            }
            $invoice->save();

            if ($p['status'] === 'paid' && ! $wasPaid) {
                if ($problem) {
                    // pagamento que não confere: fica registrado, mas o acesso NÃO é liberado (o proprietário confere e dá baixa)
                    $this->event($sub->account, 'pagamento_divergente', $sub->status, $sub->status, ['fatura' => $invoice->id, 'motivo' => $problem, 'valor' => $invoice->amount_cents, 'esperado' => $sub->price_cents]);
                } else {
                    $this->markPaid($sub, $invoice);
                }
            } elseif ($p['status'] === 'refunded' && $wasPaid) {
                $this->refunded($sub, $invoice);
            } elseif ($p['status'] === 'overdue' && in_array($sub->status, ['active', 'trialing'], true)) {
                $from = $sub->status;
                $sub->update(['status' => 'past_due', 'past_due_since' => $invoice->due_date]);
                $this->event($sub->account, 'pagamento_vencido', $from, 'past_due', ['fatura' => $invoice->id, 'valor' => $invoice->amount_cents]);
            }

            return $invoice;
        });
    }

    /** 1.1.18 — motivo para NÃO liberar automaticamente (null = confere). */
    private function paymentProblem(Subscription $sub, array $p): ?string
    {
        if (! empty($p['subscription']) && $sub->gateway_subscription_id && $p['subscription'] !== $sub->gateway_subscription_id) {
            return 'cobrança de outra assinatura';
        }
        if (! empty($p['customer']) && $sub->gateway_customer_id && $p['customer'] !== $sub->gateway_customer_id) {
            return 'cliente do Asaas diferente do cadastrado';
        }
        if (! empty($p['external_reference']) && $p['external_reference'] !== $sub->id) {
            return 'referência externa diferente da assinatura';
        }
        if ((int) $p['amount_cents'] < (int) $sub->price_cents) {
            return 'valor pago ('.Money::brl((int) $p['amount_cents']).') menor que o do plano ('.Money::brl((int) $sub->price_cents).')';
        }

        return null;
    }

    /** 1.1.18 — estorno/chargeback de um pagamento confirmado: o acesso é retirado (dados preservados). */
    private function refunded(Subscription $sub, Invoice $invoice): void
    {
        $account = $sub->account;
        $otherPaid = Invoice::query()->where('subscription_id', $sub->id)->where('status', 'paid')->whereKeyNot($invoice->id)->exists();
        $from = $sub->status;
        if (! $otherPaid) {
            // era o primeiro pagamento: volta a "aguardando pagamento" (sem acesso)
            $sub->update(['status' => 'pending', 'current_period_end' => null]);
        } else {
            $sub->update(['status' => 'suspended']);
            $account->update(['status' => 'suspended', 'status_reason' => 'estorno']);
        }
        $this->event($account, 'pagamento_estornado', $from, $sub->status, ['fatura' => $invoice->id, 'valor' => Money::brl((int) $invoice->amount_cents)]);
    }

    public function markInvoicePaidManually(Invoice $invoice, string $note, ?string $userId): void
    {
        if ($invoice->status === 'paid' && ! str_starts_with((string) $invoice->paid_note, 'não liberado')) {
            return;
        }
        // 1.1.18: também confirma, após conferência do proprietário, um pagamento recebido que não foi liberado automaticamente
        $invoice->update(['status' => 'paid', 'paid_at' => $invoice->paid_at ?? now(), 'billing_type' => $invoice->billing_type ?? 'MANUAL', 'paid_note' => mb_substr($note, 0, 250)]);
        $this->markPaid($invoice->subscription, $invoice, $userId);
    }

    private function markPaid(Subscription $sub, Invoice $invoice, ?string $userId = null): void
    {
        $from = $sub->status;
        $oldEnd = $sub->current_period_end?->toDateString();
        $base = CarbonImmutable::parse($invoice->due_date);
        $end = $sub->cycle === 'yearly' ? $base->addYear() : $base->addMonthNoOverflow();
        $sub->update(['status' => 'active', 'past_due_since' => null, 'trial_ends_at' => null,
            'current_period_end' => max($end->toDateString(), (string) $sub->current_period_end?->toDateString())]);
        $account = $sub->account;
        if ($account->status === 'suspended' && in_array($account->status_reason, ['inadimplencia', 'estorno'], true)) {
            $account->update(['status' => 'active', 'status_reason' => null]);
        }
        $this->event($account, 'pagamento_confirmado', $from, 'active', ['fatura' => $invoice->id, 'valor' => Money::brl($invoice->amount_cents)], $userId);
        if ($from === 'pending') {
            // 1.1.18: primeiro pagamento do cadastro → acesso liberado automaticamente
            $this->event($account, 'acesso_liberado', 'pending', 'active', ['plano' => $sub->plan->code, 'ciclo' => $sub->cycle], $userId);
            AccountMeta::for($account->id)->update(['signup_step' => 'concluido', 'onboarding_done_at' => now()]);
            DB::afterCommit(fn () => app(ProactiveMessenger::class)->subscriptionNotice($account, '✅ *Pagamento confirmado!* Seu acesso ao WS Finanças em Dia está liberado. Já pode lançar e consultar por aqui. Digite *ajuda* para ver exemplos.'));
        }
        try {
            // 1.1.15: renovação confirmada → os lembretes que ainda não saíram para este vencimento são cancelados na hora
            app(RenewalReminders::class)->cancelRemaining($sub, [CarbonImmutable::parse($invoice->due_date)->toDateString(), $oldEnd]);
        } catch (\Throwable $e) {
            report($e);
        }
        if ($sub->gateway === 'mock') {
            $this->createLocalInvoice($sub, $end->toDateString());
        }
    }

    /** Rotina diária: fim do teste, atraso → suspensão, cancelamentos agendados, sincronização com o Asaas. */
    public function run(): array
    {
        $stats = ['sincronizadas' => 0, 'suspensas' => 0, 'canceladas' => 0, 'vencidas' => 0];
        $grace = (int) config('wsf.billing.grace_days');

        foreach (Subscription::query()->with('account', 'plan')->whereIn('status', ['pending', 'trialing', 'active', 'past_due'])->get() as $sub) {
            if ((int) $sub->price_cents === 0 && ! $sub->gateway_subscription_id) {
                continue;   // plano gratuito (1.1.9): sem cobrança, sem fim de teste nem atraso
            }
            if ($sub->gateway === 'asaas' && $sub->gateway_subscription_id && config('services.asaas.mode') === 'asaas') {
                try {
                    foreach ($this->gateway()->listPayments($sub) as $p) {
                        $this->applyPayment($p);
                    }
                    $stats['sincronizadas']++;
                } catch (BusinessRule) {
                    // sem conexão: tenta na próxima rodada
                }
                $sub->refresh();
            }
            if ($sub->status === 'pending') {
                continue;   // 1.1.18: aguardando o 1º pagamento — sem acesso, nada a suspender
            }
            if ($sub->gateway === 'mock') {
                $n = Invoice::query()->where('subscription_id', $sub->id)->where('status', 'pending')->where('due_date', '<', today())->update(['status' => 'overdue']);
                $stats['vencidas'] += $n;
                if ($n && in_array($sub->status, ['active', 'trialing'], true)) {
                    $sub->update(['status' => 'past_due', 'past_due_since' => Invoice::query()->where('subscription_id', $sub->id)->where('status', 'overdue')->min('due_date')]);
                    $this->event($sub->account, 'pagamento_vencido', 'active', 'past_due');
                }
            }

            if ($sub->status === 'trialing' && $sub->trial_ends_at && $sub->trial_ends_at->isPast()) {
                $sub->update(['status' => 'past_due', 'past_due_since' => $sub->trial_ends_at->toDateString()]);
                $this->event($sub->account, 'teste_encerrado', 'trialing', 'past_due');
            }
            if ($sub->status === 'active' && $sub->current_period_end && $sub->current_period_end->lt(today()) && $sub->cancel_at_period_end) {
                $this->cancel($sub->account, false, null, 'fim do período');
                $stats['canceladas']++;

                continue;
            }
            if ($sub->status === 'past_due' && $sub->past_due_since && $sub->past_due_since->copy()->addDays($grace)->lt(today()) && ! $sub->account->courtesy()) {
                $this->suspend($sub->account, 'inadimplencia', null);
                $stats['suspensas']++;
            }
        }

        return $stats;
    }

    public function suspend(Account $account, string $reason, ?string $userId): void
    {
        $sub = $account->subscription;
        $from = $sub?->status;
        $sub?->update(['status' => 'suspended']);
        $account->update(['status' => 'suspended', 'status_reason' => $reason]);
        $this->event($account, 'suspensa', $from, 'suspended', ['motivo' => $reason], $userId);
    }

    public function reactivate(Account $account, ?string $userId): void
    {
        $sub = $account->subscription;
        $from = $sub?->status;
        $hasDebt = $sub && $sub->invoices()->where('status', 'overdue')->exists();
        $sub?->update(['status' => $hasDebt ? 'past_due' : 'active', 'past_due_since' => $hasDebt ? today() : null]);
        $account->update(['status' => 'active', 'status_reason' => null, 'canceled_at' => null, 'purge_after' => null]);
        $this->event($account, 'reativada', $from, $sub?->status, [], $userId);
    }

    public function cancel(Account $account, bool $atPeriodEnd, ?string $userId, string $reason = 'solicitação'): void
    {
        $sub = $account->subscription;
        if ($atPeriodEnd && $sub && $sub->status === 'active' && $sub->current_period_end?->isFuture()) {
            $sub->update(['cancel_at_period_end' => true]);
            $this->event($account, 'cancelamento_agendado', 'active', 'active', ['ate' => $sub->current_period_end->toDateString()], $userId);

            return;
        }
        if ($sub) {
            try {
                $this->gateway()->cancelSubscription($sub);
            } catch (BusinessRule) {
                // o cancelamento local segue; o proprietário vê o histórico e cancela no Asaas se necessário
            }
            $from = $sub->status;
            $sub->update(['status' => 'canceled', 'cancel_at_period_end' => false]);
            Invoice::query()->where('subscription_id', $sub->id)->where('status', 'pending')->update(['status' => 'canceled']);
        }
        $account->update(['status' => 'canceled', 'status_reason' => $reason, 'canceled_at' => now(),
            'purge_after' => now()->addDays((int) config('wsf.lgpd.retention_days_after_cancel'))]);
        $this->event($account, 'cancelada', $from ?? null, 'canceled', ['motivo' => $reason, 'exclusao_em' => $account->purge_after->toDateString()], $userId);
    }

    /** 1.1.18 — cortesia (só pelo proprietário): $days null = prazo indeterminado. Libera o acesso sem cobrança. */
    public function grantCourtesy(Account $account, ?int $days, string $reason, ?string $userId): AccountCourtesy
    {
        AccountCourtesy::query()->where('account_id', $account->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_by' => $userId]);
        $c = AccountCourtesy::query()->create(['account_id' => $account->id, 'starts_at' => now(), 'ends_at' => $days ? now()->addDays($days)->endOfDay() : null,
            'reason' => mb_substr($reason, 0, 200) ?: null, 'granted_by' => $userId]);
        if ($account->status === 'suspended' && in_array($account->status_reason, ['inadimplencia', 'estorno'], true)) {
            $account->update(['status' => 'active', 'status_reason' => null]);
        }
        $account->forgetCourtesy();
        $this->event($account, 'cortesia_concedida', $account->subscription?->status, $account->subscription?->status, ['prazo' => $c->label(), 'motivo' => $c->reason], $userId);

        return $c;
    }

    public function revokeCourtesy(Account $account, ?string $userId): void
    {
        $n = AccountCourtesy::query()->where('account_id', $account->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_by' => $userId]);
        $account->forgetCourtesy();
        if ($n) {
            $this->event($account, 'cortesia_encerrada', null, null, [], $userId);
        }
    }

    public function extendTrial(Account $account, int $days, ?string $userId): void
    {
        $sub = $account->subscription;
        $base = $sub->trial_ends_at && $sub->trial_ends_at->isFuture() ? $sub->trial_ends_at : now();
        $from = $sub->status;
        $sub->update(['status' => 'trialing', 'trial_ends_at' => $base->copy()->addDays($days), 'past_due_since' => null]);
        if ($account->status === 'suspended') {
            $account->update(['status' => 'active', 'status_reason' => null]);
        }
        $this->event($account, 'teste_prorrogado', $from, 'trialing', ['dias' => $days], $userId);
    }

    /**
     * Empresas que contam no limite do plano (1.1.7): CNPJs ativos. O CPF do titular (primeira entidade PF) é incluído
     * em todos os planos e não conta; entidades PF adicionais contam como empresas.
     */
    public static function countable(string $accountId, int $addPf = 0, int $addPj = 0): int
    {
        $q = fn (string $t) => Company::query()->withoutGlobalScopes()->where('account_id', $accountId)->where('active', true)->where('person_type', $t)->count();

        return $q('pj') + $addPj + max(0, $q('pf') + $addPf - 1);
    }

    /** Menor plano ativo (exceto pessoal e personalizado) que comporta N empresas; null = só o personalizado. */
    public function suggestPlan(int $companies, int $users = 1): ?Plan
    {
        return Plan::query()->where('active', true)->whereNotIn('kind', ['personal', 'custom'])->where('max_companies', '>=', $companies)->where('max_users', '>=', $users)
            ->orderBy('max_companies')->orderBy('price_monthly_cents')->first();
    }

    /** Limites do plano (empresas/usuários) — conferidos ao criar empresa/usuário e ao trocar de plano. */
    public function assertFits(Account $account, Plan $plan): void
    {
        $companies = self::countable($account->id);
        $users = Membership::query()->withoutGlobalScopes()->where('account_id', $account->id)->where('status', 'active')->count();
        if ($plan->isPersonal() && $companies > 0) {
            throw new BusinessRule("O plano {$plan->name} cobre somente o CPF do titular; hoje você tem {$companies} empresa(s) ativa(s). Desative-as antes de trocar.", 'limite');
        }
        if ($companies > $plan->max_companies || $users > $plan->max_users) {
            throw new BusinessRule("O plano {$plan->name} permite {$plan->max_companies} empresa(s) (CNPJ) e {$plan->max_users} usuário(s); hoje você usa {$companies} e {$users}. Desative o excedente antes de trocar.", 'limite');
        }
    }

    /** @param  string  $personType  tipo da entidade que será criada/reativada (pf|pj) */
    public function assertCanAdd(Account $account, string $what, string $personType = 'pj'): void
    {
        $plan = $account->plan() ?? throw new BusinessRule('Cliente sem plano.');
        if ($what === 'company') {
            $after = self::countable($account->id, $personType === 'pf' ? 1 : 0, $personType === 'pf' ? 0 : 1);
            $max = $plan->isPersonal() ? 0 : (int) $plan->max_companies;
            if ($after > $max) {
                $suggest = $this->suggestPlan($after, Membership::query()->withoutGlobalScopes()->where('account_id', $account->id)->where('status', 'active')->count());
                $what = $plan->isPersonal() ? 'O plano '.$plan->name.' cobre somente o CPF do titular.' : 'Limite do plano '.$plan->name.' atingido ('.$max.' empresa(s) além do CPF do titular).';
                $next = $suggest ? ' Para cadastrar mais, autorize a mudança para o plano '.$suggest->name.' ('.Money::brl($suggest->price_monthly_cents).'/mês) em Assinatura.'
                    : ' Para mais empresas, solicite um plano personalizado em Assinatura.';

                throw new BusinessRule($what.$next.' Nenhuma cobrança muda sem a sua autorização.', 'limite');
            }

            return;
        }
        $count = Membership::query()->withoutGlobalScopes()->where('account_id', $account->id)->where('status', 'active')->count();
        if ($count >= $plan->max_users) {
            throw new BusinessRule('Limite do plano '.$plan->name.' atingido ('.$plan->max_users.' usuário(s)). Faça upgrade em Assinatura.', 'limite');
        }
    }

    private function createLocalInvoice(Subscription $sub, string $due): Invoice
    {
        return Invoice::query()->create(['account_id' => $sub->account_id, 'subscription_id' => $sub->id, 'amount_cents' => $sub->price_cents, 'due_date' => $due,
            'status' => 'pending', 'billing_type' => 'UNDEFINED', 'gateway_payment_id' => 'mock_pay_'.bin2hex(random_bytes(6)),
            'description' => 'Assinatura '.$sub->plan->name.' ('.($sub->cycle === 'yearly' ? 'anual' : 'mensal').')']);
    }

    private function event(Account $account, string $event, ?string $from, ?string $to, array $data = [], ?string $userId = null): void
    {
        SubscriptionEvent::query()->create(['account_id' => $account->id, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'data' => $data ?: null, 'user_id' => $userId ?? auth()->id()]);
        $this->audit->log('assinatura.'.$event, $account, $data, accountId: $account->id, userId: $userId ?? auth()->id(), channel: app()->runningInConsole() ? 'sistema' : 'web');
    }
}
