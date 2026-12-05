<?php

namespace App\Services\Planning;

use App\Core\Support\Money;
use App\Core\Support\Months;
use App\Core\Tenancy\TenantContext;
use App\Models\Account;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Entry;
use App\Models\Membership;
use App\Models\WhatsappConsent;
use App\Models\WhatsappContact;
use App\Services\WhatsApp\DailyDigest;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\CarbonImmutable;

/**
 * 1.1.12 — alertas e lembretes configuráveis (todos OPCIONAIS, por entidade): vencimento N dias antes, contas atrasadas,
 * resumo de dívidas de meses anteriores, valores a receber, risco de saldo insuficiente, renda muito comprometida,
 * metas e limites de orçamento (também para gastos lançados pelo painel).
 *
 * 1.1.15: os alertas NÃO são mais disparados por iniciativa do sistema (proteção central contra mensagens espontâneas —
 * a única exceção são os lembretes de renovação da assinatura). Eles são montados aqui e entregues pelo
 * WhatsApp\DailyDigest junto com a resposta à primeira pergunta ou lançamento do dia do cliente.
 * Continuam valendo: só números com opt-in de lembretes, sem restrição de centro de custo/aprovação (funcionário não
 * recebe dados da entidade inteira); sem repetição (chave única por alerta e número).
 */
class Alerts
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private readonly WhatsAppClient $wa, private readonly Planner $planner, private readonly TenantContext $ctx) {}

    /**
     * 1.1.18: a rotina agendada (de hora em hora, das 8h às 20h) envia os avisos AUTOMATICAMENTE só para os números que
     * autorizaram expressamente (ProactiveMessenger: 1ª mensagem do cliente, autorização, janela de 24 h ou modelo
     * aprovado). Sem autorização, nada muda em relação à 1.1.15: os avisos esperam a próxima conversa do cliente.
     *
     * @return array{enviados:int, falhas:int, ignorados:int, aguardando:int}
     */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $stats = ['enviados' => 0, 'falhas' => 0, 'ignorados' => 0, 'aguardando' => 0];
        $quiet = $now->hour < 8 || $now->hour >= 21;   // sem mensagens automáticas à noite
        $consented = WhatsappConsent::query()->where('auto_messages', true)->pluck('whatsapp_contact_id');
        $accounts = WhatsappContact::query()->withoutGlobalScopes()->whereIn('id', $consented)->where('active', true)->whereNotNull('verified_at')->pluck('account_id')
            ->merge(CompanySetting::withoutGlobalScopes()->whereNotNull('planning')->pluck('account_id'))->unique();
        foreach ($accounts as $accountId) {
            $account = Account::query()->with('subscription.plan')->find($accountId);
            if (! $account) {
                continue;
            }
            $this->ctx->runFor($accountId, function () use ($account, $now, $quiet, $consented, &$stats) {
                $contacts = WhatsappContact::query()->whereIn('id', $consented)->where('active', true)->whereNotNull('verified_at')->get();
                if ($quiet || $contacts->isEmpty() || ! $account->feature('whatsapp')) {
                    foreach (Company::query()->where('active', true)->get() as $company) {
                        $stats['aguardando'] += count($this->collect($company, CompanySetting::planningFor($company->id), $now->startOfDay()));
                    }

                    return;
                }
                foreach ($contacts as $contact) {
                    $r = app(DailyDigest::class)->push($account, $contact, $now);
                    $stats['enviados'] += $r['enviados'];
                    $stats['falhas'] += $r['falhas'];
                    $stats['aguardando'] += $r['aguardando'];
                    $stats['ignorados'] += $r['bloqueados'];
                }
            }, null, 'system');
        }

        return $stats;
    }

    /** @return list<array{kind:string, key:string, title:string, text:string}> */
    public function collect(Company $company, array $prefs, CarbonImmutable $today): array
    {
        $out = [];
        $m = $today->format('Y-m');
        $base = Entry::query()->where('company_id', $company->id);
        if ($prefs['due_reminders']) {
            $day = $today->addDays((int) $prefs['due_days']);
            $due = (clone $base)->where('type', 'despesa')->where('paid', false)->where('due_date', $day->toDateString())->get();
            if ($due->isNotEmpty()) {
                $out[] = ['kind' => 'vencimento', 'key' => 'venc:'.$company->id.':'.$day->toDateString().':'.$prefs['due_days'], 'title' => 'Contas a vencer',
                    'text' => $due->count().' conta(s) vencem em '.$day->format('d/m').' ('.$prefs['due_days'].' dias): '.Money::brl((int) $due->sum('amount_cents')).' — '.$company->name.'.'];
            }
        }
        if ($prefs['due_today']) {
            $due = (clone $base)->where('type', 'despesa')->where('paid', false)->where('due_date', $today->toDateString())->get();
            if ($due->isNotEmpty()) {
                $out[] = ['kind' => 'vencimento', 'key' => 'hoje:'.$company->id.':'.$today->toDateString(), 'title' => 'Vence hoje',
                    'text' => $due->count().' conta(s) vencem hoje: '.Money::brl((int) $due->sum('amount_cents')).' — '.$company->name.'.'];
            }
        }
        if ($prefs['overdue_alerts']) {
            $late = (clone $base)->where('type', 'despesa')->where('paid', false)->where('due_date', '<', $today->toDateString())->get();
            if ($late->isNotEmpty()) {
                $out[] = ['kind' => 'atrasada', 'key' => 'atraso:'.$company->id.':'.$today->toDateString(), 'title' => 'Contas atrasadas',
                    'text' => $late->count().' conta(s) atrasada(s), total '.Money::brl((int) $late->sum('amount_cents')).' — '.$company->name.'. Responda OQ TÔ DEVENDO para ver a lista.'];
            }
        }
        if ($prefs['debt_summary']) {
            $prev = (clone $base)->where('type', 'despesa')->where('paid', false)->where('competence', '<', $m)->get();
            if ($prev->isNotEmpty()) {
                $out[] = ['kind' => 'dividas', 'key' => 'dividas:'.$company->id.':'.$today->startOfWeek()->toDateString(), 'title' => 'Dívidas de meses anteriores',
                    'text' => 'Contas de meses anteriores em aberto: '.Money::brl((int) $prev->sum('amount_cents')).' ('.$prev->groupBy('competence')->keys()->map(fn ($c) => Months::label($c))->implode(', ').') — '.$company->name.'.'];
            }
        }
        if ($prefs['receivable_alerts']) {
            $rec = (clone $base)->where('type', 'receita')->whereBetween('due_date', [$today->addDay()->toDateString(), $today->addDays(max(1, (int) $prefs['due_days']))->toDateString()])->get();
            if ($rec->isNotEmpty()) {
                $out[] = ['kind' => 'receber', 'key' => 'receber:'.$company->id.':'.$today->toDateString(), 'title' => 'Valores a receber',
                    'text' => 'A receber nos próximos '.max(1, (int) $prefs['due_days']).' dias: '.Money::brl((int) $rec->sum('amount_cents')).' ('.$rec->count().') — '.$company->name.'.'];
            }
        }
        if ($prefs['risk_alerts']) {
            $pos = $this->planner->position([$company->id], $today);
            if ($pos['income'] > 0 && $pos['forecast_balance'] < 0) {
                $out[] = ['kind' => 'risco', 'key' => 'risco:'.$company->id.':'.$m.':'.$today->weekOfYear, 'title' => 'Risco de saldo insuficiente',
                    'text' => 'A previsão de '.$pos['label'].' está negativa em '.Money::brl(-$pos['forecast_balance']).' (entradas '.Money::brl($pos['income']).', contas '.Money::brl($pos['expenses'] + $pos['overdue_prev']).') — '.$company->name.'.'];
            } elseif ($pos['commitment_pct'] !== null && $pos['commitment_pct'] >= 90) {
                $out[] = ['kind' => 'comprometimento', 'key' => 'compromet:'.$company->id.':'.$m, 'title' => 'Renda comprometida',
                    'text' => Planner::pct($pos['commitment_pct']).' das entradas de '.$pos['label'].' já estão comprometidas com contas — '.$company->name.'.'];
            }
        }
        if ($prefs['goal_alerts'] && $today->day >= 25) {
            foreach ($this->planner->goals($company, $today) as $g) {
                $out[] = ['kind' => 'meta', 'key' => 'meta:'.$g['goal']->id.':'.$m, 'title' => 'Meta '.$g['name'],
                    'text' => 'Meta "'.$g['name'].'": guardado '.Money::brl($g['saved']).' de '.Money::brl($g['target']).' ('.Planner::pct($g['pct']).') — '.$company->name.'.'];
            }
        }
        if ($prefs['budget_alerts']) {
            // limites atingidos por lançamentos feitos fora do WhatsApp (painel, importação): mesma chave do aviso na resposta
            foreach ($this->planner->budgets($company, $today) as $b) {
                if (! $b['alerts']) {
                    continue;
                }
                $level = $b['spent'] > $b['limit'] ? 'acima' : collect($b['levels'])->filter(fn ($l) => $b['pct'] >= $l)->max();
                if ($level !== null) {
                    $out[] = ['kind' => $b['category'] === '' ? 'orcamento_geral' : 'orcamento', 'key' => 'orc:'.$b['id'].':'.$m.':'.$level, 'title' => 'Limite '.$b['label'],
                        'text' => $b['label'].': '.Money::brl($b['spent']).' de '.Money::brl($b['limit']).' ('.Planner::pct($b['pct']).')'.($level === 'acima' ? ' — limite ultrapassado' : '').' — '.$company->name.'.'];
                }
            }
        }

        return $out;
    }

    /** O número pode receber os avisos desta entidade? (opt-in, validado, vê a entidade inteira) */
    public function isRecipient(string $accountId, Company $company, WhatsappContact $c): bool
    {
        return $c->active && $c->reminders_opt_in && $c->verified_at !== null && $this->recipients($accountId, $company)->contains('id', $c->id);
    }

    /** Números com opt-in que veem a entidade inteira (sem restrição de centro de custo nem aprovação). */
    private function recipients(string $accountId, Company $company)
    {
        return WhatsappContact::query()->where('active', true)->where('reminders_opt_in', true)->whereNotNull('verified_at')->get()->filter(function ($c) use ($accountId, $company) {
            if ($c->cost_center_ids !== null || $c->requires_approval) {
                return false;
            }
            if ($c->user_id) {
                $m = Membership::query()->withoutGlobalScopes()->where('account_id', $accountId)->where('user_id', $c->user_id)->where('status', 'active')->first();
                if (! $m || in_array($m->role, ['consulta', 'contador'], true) || $m->requires_approval || $m->cost_center_ids !== null) {
                    return false;
                }
                $ids = $m->allowedCompanyIds();

                return $ids === null || in_array($company->id, $ids, true);
            }

            return $c->company_ids === null || in_array($company->id, (array) $c->company_ids, true);
        });
    }
}
