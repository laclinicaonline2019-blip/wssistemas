<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Uma chamada a um fornecedor de IA: tokens, custo estimado, situação e erro (nunca o conteúdo da mensagem). */
class AiUsageLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['account_id', 'provider', 'model', 'feature', 'status', 'error_code', 'http', 'input_tokens', 'output_tokens', 'cost_usd_micros', 'ms', 'fallback'];

    protected function casts(): array
    {
        return ['fallback' => 'boolean'];
    }
}
