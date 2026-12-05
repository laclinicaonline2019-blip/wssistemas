<?php

namespace App\Services\WhatsApp;

use App\Core\Audit\AuditLogger;
use App\Core\Support\BusinessRule;
use App\Core\Tenancy\TenantContext;
use App\Models\Account;
use App\Models\AccountMeta;
use App\Models\ReportPreference;
use App\Models\WhatsappActivation;
use App\Models\WhatsappConsent;
use App\Models\WhatsappContact;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 1.1.18 — ativação do WhatsApp DURANTE o cadastro.
 *
 *  1. o cliente informa o celular com DDD; geramos um código único (WSF-XXXXXX, 30 min) — o anterior deixa de valer;
 *  2. o botão "Ativar meu WhatsApp" abre o WhatsApp oficial com a mensagem já preenchida; o PRÓPRIO cliente envia
 *     (é a primeira mensagem — o sistema nunca inicia a conversa);
 *  3. ao receber, o código tem prioridade sobre qualquer interpretação financeira: confere código, validade, número
 *     de origem (tem de ser o informado) e se o número já pertence a outra conta; então vincula o número à conta;
 *  4. a tela de cadastro consulta a situação e mostra "WhatsApp ativado". Fechou a página? Ao entrar de novo, o
 *     cadastro continua na mesma etapa, com o mesmo código (enquanto válido) ou um novo.
 */
class Activation
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $ctx) {}

    public static function validPhone(string $phone): ?string
    {
        $d = WhatsappContact::normalize($phone);

        return (strlen($d) === 12 || strlen($d) === 13) && str_starts_with($d, '55') ? $d : null;
    }

    /** Número já validado em OUTRA conta? */
    public static function takenByOther(string $phoneHash, string $accountId): bool
    {
        return WhatsappContact::query()->withoutGlobalScopes()->where('phone_hash', $phoneHash)->where('account_id', '!=', $accountId)->exists();
    }

    public function current(Account $account): ?WhatsappActivation
    {
        return WhatsappActivation::query()->where('account_id', $account->id)->whereNull('canceled_at')->latest('created_at')->first();
    }

    public function confirmed(Account $account): bool
    {
        return WhatsappActivation::query()->where('account_id', $account->id)->whereNotNull('confirmed_at')->exists();
    }

    public function start(Account $account, ?string $userId, string $phone, bool $autoMessages): WhatsappActivation
    {
        $digits = self::validPhone($phone) ?? throw new BusinessRule('Informe o celular do WhatsApp com DDD. Ex.: (11) 98765-4321', 'telefone');
        $hash = WhatsappContact::hashPhone($digits);
        if (self::takenByOther($hash, $account->id)) {
            throw new BusinessRule('Este número de WhatsApp já está vinculado a outra conta do WS Finanças. Use outro número ou fale com o suporte.', 'telefone');
        }

        return DB::transaction(function () use ($account, $userId, $digits, $hash, $autoMessages) {
            WhatsappActivation::query()->where('account_id', $account->id)->whereNull('confirmed_at')->whereNull('canceled_at')->update(['canceled_at' => now()]);
            do {
                $code = WhatsappActivation::newCode();
            } while (WhatsappActivation::query()->where('code_hash', WhatsappActivation::hashCode($code))->exists());
            $a = WhatsappActivation::query()->create(['account_id' => $account->id, 'user_id' => $userId, 'phone' => $digits, 'phone_hash' => $hash, 'phone_last4' => substr($digits, -4),
                'code' => $code, 'code_hash' => WhatsappActivation::hashCode($code), 'expires_at' => now()->addMinutes(WhatsappActivation::TTL_MINUTES), 'auto_messages' => $autoMessages]);
            AccountMeta::for($account->id)->update(['signup_step' => 'whatsapp']);
            $this->audit->log('whatsapp.ativacao_gerada', $a, ['final' => $a->phone_last4, 'validade_min' => WhatsappActivation::TTL_MINUTES], accountId: $account->id, userId: $userId);

            return $a;
        });
    }

    /** Novo código para o mesmo número (o anterior deixa de valer). */
    public function regenerate(Account $account, ?string $userId): WhatsappActivation
    {
        $cur = $this->current($account) ?? throw new BusinessRule('Informe primeiro o número do WhatsApp.');
        if ($cur->confirmed_at) {
            throw new BusinessRule('Este WhatsApp já está ativado.');
        }

        return $this->start($account, $userId, $cur->phone, $cur->auto_messages);
    }

    /** Mensagem do cliente com o código. @return array{status:string, reply:string, account_id:?string} */
    public function confirm(string $code, string $fromPhone): array
    {
        $fromHash = WhatsappContact::hashPhone($fromPhone);
        // tentativas com código errado por número (proteção contra adivinhação): 10 por hora
        $key = 'wsf:wa:ativacao:'.$fromHash;
        if ((int) Cache::get($key, 0) >= 10) {
            return ['status' => 'bloqueado', 'reply' => '🔒 Muitas tentativas com código inválido. Aguarde uma hora e gere um novo código na tela de cadastro.', 'account_id' => null];
        }
        $a = WhatsappActivation::query()->where('code_hash', WhatsappActivation::hashCode($code))->first();
        $fail = function (string $status, string $reply, ?string $accountId = null) use ($key) {
            Cache::add($key, 0, now()->addHour());
            Cache::increment($key);

            return ['status' => $status, 'reply' => $reply, 'account_id' => $accountId];
        };
        if (! $a || $a->canceled_at) {
            return $fail('invalido', "❌ Código não reconhecido.\nNa tela de cadastro do WS Finanças, toque em *Gerar novo código* e envie a nova mensagem sem alterar o texto.");
        }
        if ($a->confirmed_at) {
            return hash_equals($a->phone_hash, $fromHash)
                ? ['status' => 'ja_ativado', 'reply' => '✅ Este WhatsApp já está ativado. Volte à tela de cadastro para continuar.', 'account_id' => $a->account_id]
                : $fail('invalido', '❌ Código já utilizado. Gere um novo código na tela de cadastro.');
        }
        if ($a->expired()) {
            return $fail('expirado', "⌛ Este código expirou.\nNa tela de cadastro, toque em *Gerar novo código* e envie a nova mensagem.", $a->account_id);
        }
        if (! hash_equals($a->phone_hash, $fromHash)) {
            $a->increment('attempts');

            return $fail('outro_numero', '⚠️ Este código foi gerado para o celular de final '.$a->phone_last4.'. Envie a mensagem a partir desse número ou altere o número na tela de cadastro.', $a->account_id);
        }
        if (self::takenByOther($fromHash, $a->account_id)) {
            return $fail('duplicado', '⚠️ Este número já está vinculado a outra conta do WS Finanças e não pode ser usado aqui. Fale com o suporte.', $a->account_id);
        }

        $contact = DB::transaction(function () use ($a) {
            $locked = WhatsappActivation::query()->whereKey($a->id)->lockForUpdate()->first();
            if ($locked->confirmed_at) {
                return WhatsappContact::query()->withoutGlobalScopes()->find($locked->whatsapp_contact_id);
            }

            return $this->ctx->runFor($a->account_id, function () use ($locked) {
                $contact = WhatsappContact::query()->where('phone_hash', $locked->phone_hash)->first();
                $attrs = ['active' => true, 'verified_at' => now(), 'verify_code_hash' => null, 'verify_expires_at' => null, 'verify_attempts' => 0];
                if ($contact) {
                    $contact->forceFill($attrs)->save();
                } else {
                    $contact = WhatsappContact::query()->create(['user_id' => $locked->user_id, 'label' => 'Titular', 'phone' => $locked->phone, 'phone_hash' => $locked->phone_hash,
                        'phone_last4' => $locked->phone_last4, 'can_write' => true, 'reminders_opt_in' => $locked->auto_messages, 'active' => true]);
                    $contact->forceFill($attrs)->save();
                }
                if ($locked->auto_messages) {
                    WhatsappConsent::set($contact, true, 'cadastro');
                    $pref = ReportPreference::query()->first();
                    if ($pref && ! $pref->whatsapp_contact_id) {
                        $pref->update(['whatsapp_contact_id' => $contact->id]);
                    }
                }
                $locked->update(['confirmed_at' => now(), 'whatsapp_contact_id' => $contact->id]);
                $this->audit->log('whatsapp.ativado', $contact, ['final' => $contact->phone_last4, 'mensagens_automaticas' => $locked->auto_messages], accountId: $locked->account_id, channel: 'whatsapp');

                return $contact;
            });
        });
        $account = Account::query()->with('subscription')->find($a->account_id);
        $next = $account && $account->awaitingPayment()
            ? "\n\nAgora volte à tela de cadastro para concluir o pagamento. Assim que ele for confirmado, o assistente é liberado aqui."
            : "\n\nPronto! Já pode lançar e consultar por aqui. Exemplo: *paguei 50 de almoço*. Digite *ajuda* para ver mais.";

        return ['status' => 'ok', 'reply' => '✅ *WhatsApp ativado!* Número final '.$contact?->phone_last4.' vinculado à sua conta do WS Finanças em Dia.'.$next, 'account_id' => $a->account_id];
    }
}
