<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** 1.1.18 — registro do aceite: documento, versão, data e hora (IP guardado só como hash). */
class LegalAcceptance extends Model
{
    use HasUlids;

    protected $fillable = ['account_id', 'user_id', 'document', 'version', 'accepted_at', 'ip_hash', 'user_agent'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }
}
