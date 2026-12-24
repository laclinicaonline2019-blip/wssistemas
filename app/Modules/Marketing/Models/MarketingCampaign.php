<?php

namespace App\Modules\Marketing\Models;

use App\Core\Tenancy\BelongsToCompany;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Campanha: nada é liberado para divulgação sem aprovação do conteúdo exato (approved_hash). */
class MarketingCampaign extends Model
{
    use BelongsToCompany, HasUlids;

    public const STATUS = [
        'generating' => 'Agentes trabalhando', 'review' => 'Aguardando aprovação', 'approved' => 'Aprovada',
        'rejected' => 'Reprovada', 'failed' => 'Falhou', 'published' => 'Divulgada',
    ];

    public const BADGES = ['generating' => 'badge-info', 'review' => 'badge-warning', 'approved' => 'badge-success', 'rejected' => 'badge-danger', 'failed' => 'badge-danger', 'published' => 'badge-primary'];

    public const CHANNELS = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'google' => 'Google Ads', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'whatsapp' => 'WhatsApp'];

    protected $fillable = ['title', 'objective', 'channels', 'budget_cents', 'starts_on', 'ends_on'];

    protected $attributes = ['status' => 'generating'];

    protected function casts(): array
    {
        return ['channels' => 'array', 'budget_cents' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'decided_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(MarketingStep::class, 'campaign_id')->orderBy('position');
    }

    public function images(): HasMany
    {
        return $this->hasMany(MarketingImage::class, 'campaign_id')->orderBy('id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(MarketingResult::class, 'campaign_id')->orderByDesc('period_end');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isReleased(): bool
    {
        return in_array($this->status, ['approved', 'published'], true);
    }

    public function channelNames(): string
    {
        return implode(', ', array_map(fn ($c) => self::CHANNELS[$c] ?? $c, $this->channels ?? []));
    }

    /** Impressão digital do que está sendo aprovado: textos, vídeo, fotos, verba, canais e datas. */
    public function contentHash(): string
    {
        return hash('sha256', json_encode([
            $this->title, $this->objective, $this->channels, $this->budget_cents, $this->starts_on?->toDateString(), $this->ends_on?->toDateString(),
            $this->steps()->where('agent', '!=', 'resultados')->get()->map(fn ($s) => [$s->agent, $s->content])->all(),
            $this->images()->get()->map(fn ($i) => [$i->id, $i->sha256])->all(),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
