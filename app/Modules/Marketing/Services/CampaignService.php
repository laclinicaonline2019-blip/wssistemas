<?php

namespace App\Modules\Marketing\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Security\FileScanner;
use App\Core\Support\BusinessRuleViolation;
use App\Modules\Identity\Models\User;
use App\Modules\Marketing\Models\MarketingCampaign;
use App\Modules\Marketing\Models\MarketingImage;
use App\Modules\Marketing\Models\MarketingProfile;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Ciclo da campanha: criação → agentes → revisão → APROVAÇÃO humana → divulgação → resultados. */
class CampaignService
{
    public const DISK = 'local';

    public function __construct(private readonly MarketingPipeline $pipeline, private readonly AuditLogger $audit) {}

    public function create(User $actor, array $data): MarketingCampaign
    {
        if (! MarketingProfile::query()->exists()) {
            throw new BusinessRuleViolation('Preencha primeiro o perfil de marketing da empresa.', 'marketing_profile');
        }
        $this->pipeline->assertReady();

        return DB::transaction(function () use ($actor, $data) {
            $campaign = new MarketingCampaign($data);
            $campaign->created_by = $actor->id;
            $campaign->save();
            foreach (MarketingAgents::PIPELINE as $i => $agent) {
                $campaign->steps()->create(['agent' => $agent, 'position' => $i + 1]);
            }
            $this->audit->record('marketing.campaign_created', $campaign, new: ['title' => $campaign->title, 'budget_cents' => $campaign->budget_cents]);
            $this->pipeline->dispatch($campaign);

            return $campaign;
        });
    }

    /** Continua de onde parou (falha ou execução interrompida). */
    public function retry(MarketingCampaign $campaign): void
    {
        $this->pipeline->assertReady();
        $this->locked($campaign, ['failed', 'generating'], function (MarketingCampaign $c) {
            $c->steps()->where('agent', '!=', 'resultados')->where('status', 'failed')->update(['status' => 'pending', 'error' => null]);
            $c->forceFill(['status' => 'generating'])->save();
            $this->pipeline->dispatch($c);
        });
    }

    /** Pede ajuste a um agente; a campanha volta para a revisão depois. */
    public function requestChange(MarketingCampaign $campaign, string $agent, string $feedback): void
    {
        $this->pipeline->assertReady();
        $this->locked($campaign, ['review', 'rejected'], function (MarketingCampaign $c) use ($agent, $feedback) {
            $c->steps()->where('agent', $agent)->firstOrFail()->forceFill(['status' => 'pending', 'feedback' => $feedback])->save();
            $c->forceFill(['status' => 'generating', 'decided_by' => null, 'decided_at' => null, 'decision_note' => null])->save();
            $this->audit->record('marketing.change_requested', $c, metadata: ['agent' => $agent]);
            $this->pipeline->dispatch($c);
        });
    }

    public function editStep(MarketingCampaign $campaign, string $agent, string $content): void
    {
        $this->locked($campaign, ['review'], function (MarketingCampaign $c) use ($agent, $content) {
            $c->steps()->where('agent', $agent)->firstOrFail()->forceFill(['content' => $content])->save();
            $this->audit->record('marketing.content_edited', $c, metadata: ['agent' => $agent]);
        });
    }

    /** Aprova exatamente o conteúdo que a pessoa viu: se algo mudou desde então, pede nova revisão. */
    public function approve(User $actor, MarketingCampaign $campaign, string $seenHash, ?string $note): void
    {
        $this->locked($campaign, ['review'], function (MarketingCampaign $c) use ($actor, $seenHash, $note) {
            $hash = $c->contentHash();
            if (! hash_equals($hash, $seenHash)) {
                throw new BusinessRuleViolation('O conteúdo mudou depois que você abriu a tela. Revise novamente antes de aprovar.', 'marketing_content_changed');
            }
            $c->forceFill(['status' => 'approved', 'approved_hash' => $hash, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            $this->audit->record('marketing.campaign_approved', $c, new: ['approved_hash' => $hash, 'budget_cents' => $c->budget_cents]);
        });
    }

    public function reject(User $actor, MarketingCampaign $campaign, string $note): void
    {
        $this->locked($campaign, ['review', 'approved'], function (MarketingCampaign $c) use ($actor, $note) {
            $c->forceFill(['status' => 'rejected', 'approved_hash' => null, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            $this->audit->record('marketing.campaign_rejected', $c, new: ['note' => $note]);
        });
    }

    public function publish(User $actor, MarketingCampaign $campaign, ?string $url): void
    {
        $this->locked($campaign, ['approved'], function (MarketingCampaign $c) use ($actor, $url) {
            $this->assertReleased($c);
            $c->forceFill(['status' => 'published', 'published_at' => now(), 'published_by' => $actor->id, 'published_url' => $url])->save();
            $this->audit->record('marketing.campaign_published', $c, new: ['url' => $url]);
        });
    }

    /** O material só sai do sistema aprovado e idêntico ao que foi aprovado. */
    public function assertReleased(MarketingCampaign $campaign): void
    {
        if (! $campaign->isReleased() || ! hash_equals((string) $campaign->approved_hash, $campaign->contentHash())) {
            throw new BusinessRuleViolation('Este material não está aprovado para divulgação.', 'marketing_not_approved');
        }
    }

    public function analyze(MarketingCampaign $campaign): void
    {
        $this->pipeline->assertReady();
        $this->locked($campaign, ['approved', 'published'], function (MarketingCampaign $c) {
            if (! $c->results()->exists()) {
                throw new BusinessRuleViolation('Informe pelo menos um resultado antes de pedir a análise.', 'marketing_no_results');
            }
            $step = $c->steps()->firstOrNew(['agent' => 'resultados'], ['position' => 99]);
            if ($step->status === 'running' && ! $step->isStale()) {
                throw new BusinessRuleViolation('A análise já está em andamento.', 'marketing_running');
            }
            $step->forceFill(['campaign_id' => $c->id, 'status' => 'pending', 'error' => null])->save();
            $this->pipeline->dispatch($c);
        });
    }

    public function addImage(MarketingCampaign $campaign, UploadedFile $file): void
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        $ext = MarketingImage::MIMES[$mime] ?? throw new BusinessRuleViolation('Envie fotos em JPG, PNG ou WEBP.', 'invalid_file_type');
        app(FileScanner::class)->assertSafe($bytes, $mime, 'marketing_image');

        $this->locked($campaign, ['generating', 'review', 'failed'], function (MarketingCampaign $c) use ($bytes, $mime, $ext) {
            if ($c->images()->count() >= MarketingImage::MAX) {
                throw new BusinessRuleViolation('Limite de '.MarketingImage::MAX.' fotos por campanha.', 'marketing_images');
            }
            $path = "companies/{$c->company_id}/marketing/{$c->id}/".Str::ulid().'.'.$ext;
            Storage::disk(self::DISK)->put($path, $bytes);
            $c->images()->create(['mime' => $mime, 'path' => $path, 'sha256' => hash('sha256', $bytes), 'size_bytes' => strlen($bytes)]);
        });
    }

    public function removeImage(MarketingCampaign $campaign, MarketingImage $image): void
    {
        $this->locked($campaign, ['generating', 'review', 'failed'], fn () => $image->delete());
        Storage::disk(self::DISK)->delete($image->path);
    }

    /** @param list<string> $allowed */
    private function locked(MarketingCampaign $campaign, array $allowed, Closure $fn): void
    {
        DB::transaction(function () use ($campaign, $allowed, $fn) {
            $c = MarketingCampaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if (! in_array($c->status, $allowed, true)) {
                throw new BusinessRuleViolation('Ação não disponível: a campanha está "'.MarketingCampaign::STATUS[$c->status].'".', 'marketing_status');
            }
            $fn($c);
        });
    }
}
