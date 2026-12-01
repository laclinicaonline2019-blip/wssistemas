<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Escolha do cliente: assinatura com ou sem inteligência artificial. */
class SubscriptionAi extends Model
{
    protected $table = 'subscription_ai';

    protected $primaryKey = 'subscription_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['subscription_id', 'account_id', 'with_ai'];

    protected function casts(): array
    {
        return ['with_ai' => 'boolean'];
    }
}
