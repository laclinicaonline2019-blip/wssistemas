<?php

namespace App\Modules\Help\Models;

use App\Core\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Vídeo de ajuda da PLATAFORMA (sem company_id): o Super Admin cadastra uma vez
 * e todas as clínicas veem. Só YouTube/Vimeo (embutidos pelo player oficial).
 */
class TutorialVideo extends Model
{
    use Auditable, HasUlids;

    protected string $auditName = 'tutorial_video';

    protected $fillable = ['title', 'description', 'url', 'provider', 'video_id', 'screen', 'duration_minutes', 'position', 'is_active'];

    protected $attributes = ['is_active' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'position' => 'integer', 'duration_minutes' => 'integer'];
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('position')->orderBy('title');
    }

    /** URL do player (YouTube sem cookies / Vimeo com "do not track"). */
    public function embedUrl(): string
    {
        return match ($this->provider) {
            'vimeo' => 'https://player.vimeo.com/video/'.rawurlencode($this->video_id).'?dnt=1',
            default => 'https://www.youtube-nocookie.com/embed/'.rawurlencode($this->video_id).'?rel=0',
        };
    }

    public function thumbnailUrl(): ?string
    {
        return $this->provider === 'youtube' ? 'https://i.ytimg.com/vi/'.rawurlencode($this->video_id).'/hqdefault.jpg' : null;
    }

    public function screenLabel(): ?string
    {
        return $this->screen ? (config('help.screens.'.$this->screen)[0] ?? $this->screen) : null;
    }
}
