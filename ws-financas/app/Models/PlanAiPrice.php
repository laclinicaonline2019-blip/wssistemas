<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Preço do plano COM inteligência artificial (o preço do plano em si é o "sem IA"). */
class PlanAiPrice extends Model
{
    protected $primaryKey = 'plan_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['plan_id', 'offered', 'price_monthly_cents', 'price_yearly_cents'];

    protected function casts(): array
    {
        return ['offered' => 'boolean', 'price_monthly_cents' => 'integer', 'price_yearly_cents' => 'integer'];
    }
}
