<?php

namespace App\Services\WhatsApp;

use App\Models\Account;
use App\Models\Membership;
use App\Models\PlatformSetting;
use App\Models\UsageCounter;
use App\Models\WhatsappConsent;
use App\Models\WhatsappContact;
use App\Models\WhatsappMessage;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * 1.1.18 — ÚNICO caminho para mensagens automáticas pelo WhatsApp (relatórios semanais/mensais, lembretes de contas,
 * avisos de vencimento e avisos da assinatura). Regras, todas obrigatórias:
 *
 *  1. o sistema NUNCA inicia a comunicação: o número precisa ter enviado voluntariamente uma mensagem antes
 *     (ativação/validação feita pelo próprio cliente) e estar validado e ativo;
 *  2. autorização EXPRESSA do cliente para mensagens automáticas (WhatsappConsent), revogável a qualquer momento
 *     no painel ou respondendo PARAR;
 *  3. regras da Meta: dentro da janela de 24 h aberta pela última mensagem do cliente → texto livre; fora dela → somente
 *     com modelo (template) aprovado e configurado; sem modelo → a mensagem espera e segue junto com a próxima
 *     resposta ao cliente (como na 1.1.15);
 *  4. conta sem acesso (aguardando pagamento, suspensa ou cancelada) só recebe avisos da assinatura.
 */
class ProactiveMessenger
{
    public const WINDOW_HOURS = 24;

    public const TEMPLATES_KEY = 'whatsapp.templates';

    public const PURPOSES = ['relatorio' => 'Relatórios semanais e mensais', 'lembrete' => 'Lembretes de contas e alertas', 'vencimento' => 'Avisos de vencimento',
        'assinatura' => 'Avisos da assinatura (pagamento, renovação)'];

    public function __construct(private readonly WhatsAppClient $wa) {}

    /** Última mensagem enviada PELO cliente a partir deste número (abre a janela de 24 h da Meta). */
    public function lastInbound(WhatsappContact $c): ?CarbonInterface
    {
        $at = WhatsappMessage::query()->withoutGlobalScopes()->where('phone_hash', $c->phone_hash)->where('direction', 'in')->max('created_at');

        return $at ? Carbon::parse($at) : null;
    }

    public function windowOpen(WhatsappContact $c): bool
    {
        $last = $this->lastInbound($c);

        return $last !== null && $last->gt(now()->subHours(self::WINDOW_HOURS));
    }

    /** Modelo aprovado para a finalidade: painel do proprietário (Sistema → WhatsApp) ou, se vazio, o .env. @return array{0:string,1:string}|null */
    public static function template(string $purpose): ?array
    {
        $panel = (array) (PlatformSetting::get(self::TEMPLATES_KEY, []) ?? []);
        $row = $panel[$purpose] ?? null;
        if (is_array($row) && ! empty($row['nome'])) {
            return [(string) $row['nome'], (string) ($row['idioma'] ?? 'pt_BR')];
        }
        [$name, $lang] = match ($purpose) {
            'relatorio' => [config('services.whatsapp.report_template'), config('services.whatsapp.report_template_lang')],
            'lembrete', 'vencimento' => [config('services.whatsapp.alert_template') ?: config('services.whatsapp.reminder_template'),
                config('services.whatsapp.alert_template') ? config('services.whatsapp.alert_template_lang') : config('services.whatsapp.reminder_template_lang')],
            default => [null, null],
        };

        return $name ? [(string) $name, (string) ($lang ?: 'pt_BR')] : null;
    }

    /** Motivo pelo qual NÃO pode enviar (null = pode, respeitando a janela/modelo). */
    public function refusal(WhatsappContact $c, ?Account $account, string $purpose): ?string
    {
        if (! array_key_exists($purpose, self::PURPOSES)) {
            return 'finalidade desconhecida';
        }
        if (! $c->active || ! $c->verified()) {
            return 'número não validado';
        }
        if (! WhatsappMessage::query()->withoutGlobalScopes()->where('phone_hash', $c->phone_hash)->where('direction', 'in')->exists()) {
            return 'o cliente ainda não enviou a primeira mensagem';
        }
        if (! WhatsappConsent::allows($c)) {
            return 'sem autorização para mensagens automáticas';
        }
        if ($purpose !== 'assinatura' && (! $account || $account->awaitingPayment() || ! $account->canWrite())) {
            return 'conta sem acesso liberado';
        }

        return null;
    }

    /**
     * @return array{status:'enviado'|'aguardando'|'bloqueado'|'falhou', detail:string}
     */
    public function send(WhatsappContact $c, ?Account $account, string $purpose, string $text): array
    {
        if ($why = $this->refusal($c, $account, $purpose)) {
            return ['status' => 'bloqueado', 'detail' => $why];
        }
        $window = $this->windowOpen($c);
        $tpl = $window ? null : self::template($purpose);
        if (! $window && ! $tpl) {
            return ['status' => 'aguardando', 'detail' => 'fora da janela de 24 h e sem modelo aprovado: segue com a próxima resposta ao cliente'];
        }
        $ids = [];
        WhatsAppClient::authorized($c->phone, function () use ($c, $text, $tpl, &$ids) {
            if ($tpl) {
                // variável de modelo: sem quebras de linha/tabulações (regra da Meta), até 1.024 caracteres
                $param = mb_substr(trim(preg_replace('/\s*\n+\s*/u', ' · ', str_replace("\t", ' ', $text)) ?? ''), 0, 1024);
                $ids[] = $this->wa->sendTemplate($c->phone, $tpl[0], $tpl[1], [$param], WhatsAppClient::PURPOSE_AUTO);
            } else {
                foreach (InboundProcessor::split($text) as $part) {
                    $ids[] = $this->wa->sendText($c->phone, $part, WhatsAppClient::PURPOSE_AUTO);
                }
            }
        });
        $ok = $ids !== [] && ! in_array(null, $ids, true);
        WhatsappMessage::query()->create(['account_id' => $c->account_id, 'direction' => 'out', 'wamid' => $ids[0] ?? null, 'phone_hash' => $c->phone_hash,
            'body' => $tpl ? '[modelo '.$tpl[0].'] '.mb_substr($text, 0, 500) : $text, 'intent' => 'auto_'.$purpose, 'status' => $ok ? 'sent' : 'failed']);
        UsageCounter::bump($c->account_id, ['whatsapp_out' => max(1, count($ids))]);
        WebhookDiagnostics::info('automatica', ['finalidade' => $purpose, 'resultado' => $ok ? 'aceita' : 'falhou', 'via' => $tpl ? 'modelo' : 'janela_24h']);
        if (! $ok) {
            Log::warning('WhatsApp: mensagem automática não enviada', ['finalidade' => $purpose, 'final' => $c->phone_last4]);
        }

        return $ok ? ['status' => 'enviado', 'detail' => $tpl ? 'modelo '.$tpl[0] : 'dentro da janela de 24 h'] : ['status' => 'falhou', 'detail' => 'a Meta não aceitou o envio'];
    }

    /** Aviso da assinatura aos números validados e autorizados dos administradores da conta (falha nunca interrompe o fluxo). */
    public function subscriptionNotice(Account $account, string $text): int
    {
        $sent = 0;
        try {
            $admins = Membership::query()->withoutGlobalScopes()->where('account_id', $account->id)->where('role', 'admin')->where('status', 'active')->pluck('user_id');
            $contacts = WhatsappContact::query()->withoutGlobalScopes()->where('account_id', $account->id)->where('active', true)->whereNotNull('verified_at')
                ->where(fn ($q) => $q->whereIn('user_id', $admins)->orWhereNull('user_id'))->get();
            foreach ($contacts as $c) {
                $sent += $this->send($c, $account, 'assinatura', $text)['status'] === 'enviado' ? 1 : 0;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $sent;
    }
}
