<?php

namespace App\Services\Reports;

use App\Core\Tenancy\TenantContext;
use App\Models\Account;
use App\Models\Company;
use App\Models\Membership;
use App\Models\ReportPreference;
use App\Models\ReportRun;
use App\Models\User;
use App\Models\WhatsappContact;
use App\Services\MailDelivery;
use App\Services\WhatsApp\ProactiveMessenger;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Envio dos relatórios automáticos — segunda-feira (semana anterior) e dia 1º (mês anterior), um por entidade.
 *
 *  - só para quem optou (preferências do cliente) e para as entidades escolhidas;
 *  - idempotente: cada envio (empresa + tipo + período + canal) é reservado numa linha única antes de sair —
 *    rodar de novo (cron repetido, reprocessamento) não manda duas vezes;
 *  - em lotes (WSF_RELATORIOS_LOTE por execução); o que sobrar sai na execução seguinte;
 *  - WhatsApp (1.1.15): NÃO é mais disparado por iniciativa do sistema (proteção central contra mensagens espontâneas).
 *    O relatório fica "aguardando" e segue junto com a resposta à primeira pergunta ou lançamento do cliente no
 *    período (WhatsApp\DailyDigest). Relatório de um período que já passou sem interação vira "expirado".
 *  - E-mail: sem mudança.
 */
class ReportDispatcher
{
    public function __construct(private readonly PeriodReport $reports, private readonly WhatsAppClient $wa, private readonly MailDelivery $mail, private readonly TenantContext $ctx) {}

    /** @return array{enviados:int, ignorados:int, falhas:int, pendentes:int, aguardando:int} */
    public function run(string $kind, ?CarbonImmutable $today = null, ?int $limit = null): array
    {
        $today ??= CarbonImmutable::today();
        $limit ??= max(1, (int) config('wsf.reports.batch', 200));
        [$from, $to, $key] = PeriodReport::lastPeriod($kind, $today);
        $stats = ['enviados' => 0, 'ignorados' => 0, 'falhas' => 0, 'pendentes' => 0, 'aguardando' => 0];
        $column = $kind === 'mensal' ? 'monthly' : 'weekly';

        $prefs = ReportPreference::query()->withoutGlobalScopes()->where($column, true)
            ->where(fn ($q) => $q->where('via_whatsapp', true)->orWhere('via_email', true))->orderBy('account_id')->get();
        foreach ($prefs as $pref) {
            $account = Account::query()->with('subscription.plan')->find($pref->account_id);
            if (! $account || ! $account->canWrite() || $account->awaitingPayment()) {
                continue;   // suspenso/cancelado/aguardando pagamento: sem envio
            }
            $this->ctx->runFor($account->id, function () use ($account, $pref, $kind, $from, $to, $key, &$stats, &$limit) {
                $companies = Company::query()->where('active', true)->orderBy('name')->get()
                    ->when(is_array($pref->company_ids), fn ($c) => $c->whereIn('id', $pref->company_ids));
                foreach ($companies as $company) {
                    foreach (['whatsapp' => $pref->via_whatsapp, 'email' => $pref->via_email] as $channel => $on) {
                        if (! $on) {
                            continue;
                        }
                        if ($limit <= 0) {
                            $stats['pendentes']++;

                            continue;
                        }
                        $run = $this->claim($company, $kind, $key, $channel);
                        if (! $run) {
                            continue;   // já enviado (ou em envio) neste período
                        }
                        $limit--;
                        [$status, $detail] = $this->deliver($account, $pref, $company, $channel, $kind, $from, $to);
                        $run->update(['status' => $status, 'detail' => mb_substr($detail, 0, 190)]);
                        $stats[match ($status) {
                            'enviado' => 'enviados', 'ignorado' => 'ignorados', 'aguardando' => 'aguardando', default => 'falhas'
                        }]++;
                    }
                }
            }, null, 'system');
        }

        return $stats;
    }

    /** Reserva o envio (linha única); null = já enviado/em envio. Envio que FALHOU é tentado de novo nas execuções seguintes do dia. */
    private function claim(Company $company, string $kind, string $key, string $channel): ?ReportRun
    {
        $existing = ReportRun::query()->where('company_id', $company->id)->where('kind', $kind)->where('period_key', $key)->where('channel', $channel)->first();
        if ($existing) {
            // nova tentativa só para falha; a troca de situação é atômica (duas execuções não reenviam juntas)
            $retry = $existing->status === 'falhou'
                && ReportRun::query()->whereKey($existing->id)->where('status', 'falhou')->update(['status' => 'enviando', 'updated_at' => now()]) === 1;

            return $retry ? $existing->fresh() : null;
        }
        try {
            return ReportRun::query()->create(['company_id' => $company->id, 'kind' => $kind, 'period_key' => $key, 'channel' => $channel, 'status' => 'enviando']);
        } catch (QueryException) {
            return null;   // outra execução reservou no mesmo instante
        }
    }

    /** @return array{0:string, 1:string} situação e detalhe */
    private function deliver(Account $account, ReportPreference $pref, Company $company, string $channel, string $kind, CarbonImmutable $from, CarbonImmutable $to): array
    {
        try {
            $facts = $this->reports->facts($company, $kind, $from, $to);
            $text = $this->reports->render($facts, $this->reports->polish($account->id, $facts, $this->reports->insights($facts)));
            $subject = 'Relatório '.($kind === 'mensal' ? 'mensal' : 'semanal').' — '.$company->name.' — '.PeriodReport::label($kind, $from, $to);

            return $channel === 'email' ? $this->email($pref, $subject, $text) : $this->whatsapp($account, $pref, $company, $facts, $text, $kind);
        } catch (\Throwable $e) {
            Log::warning('Relatório automático não enviado', ['empresa' => $company->id, 'canal' => $channel, 'erro' => class_basename($e)]);

            return ['falhou', 'erro interno ('.class_basename($e).')'];
        }
    }

    private function email(ReportPreference $pref, string $subject, string $text): array
    {
        $to = $pref->email ?: $this->adminEmail($pref->account_id);
        if (! $to) {
            return ['ignorado', 'sem e-mail de destino'];
        }
        $r = $this->mail->sendReport($to, $subject, $text);

        return $r['ok'] ? ['enviado', 'e-mail'] : ['falhou', (string) ($r['dica'] ?? 'falha no envio')];
    }

    private function whatsapp(Account $account, ReportPreference $pref, Company $company, array $facts, string $text, string $kind): array
    {
        if (! $account->feature('whatsapp')) {
            return ['ignorado', 'plano sem WhatsApp'];
        }
        $contact = $this->contact($pref);
        if (! $contact) {
            return ['ignorado', 'nenhum número validado para receber'];
        }
        // 1.1.18: com autorização expressa do cliente, sai automaticamente (janela de 24 h ou modelo aprovado)
        $r = app(ProactiveMessenger::class)->send($contact, $account, 'relatorio', $text);
        if ($r['status'] === 'enviado') {
            return ['enviado', 'whatsapp automático ('.$r['detail'].')'];
        }
        if ($r['status'] === 'falhou') {
            return ['falhou', $r['detail']];
        }

        // sem autorização ou fora da janela sem modelo: sai com a resposta à próxima pergunta/lançamento do cliente (1.1.15)
        return ['aguardando', 'entregue junto com a resposta à primeira pergunta ou lançamento do cliente'];
    }

    /**
     * 1.1.15 — relatórios que esperam este número (chamado dentro da conversa aberta pelo cliente).
     *
     * @return list<array{0:ReportRun, 1:string}>
     */
    public function pendingFor(WhatsappContact $contact, CarbonImmutable $today): array
    {
        $pref = ReportPreference::query()->first();
        if (! $pref || ! $pref->via_whatsapp || $this->contact($pref)?->id !== $contact->id) {
            return [];
        }
        $account = Account::query()->find($pref->account_id);
        $out = [];
        foreach (ReportRun::query()->where('channel', 'whatsapp')->where('status', 'aguardando')->orderBy('created_at')->get() as $run) {
            [$from, $to, $key] = PeriodReport::lastPeriod($run->kind, $today);
            $company = Company::query()->find($run->company_id);
            if ($run->period_key !== $key || ! $company || ! $account) {
                $run->update(['status' => 'expirado', 'detail' => 'o cliente não conversou no período do relatório']);

                continue;
            }
            try {
                $facts = $this->reports->facts($company, $run->kind, $from, $to);
                $out[] = [$run, $this->reports->render($facts, $this->reports->polish($account->id, $facts, $this->reports->insights($facts)))];
            } catch (\Throwable $e) {
                Log::warning('Relatório não montado para a conversa', ['empresa' => $company->id, 'erro' => class_basename($e)]);
            }
        }

        return $out;
    }

    /** Número escolhido ou, se não houver, o número validado de um administrador da conta. */
    public function contact(ReportPreference $pref): ?WhatsappContact
    {
        $q = fn () => WhatsappContact::query()->where('active', true)->whereNotNull('verified_at');
        if ($pref->whatsapp_contact_id && ($c = $q()->whereKey($pref->whatsapp_contact_id)->first())) {
            return $c;
        }
        $admins = Membership::query()->where('role', 'admin')->where('status', 'active')->pluck('user_id');

        return $q()->whereIn('user_id', $admins)->orderBy('created_at')->first();
    }

    private function adminEmail(string $accountId): ?string
    {
        $userId = Membership::query()->where('role', 'admin')->where('status', 'active')->orderBy('created_at')->value('user_id');

        return $userId ? User::query()->whereKey($userId)->value('email') : (Account::query()->whereKey($accountId)->value('email') ?: null);
    }
}
