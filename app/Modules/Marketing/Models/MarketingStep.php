<?php

namespace App\Modules\Marketing\Models;

use App\Core\Tenancy\BelongsToCompany;
use App\Modules\Marketing\Services\VideoScript;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Entrega de um agente numa campanha. O roteiro do vídeo é guardado em JSON validado. */
class MarketingStep extends Model
{
    use BelongsToCompany, HasUlids;

    /** Depois disso, uma execução "em andamento" é considerada interrompida e pode ser refeita. */
    public const STALE_MINUTES = 15;

    protected $fillable = ['campaign_id', 'agent', 'position'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['sources' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function isStale(): bool
    {
        return $this->status === 'running' && $this->started_at?->lt(now()->subMinutes(self::STALE_MINUTES));
    }

    public function video(): ?array
    {
        return $this->agent === 'video' && $this->content ? json_decode($this->content, true) : null;
    }

    /** Texto simples (exportação e contexto para os próximos agentes). */
    public function asText(): string
    {
        return ($v = $this->video()) ? VideoScript::toText($v) : (string) $this->content;
    }

    /** Markdown da IA sem HTML, links perigosos ou imagens externas. */
    public function asHtml(): string
    {
        return Str::markdown(str_replace('![', '[', (string) $this->content), ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }
}
