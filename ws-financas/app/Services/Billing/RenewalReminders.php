<?php

namespace App\Services\Billing;

use App\Core\Support\Money;
use App\Core\Tenancy\TenantContext;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\NotificationLog;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\WhatsappContact;
use App\Models\WhatsappContactPref;
use App\Models\WhatsappMessage;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 1.1.15 — Lembretes de renovação da assinatura pelo WhatsApp: a ÚNICA mensagem que o sistema envia por iniciativa
 * própria (a proteção central do WhatsAppClient só libera a finalidade "renovacao" dentro deste serviço).
 *
 *  - níveis configuráveis pelo proprietário (padrão: 30, 15, 2 e 1 dia antes do vencimento), a partir das 9 h no
 *    horário do cliente (fuso pelo DDD do número) e nunca depois das 21 h;
 *  - só o dia exato de cada nível: nada de lembretes atrasados/acumulados;
 *  - antes de cada envio: confere a assinatura e sincroniza os pagamentos no Asaas (sem criar cobrança nenhuma);
 *    se não for possível confirmar, NÃO envia (registra a falha e tenta de novo na hora seguinte, até 3 vezes);
 *  - pagamento confirmado (webhook, sincronização ou baixa manual) cancela os lembretes restantes do vencimento;
 *  - mensal com pagamento confirmado há poucos dias: os níveis longos (≥ 15 dias) não são enviados;
 *  - destinatário: número validado do titular (administrador mais antigo da conta) que não recusou os lembretes;
 *  - na janela de 24 h vai o texto completo; fora dela, o modelo de utilidade aprovado pela Meta (sem modelo: não envia);
 *  - chave única por assinatura + vencimento + nível: nunca repete. Tudo fica no histórico (painel do proprietário).
 */
class RenewalReminders
{
    public const SETTING = 'renovacao';

    public const KIND = 'renovacao';

    public const MAX_ATTEMPTS = 3;

    public const DEFAULTS = ['ativo' => true, 'dias' => [30, 15, 2, 1], 'hora' => 9, 'modelo' => '', 'idioma' => 'pt_BR', 'silencio_apos_pagamento' => 10];

    /** Fusos pelo DDD (o restante do país segue Brasília). */
    private const TZ_BY_DDD = ['68' => 'America/Rio_Branco', '92' => 'America/Manaus', '97' => 'America/Manaus', '95' => 'America/Boa_Vista',
        '69' => 'America/Porto_Velho', '65' => 'America/Cuiaba', '66' => 'America/Cuiaba', '67' => 'America/Campo_Grande'];

    private const LAST_HOUR = 21;

    public function __construct(private readonly BillingService $billing, private readonly TenantContext $ctx) {}

    public static function config(): array
    {
        $c = (array) PlatformSetting::get(self::SETTING, []) + self::DEFAULTS;
        $dias = array_values(array_unique(array_filter(array_map('intval', (array) $c['dias']), fn ($d) => $d >= 1 && $d <= 60)));
        rsort($dias);

        return ['ativo' => (bool) $c['ativo'], 'dias' => $dias ?: self::DEFAULTS['dias'], 'hora' => max(6, min(20, (int) $c['hora'])),
            'modelo' => trim((string) $c['modelo']), 'idioma' => trim((string) $c['idioma']) ?: 'pt_BR',
            'silencio_apos_pagamento' => max(0, min(31, (int) $c['silencio_apos_pagamento']))];
    }

    public static function timezoneFor(?string $phone): string
    {
        $d = WhatsappContact::normalize((string) $phone);

        return str_starts_with($d, '55') && strlen($d) >= 4 ? (self::TZ_BY_DDD[substr($d, 2, 2)] ?? 'America/Sao_Paulo') : 'America/Sao_Paulo';
    }

    public static function key(string $subId, string $due, int $days): string
    {
        return 'renov:'.$subId.':'.$due.':'.$days;
    }

    /** Rotina de hora em hora. */
    public function run(?CarbonImmutable $now = null, ?string $accountId = null): array
    {
        $now ??= CarbonImmutable::now();
        $stats = ['verificadas' => 0, 'enviados' => 0, 'falhas' => 0, 'ignorados' => 0];
        $cfg = self::config();
        if (! $cfg['ativo']) {
            return $stats + ['desativado' => true];
        }
        $subs = Subscription::query()->with('account', 'plan')->whereIn('status', ['active', 'trialing'])
            ->when($accountId, fn ($q) => $q->where('account_id', $accountId))->get();
        foreach ($subs as $sub) {
            try {
                $r = $this->ctx->runFor($sub->account_id, fn () => $this->handle($sub, $cfg, $now), null, 'system');
                if ($r !== null) {
                    $stats['verificadas']++;
                    $stats[$r]++;
                }
            } catch (\Throwable $e) {
                report($e);
                $stats['falhas']++;
            }
        }

        return $stats;
    }

    /** @return 'enviados'|'falhas'|'ignorados'|null (null = hoje não é dia de lembrete para esta assinatura) */
    private function handle(Subscription $sub, array $cfg, CarbonImmutable $now): ?string
    {
        if (! $this->eligible($sub)) {
            return null;
        }
        $contact = $this->recipient($sub->account_id);
        $local = $now->setTimezone(self::timezoneFor($contact?->phone));
        if ($local->hour < $cfg['hora'] || $local->hour >= self::LAST_HOUR) {
            return null;
        }
        $today = $local->startOfDay();
        [$due, $days] = $this->target($sub, $today);
        if (! in_array($days, $cfg['dias'], true)) {
            return null;   // só no dia exato do nível: sem lembretes retroativos
        }
        $key = self::key($sub->id, $due, $days);
        $log = NotificationLog::query()->where('dedupe_key', $key)->first();
        if ($log && ! ($log->status === 'falha' && $log->attempts < self::MAX_ATTEMPTS)) {
            return null;   // já enviado, cancelado, ignorado ou esgotado
        }

        // 1) situação real no Asaas antes de enviar (só leitura + baixa de pagamentos; nunca cria cobrança)
        if (! $this->syncGateway($sub)) {
            return $this->finish($sub, $key, $log, 'falha', 'não foi possível confirmar a situação no Asaas; o lembrete não foi enviado', $days);
        }
        $sub->refresh();
        if (! $this->eligible($sub)) {
            return null;
        }
        [$due2, $days2] = $this->target($sub, $today);
        if ($due2 !== $due || $days2 !== $days) {
            return null;   // renovação confirmada agora (os lembretes restantes já foram cancelados)
        }

        // 2) mensal recém-pago: sem o lembrete longo logo depois da confirmação
        if ($sub->cycle === 'monthly' && $days >= 15 && $cfg['silencio_apos_pagamento'] > 0
            && Invoice::query()->where('subscription_id', $sub->id)->where('status', 'paid')->where('paid_at', '>=', $now->subDays($cfg['silencio_apos_pagamento']))->exists()) {
            return $this->finish($sub, $key, $log, 'ignorado', 'pagamento confirmado há menos de '.$cfg['silencio_apos_pagamento'].' dias', $days);
        }

        // 3) destinatário autorizado
        if (! $contact) {
            return $this->finish($sub, $key, $log, 'ignorado', 'sem número validado do titular/responsável financeiro', $days);
        }
        if (! WhatsappContactPref::acceptsRenewal($contact)) {
            return $this->finish($sub, $key, $log, 'ignorado', 'o cliente desativou os lembretes de renovação', $days);
        }

        // 4) reserva (chave única: duas rotinas simultâneas não enviam duas vezes)
        if (! $log) {
            try {
                $log = NotificationLog::query()->create(['company_id' => null, 'kind' => self::KIND, 'dedupe_key' => $key, 'channel' => 'whatsapp', 'status' => 'pendente',
                    'attempts' => 0, 'detail' => $this->detail($sub, $due, $days, $contact)]);
            } catch (QueryException) {
                return null;
            }
        } elseif (! NotificationLog::query()->whereKey($log->id)->where('status', 'falha')->where('attempts', $log->attempts)->update(['status' => 'pendente'])) {
            return null;   // outra rotina pegou esta nova tentativa
        }

        [$amount, $link] = $this->amountAndLink($sub, $due);
        $vars = ['plano' => $sub->plan->name, 'vencimento' => CarbonImmutable::parse($due)->format('d/m/Y'), 'dias' => $days.' '.($days === 1 ? 'dia' : 'dias'),
            'valor' => Money::brl($amount), 'link' => $link];
        $wa = app(WhatsAppClient::class);
        if ($this->inWindow($sub->account_id, $contact, $now)) {
            $id = WhatsAppClient::renewing($contact->phone, fn () => $wa->sendText($contact->phone, self::text($vars), WhatsAppClient::PURPOSE_RENEWAL));
            $via = 'texto (janela de 24 h)';
        } elseif ($cfg['modelo'] !== '') {
            $id = WhatsAppClient::renewing($contact->phone, fn () => $wa->sendTemplate($contact->phone, $cfg['modelo'], $cfg['idioma'], array_values($vars), WhatsAppClient::PURPOSE_RENEWAL));
            $via = 'modelo '.$cfg['modelo'];
        } else {
            return $this->finish($sub, $key, $log, 'ignorado', 'fora da janela de 24 h e sem modelo de utilidade aprovado configurado', $days);
        }
        if ($id === null) {
            $err = $wa->lastResult['erro'] ?? (($wa->lastResult['codigo'] ?? null) ? 'Meta '.$wa->lastResult['codigo'] : 'envio recusado');

            return $this->finish($sub, $key, $log, 'falha', mb_substr((string) $err, 0, 180), $days);
        }

        return $this->finish($sub, $key, $log, 'enviado', null, $days, $via);
    }

    /** Texto (dentro da janela de 24 h) — o mesmo conteúdo do modelo aprovado. */
    public static function text(array $v): string
    {
        return "Olá! Este é um lembrete do WS Finanças em Dia.\nSua assinatura está próxima do vencimento.\n\n"
            ."Plano: {$v['plano']}\nVencimento: {$v['vencimento']}\nFaltam: {$v['dias']}\nValor da renovação: {$v['valor']}\n\n"
            ."Para continuar utilizando seu assistente financeiro sem interrupções, realize a renovação pelo link abaixo:\n{$v['link']}\n\n"
            ."Caso já tenha efetuado o pagamento, aguarde a confirmação.\n\nWS Finanças em Dia — Seu assistente financeiro inteligente.";
    }

    /** Pagamento confirmado: cancela na hora os lembretes que ainda não saíram para esse(s) vencimento(s). */
    public function cancelRemaining(Subscription $sub, array $dues, string $reason = 'renovação confirmada'): int
    {
        $n = 0;
        $dues = array_values(array_unique(array_filter($dues)));
        $this->ctx->runFor($sub->account_id, function () use ($sub, $dues, $reason, &$n) {
            foreach ($dues as $due) {
                foreach (self::config()['dias'] as $d) {
                    $key = self::key($sub->id, $due, $d);
                    $log = NotificationLog::query()->where('dedupe_key', $key)->first();
                    if ($log && in_array($log->status, ['enviado', 'cancelado', 'ignorado'], true)) {
                        continue;
                    }
                    try {
                        // savepoint: dentro da transação do pagamento, um conflito aqui nunca desfaz a baixa
                        DB::transaction(fn () => $log
                            ? $log->update(['status' => 'cancelado', 'error' => $reason])
                            : NotificationLog::query()->create(['company_id' => null, 'kind' => self::KIND, 'dedupe_key' => $key, 'channel' => 'whatsapp', 'status' => 'cancelado',
                                'attempts' => 0, 'detail' => 'Vencimento '.CarbonImmutable::parse($due)->format('d/m/Y').' · '.$d.' dia(s) antes', 'error' => $reason]));
                        $n++;
                    } catch (QueryException) {
                        // criado ao mesmo tempo por outra rotina
                    }
                }
            }
        }, null, 'system');
        if ($n) {
            SubscriptionEvent::query()->create(['account_id' => $sub->account_id, 'event' => 'lembretes_renovacao_cancelados', 'from_status' => $sub->status, 'to_status' => $sub->status,
                'data' => ['vencimentos' => $dues, 'lembretes' => $n, 'motivo' => $reason], 'user_id' => null]);
        }

        return $n;
    }

    // ------------------------------------------------------------------ apoio

    private function eligible(Subscription $sub): bool
    {
        $account = $sub->account;
        if (! $account || $account->status !== 'active' || $sub->cancel_at_period_end) {
            return false;
        }
        if ((int) $sub->price_cents === 0 && ! $sub->gateway_subscription_id) {
            return false;   // plano gratuito
        }
        if ($sub->status === 'trialing' && ! $sub->gateway_subscription_id) {
            return false;   // teste sem assinatura contratada: não há renovação
        }

        return in_array($sub->status, ['active', 'trialing'], true);
    }

    /** Próximo vencimento a renovar e quantos dias faltam (no dia local do cliente). @return array{0:string,1:int} */
    private function target(Subscription $sub, CarbonImmutable $today): array
    {
        $inv = Invoice::query()->where('subscription_id', $sub->id)->whereIn('status', ['pending', 'overdue'])->where('due_date', '>=', $today->toDateString())->orderBy('due_date')->first();
        $due = $inv ? CarbonImmutable::parse($inv->due_date)->toDateString() : ($sub->current_period_end?->toDateString() ?? ($sub->trial_ends_at ? CarbonImmutable::parse($sub->trial_ends_at)->toDateString() : null));
        if (! $due) {
            return ['', -1];
        }

        return [$due, (int) $today->diffInDays(CarbonImmutable::parse($due, $today->timezone)->startOfDay(), false)];
    }

    private function syncGateway(Subscription $sub): bool
    {
        if ($sub->gateway !== 'asaas' || ! $sub->gateway_subscription_id) {
            return true;   // sem cobrança no Asaas (simulado/homologação): a situação local é a verdadeira
        }
        if (config('services.asaas.mode') !== 'asaas') {
            return false;  // assinatura do Asaas sem acesso configurado: não dá para confirmar → não envia
        }
        try {
            foreach ($this->billing->gateway()->listPayments($sub) as $p) {
                $this->billing->applyPayment($p);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Renovação: não foi possível consultar o Asaas', ['assinatura' => $sub->id, 'erro' => class_basename($e)]);

            return false;
        }
    }

    /** Titular: administrador ativo mais antigo com número validado e ativo (se não tiver, o próximo administrador). */
    private function recipient(string $accountId): ?WhatsappContact
    {
        $admins = Membership::query()->where('role', 'admin')->where('status', 'active')->orderBy('created_at')->pluck('user_id');
        foreach ($admins as $userId) {
            $c = WhatsappContact::query()->where('user_id', $userId)->where('active', true)->whereNotNull('verified_at')->orderBy('created_at')->first();
            if ($c) {
                return $c;
            }
        }

        return null;
    }

    private function inWindow(string $accountId, WhatsappContact $c, CarbonImmutable $now): bool
    {
        return WhatsappMessage::query()->where('direction', 'in')->where('phone_hash', $c->phone_hash)->where('created_at', '>=', $now->subHours(23))->exists();
    }

    /** @return array{0:int,1:string} valor e link seguro (cobrança do Asaas, senão a página de assinatura do painel) */
    private function amountAndLink(Subscription $sub, string $due): array
    {
        $inv = Invoice::query()->where('subscription_id', $sub->id)->whereIn('status', ['pending', 'overdue'])->where('due_date', $due)->first();
        $url = (string) ($inv?->invoice_url ?? '');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $safe = str_starts_with($url, 'https://') && ($host === 'asaas.com' || str_ends_with($host, '.asaas.com'));

        return [(int) ($inv?->amount_cents ?: $sub->price_cents), $safe ? $url : route('billing.show')];
    }

    private function detail(Subscription $sub, string $due, int $days, WhatsappContact $c): string
    {
        return mb_substr('Plano '.$sub->plan->name.' · vencimento '.CarbonImmutable::parse($due)->format('d/m/Y').' · '.$days.' dia(s) antes · número final '.$c->phone_last4, 0, 250);
    }

    private function finish(Subscription $sub, string $key, ?NotificationLog $log, string $status, ?string $error, int $days, ?string $via = null): string
    {
        $data = ['status' => $status, 'error' => $error, 'sent_at' => $status === 'enviado' ? now() : null];
        if ($status === 'falha' || $status === 'enviado') {
            $data['attempts'] = ($log?->attempts ?? 0) + 1;
        }
        if ($via) {
            $data['detail'] = mb_substr(($log?->detail ?? '').' · '.$via, 0, 250);
        }
        if ($log) {
            $log->update($data);
        } else {
            try {
                NotificationLog::query()->create($data + ['company_id' => null, 'kind' => self::KIND, 'dedupe_key' => $key, 'channel' => 'whatsapp', 'attempts' => $data['attempts'] ?? 0,
                    'detail' => 'Plano '.$sub->plan->name.' · '.$days.' dia(s) antes']);
            } catch (QueryException) {
                // registrado por outra rotina
            }
        }

        return match ($status) {
            'enviado' => 'enviados', 'falha' => 'falhas', default => 'ignorados'
        };
    }
}
