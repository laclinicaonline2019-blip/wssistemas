<?php

namespace App\Modules\Marketing\Models;

use App\Core\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Foto usada como fundo das cenas do vídeo (disco privado da empresa). */
class MarketingImage extends Model
{
    use BelongsToCompany, HasUlids;

    public const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const MAX = 8;

    protected $fillable = ['campaign_id', 'mime', 'path', 'sha256', 'size_bytes'];
}
