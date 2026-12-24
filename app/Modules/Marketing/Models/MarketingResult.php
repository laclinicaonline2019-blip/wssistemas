<?php

namespace App\Modules\Marketing\Models;

use App\Core\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Números de um período num canal, informados pela empresa (Gerenciador de Anúncios, Google Ads…). */
class MarketingResult extends Model
{
    use BelongsToCompany, HasUlids;

    protected $fillable = ['campaign_id', 'channel', 'period_start', 'period_end', 'spend_cents', 'revenue_cents', 'impressions', 'clicks', 'leads', 'appointments'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'spend_cents' => 'integer', 'revenue_cents' => 'integer', 'impressions' => 'integer', 'clicks' => 'integer', 'leads' => 'integer', 'appointments' => 'integer'];
    }

    public function costPerClick(): ?int
    {
        return $this->clicks ? (int) round($this->spend_cents / $this->clicks) : null;
    }

    public function costPerLead(): ?int
    {
        return $this->leads ? (int) round($this->spend_cents / $this->leads) : null;
    }
}
