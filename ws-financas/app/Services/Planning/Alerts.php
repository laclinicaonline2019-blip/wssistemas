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
use App\Models\NotificationLog;
use App\Models\UsageCounter;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/**
 * 1.1.12 — alertas e lembretes configuráveis (todos OPCIONAIS, por entidade): vencimento N dias antes, contas atrasadas,
 * resumo de dívidas de meses anteriores, valores a receber, risco de saldo insuficiente, renda muito comprometida,
 * metas e limites de orçamento (também para gastos lançados pelo painel).
 *
 * Regras do WhatsApp: mensagem iniciada pela empresa só com MODELO APROVADO pela Meta (WHATSAPP_ALERTA_TEMPLATE), exceto
 * dentro da janela de 24 h desde a última mensagem do cliente (texto livre). Só para números com opt-in de lembretes,
 * sem restrição de centro de custo/aprovação (funcionário não recebe dados da entidade inteira).
 * Sem repetição: chave única por alerta; falhas ficam registradas e são tentadas de novo (até 3 vezes).
 */
class Alerts
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private readonly WhatsAppClient $wa, private readonly Planner $planner, private readonly TenantContext $ctx) {}

    /** @return array{enviados:int, falhas:int, ignorados:int} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $stats = ['enviados' => 0, 'falhas' => 0, 'ignorados' => 0];
        $accounts = CompanySetting::withoutGlobalScopes()->whereNotNull('planning')->pluck('account_id')->unique();
        foreach ($accounts as $accountId) {
            $account = Account::query()->with('subscription.plan')->find($accountId);
            if (! $account || ! $account->canWrite() || ! $account->feature('whatsapp')) {
                continue;
            }
            $this->ctx->runFor($accountId, function () use ($accountId, $now, &$stats) {
                foreach (Company::query()->where('active', true)->get() as $company) {
                    $prefs = CompanySetting::planningFor($company->id);
                    if ((int) $now->format('G') < $prefs['notify_hour'] || ($prefs['frequency'] === 'semanal' && $now->dayOfWeekIso !== 1)) {
                        continue;
                    }
                    $alerts = $this->collect($company, $prefs, $now->startOfDay());
                    if (! $alerts) {
                        continue;
                    }
                    foreach ($this->recipients($accountId, $company) as $contact) {
                        foreach ($alerts as $a) {
                            $r = $this->deliver($company, $contact, $a, $now);
                            $stats[$r]++;
                        }
                    }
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

    /** Envia uma vez (com repetição só para falhas, até 3 tentativas). @return 'enviados'|'falhas'|'ignorados' */
    private function deliver(Company $company, WhatsappContact $c, array $a, CarbonImmutable $now): string
    {
        $key = mb_substr($a['key'].':'.$c->id, 0, 160);
        $log = NotificationLog::query()->where('dedupe_key', $key)->first();
        if ($log && ($log->status !== 'falha' || $log->attempts >= self::MAX_ATTEMPTS)) {
            return 'ignorados';
        }
        // o mesmo alerta de limite já avisado na resposta a um lançamento não é repetido
        if (str_starts_with($a['key'], 'orc:') && NotificationLog::query()->where('dedupe_key', $a['key'])->exists()) {
            return 'ignorados';
        }
        if (! $log) {
            try {
                $log = NotificationLog::query()->create(['company_id' => $company->id, 'kind' => $a['kind'], 'dedupe_key' => $key, 'channel' => 'whatsapp', 'status' => 'pendente', 'attempts' => 0,
                    'detail' => mb_substr($a['title'], 0, 250)]);
            } catch (QueryException) {
                return 'ignorados';   // outra execução simultânea já registrou
            }
        }
        $window = WhatsappMessage::query()->where('phone_hash', $c->phone_hash)->where('direction', 'in')->where('created_at', '>=', $now->subHours(23))->exists();
        $template = (string) config('services.whatsapp.alert_template');
        if (! $window && $template === '') {
            $log->update(['status' => 'ignorado', 'error' => 'sem modelo aprovado e fora da janela de 24 h']);

            return 'ignorados';
        }
        $text = '🔔 '.$a['title']."\n".$a['text'];
        $id = $window ? $this->wa->sendText($c->phone, $text)
            : $this->wa->sendTemplate($c->phone, $template, (string) config('services.whatsapp.alert_template_lang', 'pt_BR'), [mb_substr(str_replace("\n", ' ', $a['title'].': '.$a['text']), 0, 900)]);
        WhatsappMessage::query()->create(['account_id' => $company->account_id, 'direction' => 'out', 'wamid' => $id, 'phone_hash' => $c->phone_hash, 'body' => '[alerta] '.$a['title'],
            'intent' => 'alerta', 'status' => $id ? 'sent' : 'failed']);
        UsageCounter::bump($company->account_id, ['whatsapp_out' => 1]);
        $log->update(['status' => $id ? 'enviado' : 'falha', 'attempts' => $log->attempts + 1, 'sent_at' => $id ? now() : null,
            'error' => $id ? null : mb_substr((string) ($this->wa->lastResult['titulo'] ?? $this->wa->lastResult['erro'] ?? 'falha no envio'), 0, 250)]);

        return $id ? 'enviados' : 'falhas';
    }
}
