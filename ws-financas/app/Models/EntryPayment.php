<?php

namespace App\Models;

use App\Core\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Histórico de pagamento de uma conta (1.1.12): total ou parcial, com juros/multa e desconto. */
class EntryPayment extends Model
{
    use BelongsToAccount, HasUlids;

    protected $fillable = ['company_id', 'entry_id', 'paid_entry_id', 'original_cents', 'amount_cents', 'interest_cents', 'discount_cents', 'kind', 'paid_on', 'method', 'channel'];

    protected function casts(): array
    {
        return ['original_cents' => 'integer', 'amount_cents' => 'integer', 'interest_cents' => 'integer', 'discount_cents' => 'integer', 'paid_on' => 'date'];
    }
}
