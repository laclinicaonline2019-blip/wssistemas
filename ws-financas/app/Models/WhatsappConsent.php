<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * 1.1.18 — autorização EXPRESSA de um número para receber mensagens automáticas (relatórios, lembretes de contas,
 * avisos de vencimento e da assinatura). Sem linha = não autorizado. Revogável no painel ou respondendo PARAR.
 */
class WhatsappConsent extends Model
{
    use HasUlids;

    protected $fillable = ['account_id', 'whatsapp_contact_id', 'auto_messages', 'granted_at', 'revoked_at', 'source'];

    protected function casts(): array
    {
        return ['auto_messages' => 'boolean', 'granted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public static function allows(WhatsappContact $c): bool
    {
        return (bool) static::query()->where('whatsapp_contact_id', $c->id)->value('auto_messages');
    }

    public static function set(WhatsappContact $c, bool $on, string $source): self
    {
        return static::query()->updateOrCreate(['whatsapp_contact_id' => $c->id], ['account_id' => $c->account_id, 'auto_messages' => $on,
            'granted_at' => $on ? now() : static::query()->where('whatsapp_contact_id', $c->id)->value('granted_at'), 'revoked_at' => $on ? null : now(), 'source' => $source]);
    }
}
