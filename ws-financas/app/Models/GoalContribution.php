<?php

namespace App\Models;

use App\Core\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Aporte (ou retirada, valor negativo) informado pelo cliente para uma meta financeira. */
class GoalContribution extends Model
{
    use BelongsToAccount, HasUlids;

    protected $fillable = ['company_id', 'goal_id', 'amount_cents', 'date', 'channel'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'date' => 'date'];
    }
}
