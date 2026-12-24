<?php

namespace App\Modules\Marketing\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Contexto de marketing da empresa: o que todos os agentes leem antes de trabalhar. */
class MarketingProfile extends Model
{
    use Auditable, BelongsToCompany, HasUlids;

    protected string $auditName = 'marketing_profile';

    protected $fillable = ['offer', 'audience', 'region', 'differentials', 'competitors', 'tone', 'restrictions', 'legal_notice'];
}
