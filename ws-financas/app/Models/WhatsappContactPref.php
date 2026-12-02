<?php

namespace App\Models;

use App\Core\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** 1.1.15 — autorizações de comunicação por número (sem linha = lembretes de renovação aceitos). */
class WhatsappContactPref extends Model
{
    use BelongsToAccount, HasUlids;

    protected ?string $companyColumn = null;

    protected $fillable = ['whatsapp_contact_id', 'renewal_reminders'];

    protected function casts(): array
    {
        return ['renewal_reminders' => 'boolean'];
    }

    public static function acceptsRenewal(WhatsappContact $c): bool
    {
        $p = self::withoutGlobalScopes()->where('whatsapp_contact_id', $c->id)->first();

        return $p === null || $p->renewal_reminders;
    }
}
