<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * 1.1.18 — ativação do WhatsApp durante o cadastro. O cliente envia, do próprio celular, a mensagem já preenchida com
 * o código (ex.: WSF-7K3P9Q). O código é único (hash com índice único), vale 30 minutos e só ativa o número informado.
 */
class WhatsappActivation extends Model
{
    use HasUlids;

    public const TTL_MINUTES = 30;

    public const MAX_ATTEMPTS = 5;

    /** sem letras/dígitos que se confundem (0/O, 1/I/L) */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const PATTERN = '/\bWSF[\s\-_]*([A-Za-z0-9]{6})\b/u';

    protected $fillable = ['account_id', 'user_id', 'phone', 'phone_hash', 'phone_last4', 'code', 'code_hash', 'expires_at', 'attempts', 'auto_messages', 'confirmed_at', 'whatsapp_contact_id', 'canceled_at'];

    protected $hidden = ['code', 'code_hash', 'phone'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'code' => 'encrypted', 'expires_at' => 'datetime', 'confirmed_at' => 'datetime', 'canceled_at' => 'datetime', 'auto_messages' => 'boolean'];
    }

    public static function newCode(): string
    {
        $c = '';
        for ($i = 0; $i < 6; $i++) {
            $c .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return 'WSF-'.$c;
    }

    public static function hashCode(string $code): string
    {
        $core = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', preg_replace('/^\s*WSF/i', '', $code)) ?? '');

        return hash_hmac('sha256', 'ativacao|'.$core, (string) config('app.key'));
    }

    /** Código citado na mensagem (ou null). */
    public static function extract(?string $text): ?string
    {
        return $text !== null && preg_match(self::PATTERN, $text, $m) ? 'WSF-'.strtoupper($m[1]) : null;
    }

    public function expired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function pending(): bool
    {
        return ! $this->confirmed_at && ! $this->canceled_at;
    }

    public function message(): string
    {
        return 'Quero ativar meu WhatsApp no WS Finanças em Dia. Código: '.$this->code;
    }
}
