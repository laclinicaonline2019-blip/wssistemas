<?php

namespace App\Services\WhatsApp;

use App\Core\Access\ApprovalPolicy;
use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\TenantContext;
use App\Models\Account;
use App\Models\Membership;
use App\Models\UsageCounter;
use App\Models\WhatsappActivation;
use App\Models\WhatsappConsent;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use App\Services\Assistant\Assistant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Processa uma mensagem recebida: identifica o cliente pelo telefone autorizado, evita processar duas vezes
 * (wamid único), respeita plano/limites/assinatura, chama o assistente e responde.
 */
class InboundProcessor
{
    public function __construct(private readonly WhatsAppClient $wa, private readonly Assistant $assistant, private readonly AuditLogger $audit, private readonly TenantContext $ctx) {}

    private ?WhatsappMessage $current = null;

    private const STATUS_RANK = ['sent' => 1, 'delivered' => 2, 'read' => 3];

    public function process(array $msg): ?string
    {
        $t0 = microtime(true);
        $this->current = null;
        // 1.1.15: só este número pode receber mensagens enquanto a mensagem dele é processada (proteção central)
        $out = WhatsAppClient::replying((string) ($msg['from'] ?? ''), fn () => $this->handle($msg));
        $log = $this->current;
        WebhookDiagnostics::info('mensagem', ['mensagem' => WebhookDiagnostics::ref($msg['wamid'] ?? null), 'tipo' => $msg['type'] ?? null,
            'resultado' => $log?->status ?? 'duplicada', 'intencao' => $log?->intent, 'cliente' => $log?->account_id, 'lancamento' => (bool) $log?->entry_id,
            'ia' => (bool) $log?->used_ai, 'ms' => (int) round((microtime(true) - $t0) * 1000)]);

        return $out;
    }

    /** Status das mensagens enviadas (Meta → sent/delivered/read/failed): atualiza a resposta registrada e guarda o motivo de falha. */
    public function status(array $st): void
    {
        $row = $st['wamid'] !== '' ? WhatsappMessage::query()->where('wamid', $st['wamid'])->where('direction', 'out')->first() : null;
        $new = $st['status'];
        $ctx = ['mensagem' => WebhookDiagnostics::ref($st['wamid']), 'status' => $new, 'registrada' => (bool) $row, 'erros' => $st['errors'] ?: null];
        if ($new === 'failed') {
            WebhookDiagnostics::warning('status_meta', $ctx);
            Log::warning('WhatsApp: a Meta informou falha na entrega', ['erros' => $st['errors']]);
        } else {
            WebhookDiagnostics::info('status_meta', $ctx);
        }
        if (! $row || ! in_array($new, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }
        // não regride (delivered depois de read) e "failed" sempre prevalece
        if ($new === 'failed' || (self::STATUS_RANK[$new] ?? 0) > (self::STATUS_RANK[$row->status] ?? 0)) {
            $row->update(['status' => $new]);
        }
    }

    private function handle(array $msg): ?string
    {
        $hash = WhatsappContact::hashPhone($msg['from']);

        // Idempotência: a Meta reentrega webhooks; o wamid é único na tabela. Só a DUPLICIDADE é silenciosa —
        // qualquer outro erro de banco vai para o diagnóstico e para o log (antes era engolido sem rastro).
        try {
            $log = WhatsappMessage::query()->create(['direction' => 'in', 'wamid' => $msg['wamid'] ?: null, 'phone_hash' => $hash, 'body' => $msg['text'], 'status' => 'received']);
        } catch (QueryException $e) {
            if (! empty($msg['wamid']) && WhatsappMessage::query()->where('wamid', $msg['wamid'])->exists()) {
                WebhookDiagnostics::info('duplicada', ['mensagem' => WebhookDiagnostics::ref($msg['wamid'])]);

                return null;
            }
            WebhookDiagnostics::error('erro_banco', WebhookDiagnostics::exception($e) + ['tabela' => 'whatsapp_messages', 'mensagem' => WebhookDiagnostics::ref($msg['wamid'] ?? null)]);
            throw $e;
        }
        $this->current = $log;

        // Limite por número (proteção contra rajadas/abuso e custo): excedente é registrado e ignorado, sem resposta.
        $rateKey = 'wsf:wa:rate:'.$hash;
        if (RateLimiter::tooManyAttempts($rateKey, (int) config('services.whatsapp.rate_per_5min', 30))) {
            $log->update(['status' => 'rate_limited']);

            return null;
        }
        RateLimiter::hit($rateKey, 300);

        // 1.1.18: CÓDIGO DE ATIVAÇÃO tem prioridade sobre qualquer interpretação (receita, despesa, comando) — nunca vira lançamento
        if ($code = WhatsappActivation::extract($msg['text'] ?? null)) {
            $r = app(Activation::class)->confirm($code, $msg['from']);
            $log->update(['account_id' => $r['account_id'], 'status' => 'activation', 'intent' => 'ativacao_'.$r['status']]);

            return $this->reply($msg['from'], $r['account_id'], $r['reply']);
        }

        $contact = WhatsappContact::query()->withoutGlobalScopes()->where('phone_hash', $hash)->where('active', true)->first();
        if (! $contact) {
            $log->update(['status' => 'unknown_number']);
            if (! Cache::add('wsf:wa:unknown:'.$hash, 1, now()->addDay())) {
                return null;   // número desconhecido: responde no máximo uma vez por dia
            }

            return $this->reply($msg['from'], null, "Olá! Este é o assistente do *WS Finanças em Dia*. Este número ainda não está autorizado (ativado).\nPara usar, crie sua conta e ative o WhatsApp no cadastro: ".route('signup')."\nSe a sua empresa já é cliente, peça ao administrador para autorizar este número em WhatsApp.");
        }

        // Validação do número: só depois que o próprio celular envia o código mostrado no painel
        if (! $contact->verified()) {
            $log->update(['account_id' => $contact->account_id, 'status' => 'verification']);
            $result = $contact->checkCode((string) $msg['text']);
            if ($result === 'ok') {
                $this->ctx->runFor($contact->account_id, fn () => $this->audit->log('whatsapp.validar', $contact, ['final' => $contact->phone_last4], accountId: $contact->account_id, channel: 'whatsapp'));

                return $this->reply($msg['from'], $contact->account_id, "✅ Número validado! Agora você já pode lançar e consultar pelo WhatsApp.\n\n".$this->assistant->help());
            }

            return $this->reply($msg['from'], $contact->account_id, match ($result) {
                'locked' => '🔒 Muitas tentativas com código errado. Peça ao administrador para gerar um novo código no painel (Configurações → WhatsApp).',
                'expired' => '⌛ O código de validação expirou. Peça ao administrador para gerar um novo no painel (Configurações → WhatsApp).',
                default => "🔐 Este número está aguardando validação.\nEnvie aqui o código de 6 dígitos mostrado no painel do WS Finanças (Configurações → WhatsApp).",
            });
        }

        $account = Account::query()->with('subscription.plan')->find($contact->account_id);
        $log->update(['account_id' => $account?->id]);
        $this->wa->markRead($msg['wamid']);
        $plan = $account?->plan();

        // 1.1.18: texto de validação reenviado por um número JÁ validado não é interpretado como lançamento
        if (self::looksLikeValidationCode((string) $msg['text'])) {
            $log->update(['status' => 'processed', 'intent' => 'codigo_ja_validado']);

            return $this->reply($msg['from'], $account?->id, '✅ Este número já está validado — o código não é necessário. Pode lançar e consultar normalmente.');
        }

        // 1.1.18: descadastro / novo consentimento das mensagens automáticas (vale mesmo sem acesso liberado)
        if ($optOut = self::consentCommand((string) $msg['text'])) {
            WhatsappConsent::set($contact, $optOut === 'on', 'whatsapp');
            $this->ctx->runFor($contact->account_id, fn () => $this->audit->log($optOut === 'on' ? 'whatsapp.automaticas_autorizar' : 'whatsapp.automaticas_parar', $contact, ['final' => $contact->phone_last4], accountId: $contact->account_id, channel: 'whatsapp'));
            $log->update(['status' => 'processed', 'intent' => 'consentimento_'.$optOut]);

            return $this->reply($msg['from'], $account?->id, $optOut === 'on'
                ? '🔔 Mensagens automáticas ativadas (relatórios, lembretes de contas e avisos). Para parar, responda *PARAR*.'
                : '🔕 Pronto: você não receberá mais mensagens automáticas (relatórios, lembretes e avisos). Suas perguntas continuam sendo respondidas. Para voltar, responda *RECEBER AVISOS*.');
        }

        // 1.1.18: sem pagamento confirmado (e sem cortesia), o assistente não funciona — só a orientação para concluir
        if (! $account || $account->awaitingPayment()) {
            $log->update(['status' => 'awaiting_payment']);

            return $this->reply($msg['from'], $account?->id, "⏳ Seu WhatsApp está ativado, mas o acesso ao WS Finanças em Dia é liberado só depois da confirmação do pagamento.\nConclua a contratação em: ".route('onboarding'));
        }

        if (! $account || ! $plan || ! $plan->has('whatsapp')) {
            $log->update(['status' => 'plan_blocked']);

            return $this->reply($msg['from'], $account?->id, 'O plano atual não inclui o assistente no WhatsApp. Faça upgrade no painel, em Assinatura.');
        }
        $usage = UsageCounter::current($account->id);
        if ($plan->whatsapp_messages_month > 0 && $usage->whatsapp_in >= $plan->whatsapp_messages_month) {
            $log->update(['status' => 'limit']);

            return $this->reply($msg['from'], $account->id, 'O limite mensal de mensagens do seu plano foi atingido. Use o painel ou faça upgrade em Assinatura.');
        }
        UsageCounter::bump($account->id, ['whatsapp_in' => 1]);

        if ($msg['text'] === null || trim($msg['text']) === '') {
            $log->update(['status' => 'unsupported']);

            return $this->reply($msg['from'], $account->id, 'Por enquanto entendo só mensagens de texto. Ex.: paguei 350 de energia');
        }

        [$role, $companyIds, $userId] = $this->permissions($contact);
        // data da mensagem (a Meta pode reentregar com atraso): "ontem", "hoje" e a data do lançamento seguem o envio
        $sentAt = ! empty($msg['timestamp']) ? CarbonImmutable::createFromTimestamp((int) $msg['timestamp'])->setTimezone(config('app.timezone')) : null;
        $baseDate = $sentAt && $sentAt->toDateString() !== today()->toDateString() && $sentAt->gte(now()->subDays(7)) && $sentAt->lte(now()) ? $sentAt->toDateString() : null;

        $result = $this->assistant->handle([
            'account_id' => $account->id, 'key' => $hash, 'channel' => 'whatsapp', 'role' => $role, 'company_ids' => $companyIds,
            'default_company_id' => $contact->default_company_id, 'can_write' => $account->canWrite() && $contact->can_write, 'user_id' => $userId,
            'base_date' => $baseDate, 'rules' => ApprovalPolicy::forContact($contact),
        ], $msg['text']);

        $log->update(['status' => 'processed', 'intent' => $result['intent'], 'entry_id' => $result['entry_ids'][0] ?? null, 'used_ai' => $result['used_ai']]);
        // 1.1.10: por que a IA foi (ou não) usada nesta mensagem — visível no diagnóstico do painel, sem conteúdo
        WebhookDiagnostics::info('ia', ['mensagem' => WebhookDiagnostics::ref($msg['wamid'] ?? null), 'usada' => (bool) $result['used_ai'], 'motivo' => $result['ai_reason'] ?? null]);

        $out = $this->reply($msg['from'], $account->id, $result['reply']);
        // 1.1.15: avisos do dia (alertas, contas a pagar do dia, relatórios) seguem junto com a resposta à primeira
        // pergunta ou lançamento do dia — nunca como mensagem espontânea
        if (DailyDigest::eligible($result)) {
            try {
                $this->ctx->runFor($account->id, function () use ($account, $contact, $msg) {
                    foreach (app(DailyDigest::class)->collect($account, $contact, CarbonImmutable::now()) as $item) {
                        $ok = true;
                        foreach (self::split($item['text']) as $part) {
                            $ok = $this->sendOne($msg['from'], $account->id, $part, 'avisos_do_dia') !== null && $ok;
                        }
                        ($item['done'])($ok);
                    }
                }, null, 'system');   // as permissões do número são conferidas no próprio DailyDigest (Alerts::isRecipient)
            } catch (\Throwable $e) {
                report($e);   // os avisos nunca atrapalham a resposta; ficam para a próxima interação
            }
        }

        return $out;
    }

    /** Texto de validação (ex.: "Código de validação do WS Finanças em Dia: 482 913") — nunca é lançamento. */
    public static function looksLikeValidationCode(string $text): bool
    {
        $t = mb_strtolower(trim($text));

        return (bool) preg_match('/c[oó]digo\s+de\s+(valida[cç][aã]o|ativa[cç][aã]o)/u', $t)
            || (bool) preg_match('/^\s*(c[oó]digo\s*:?\s*)?\d{3}\s\d{3}\s*$/u', $t);
    }

    /** "PARAR" / "parar avisos" / "sair" → off · "receber avisos" / "voltar" → on · null = não é comando de consentimento */
    public static function consentCommand(string $text): ?string
    {
        $t = trim(preg_replace('/[^\p{L}\s]/u', '', mb_strtolower($text)) ?? '');
        if (in_array($t, ['parar', 'pare', 'sair', 'stop', 'parar avisos', 'parar mensagens', 'nao quero receber', 'não quero receber', 'cancelar avisos', 'descadastrar'], true)) {
            return 'off';
        }
        if (in_array($t, ['receber avisos', 'voltar', 'quero receber', 'ativar avisos', 'receber mensagens', 'reativar avisos'], true)) {
            return 'on';
        }

        return null;
    }

    /** Número ligado a um usuário herda o papel e as empresas dele; número avulso lança nas empresas autorizadas para ele (todas, se não limitado). */
    private function permissions(WhatsappContact $c): array
    {
        if ($c->user_id) {
            $m = Membership::query()->withoutGlobalScopes()->where('account_id', $c->account_id)->where('user_id', $c->user_id)->where('status', 'active')->first();
            if ($m) {
                $ids = app(TenantContext::class)->runFor($c->account_id, fn () => $m->allowedCompanyIds());

                return [$m->role, $ids, $c->user_id];
            }

            return ['consulta', [], $c->user_id];
        }

        $ids = is_array($c->company_ids) ? array_values($c->company_ids) : null;

        return [$c->can_write ? 'financeiro' : 'consulta', $ids, null];
    }

    private function reply(string $to, ?string $accountId, string $text): ?string
    {
        // 1.1.12: resposta longa ("mostra tudo") vai em várias mensagens, quebrando em linhas (limite do WhatsApp: 4.096)
        $parts = self::split($text);
        foreach ($parts as $part) {
            $this->sendOne($to, $accountId, $part);
        }

        return $text;
    }

    /** @return list<string> */
    public static function split(string $text, int $max = 3800): array
    {
        if (mb_strlen($text) <= $max) {
            return [$text];
        }
        $parts = [];
        $cur = '';
        foreach (explode("\n", $text) as $line) {
            $line = mb_substr($line, 0, $max);
            if ($cur !== '' && mb_strlen($cur) + 1 + mb_strlen($line) > $max) {
                $parts[] = $cur;
                $cur = $line;
            } else {
                $cur = $cur === '' ? $line : $cur."\n".$line;
            }
        }
        if ($cur !== '') {
            $parts[] = $cur;
        }
        $n = count($parts);

        return $n > 1 ? array_map(fn ($p, $i) => $p."\n(".($i + 1).'/'.$n.')', $parts, array_keys($parts)) : $parts;
    }

    private function sendOne(string $to, ?string $accountId, string $text, ?string $intent = null): ?string
    {
        $id = $this->wa->sendText($to, $text);
        $r = $this->wa->lastResult ?? [];
        $ctx = ['resultado' => $id ? 'aceita' : 'falhou', 'modo' => $this->wa->mock() ? 'mock' : 'cloud', 'http' => $r['http'] ?? null]
            + array_filter(['codigo' => $r['codigo'] ?? null, 'subcodigo' => $r['subcodigo'] ?? null, 'titulo' => $id ? null : ($r['titulo'] ?? ($r['erro'] ?? null))]);
        $id ? WebhookDiagnostics::info('resposta', $ctx) : WebhookDiagnostics::error('resposta', $ctx);
        WhatsappMessage::query()->create(['account_id' => $accountId, 'direction' => 'out', 'wamid' => $id, 'phone_hash' => WhatsappContact::hashPhone($to), 'body' => $text, 'intent' => $intent, 'status' => $id ? 'sent' : 'failed']);
        if ($accountId) {
            UsageCounter::bump($accountId, ['whatsapp_out' => 1]);
        }

        return $id ? $text : null;
    }
}
