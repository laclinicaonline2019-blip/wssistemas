<?php

namespace App\Models;

use App\Core\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Registro de alertas e lembretes (1.1.12): chave única impede repetição; guarda tentativas, falhas e motivo. */
class NotificationLog extends Model
{
    use BelongsToAccount, HasUlids;

    public const KINDS = ['orcamento' => 'Orçamento', 'orcamento_geral' => 'Orçamento geral', 'vencimento' => 'Contas a vencer', 'atrasada' => 'Contas atrasadas',
        'dividas' => 'Dívidas de meses anteriores', 'receber' => 'Valores a receber', 'risco' => 'Risco de saldo insuficiente', 'comprometimento' => 'Renda comprometida', 'meta' => 'Metas financeiras'];

    protected $fillable = ['company_id', 'kind', 'dedupe_key', 'channel', 'status', 'attempts', 'detail', 'error', 'sent_at'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'sent_at' => 'datetime'];
    }
}
