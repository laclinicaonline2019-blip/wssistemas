<?php

namespace App\Modules\Marketing\Http\Controllers;

use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\Format;
use App\Http\Controllers\Controller;
use App\Modules\Marketing\Models\MarketingCampaign;
use App\Modules\Marketing\Models\MarketingImage;
use App\Modules\Marketing\Models\MarketingProfile;
use App\Modules\Marketing\Services\CampaignService;
use App\Modules\Marketing\Services\ComplianceChecker;
use App\Modules\Marketing\Services\MarketingAgents;
use App\Modules\Marketing\Services\MarketingPipeline;
use App\Modules\Marketing\Services\Narrator;
use App\Modules\Marketing\Services\VideoScript;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Marketing da empresa: agentes de IA, aprovação, vídeo e resultados. */
class MarketingWebController extends Controller
{
    public function __construct(private readonly CampaignService $service, private readonly MarketingPipeline $pipeline) {}

    public function index(): View
    {
        return view('marketing.index', [
            'campaigns' => MarketingCampaign::query()->with('creator:id,name')->withCount(['steps as done_count' => fn ($q) => $q->where('status', 'done')->where('agent', '!=', 'resultados')])->latest()->paginate(20),
            'profile' => MarketingProfile::query()->first(),
            'config' => $this->pipeline->config(),
        ]);
    }

    public function profile(): View
    {
        return view('marketing.profile', ['profile' => MarketingProfile::query()->first() ?? new MarketingProfile]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'offer' => ['required', 'string', 'max:4000'], 'region' => ['required', 'string', 'max:255'],
            'audience' => ['nullable', 'string', 'max:2000'], 'differentials' => ['nullable', 'string', 'max:2000'], 'competitors' => ['nullable', 'string', 'max:2000'],
            'tone' => ['nullable', 'string', 'max:255'], 'restrictions' => ['nullable', 'string', 'max:2000'], 'legal_notice' => ['nullable', 'string', 'max:500'],
        ], [], ['offer' => 'o que a empresa divulga', 'region' => 'região']);
        (MarketingProfile::query()->first() ?? new MarketingProfile)->fill($data)->save();

        return redirect()->route('marketing.index')->with('success', 'Perfil de marketing salvo.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'objective' => ['required', 'string', 'max:3000'],
            'channels' => ['required', 'array', 'min:1'], 'channels.*' => ['distinct', Rule::in(array_keys(MarketingCampaign::CHANNELS))],
            'budget' => ['nullable', 'string', 'max:20'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ], [], ['title' => 'nome', 'objective' => 'objetivo', 'channels' => 'canais', 'budget' => 'verba', 'starts_on' => 'início', 'ends_on' => 'fim']);
        $data['channels'] = array_values($data['channels']);
        $data['budget_cents'] = $this->money($data['budget'] ?? null, 'budget');
        unset($data['budget']);

        return redirect()->route('marketing.show', $this->service->create($request->user(), $data))->with('success', 'Campanha criada. Os agentes começaram a trabalhar.');
    }

    public function show(MarketingCampaign $campaign, ComplianceChecker $compliance, Narrator $narrator): View
    {
        $campaign->load(['steps', 'images', 'results', 'creator:id,name', 'decider:id,name']);
        $steps = $campaign->steps->keyBy('agent');
        // A pesquisa cita terceiros; a checagem vale para o que vai a público.
        $public = collect(['copy', 'criativos', 'video'])->map(fn ($a) => $steps->get($a)?->asText())->implode("\n");

        return view('marketing.show', [
            'campaign' => $campaign, 'steps' => $steps, 'labels' => MarketingAgents::LABELS, 'video' => $steps->get('video')?->video(),
            'hash' => $campaign->contentHash(), 'alerts' => $compliance->check($public), 'hasBlanks' => str_contains($public, '[PREENCHER'),
            'narration' => $narrator->available($this->pipeline->config()), 'isMock' => $this->pipeline->config()->provider === 'mock',
            'working' => $campaign->status === 'generating' || in_array($steps->get('resultados')?->status, ['pending', 'running'], true),
        ]);
    }

    public function retry(MarketingCampaign $campaign): RedirectResponse
    {
        $this->service->retry($campaign);

        return back()->with('success', 'Os agentes vão continuar de onde pararam.');
    }

    public function change(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $data = $request->validate(['agent' => ['required', Rule::in(MarketingAgents::PIPELINE)], 'feedback' => ['required', 'string', 'min:5', 'max:1000']], [], ['agent' => 'agente', 'feedback' => 'ajuste']);
        $this->service->requestChange($campaign, $data['agent'], $data['feedback']);

        return back()->with('success', 'Ajuste enviado ao agente. A campanha volta para aprovação quando ele terminar.');
    }

    public function edit(Request $request, MarketingCampaign $campaign, string $agent): RedirectResponse
    {
        if ($agent === 'video') {
            $data = $request->validate(['cenas' => ['required', 'array', 'max:'.VideoScript::MAX_SCENES], 'cenas.*.texto' => ['nullable', 'string', 'max:120'],
                'cenas.*.narracao' => ['nullable', 'string', 'max:400'], 'cenas.*.segundos' => ['required', 'integer', 'between:2,15'], 'legenda' => ['nullable', 'string', 'max:2000']]);
            $video = VideoScript::normalize($data) ?? throw ValidationException::withMessages(['cenas' => 'O vídeo precisa de pelo menos uma cena com texto.']);
            $content = json_encode($video, JSON_UNESCAPED_UNICODE);
        } else {
            $content = $request->validate(['content' => ['required', 'string', 'max:60000']], [], ['content' => 'conteúdo'])['content'];
        }
        $this->service->editStep($campaign, $agent, $content);

        return back()->with('success', 'Conteúdo atualizado.');
    }

    public function approve(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $data = $request->validate(['hash' => ['required', 'string', 'size:64'], 'reviewed' => ['accepted'], 'note' => ['nullable', 'string', 'max:1000']],
            ['reviewed.accepted' => 'Confirme que você revisou todo o material.']);
        $this->service->approve($request->user(), $campaign, $data['hash'], $data['note'] ?? null);

        return back()->with('success', 'Campanha aprovada. O material está liberado para divulgação.');
    }

    public function reject(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']], [], ['note' => 'motivo']);
        $this->service->reject($request->user(), $campaign, $data['note']);

        return back()->with('success', 'Campanha reprovada. Nada será divulgado.');
    }

    public function publish(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $data = $request->validate(['published_url' => ['nullable', 'url:http,https', 'max:500']], [], ['published_url' => 'link']);
        $this->service->publish($request->user(), $campaign, $data['published_url'] ?? null);

        return back()->with('success', 'Divulgação registrada. Informe os resultados para o agente analisar.');
    }

    /** Material aprovado em texto, para levar às plataformas. */
    public function export(MarketingCampaign $campaign): Response
    {
        $this->service->assertReleased($campaign);
        $text = "{$campaign->title}\nAprovada em ".$campaign->decided_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i').' por '.($campaign->decider?->name ?? '—')."\n";
        foreach ($campaign->steps()->whereNotIn('agent', ['concorrentes', 'resultados'])->get() as $step) {
            $text .= "\n\n===== ".mb_strtoupper(MarketingAgents::LABELS[$step->agent])." =====\n\n".$step->asText();
        }

        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="campanha-'.(Str::slug($campaign->title) ?: 'marketing').'.txt"']);
    }

    public function storeImage(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $request->validate(['image' => ['required', 'file', 'max:5120']], [], ['image' => 'foto']);
        $this->service->addImage($campaign, $request->file('image'));

        return back()->with('success', 'Foto adicionada ao vídeo.');
    }

    public function image(MarketingCampaign $campaign, MarketingImage $image): StreamedResponse
    {
        abort_unless($image->campaign_id === $campaign->id, 404);

        return Storage::disk(CampaignService::DISK)->response($image->path, null, ['Content-Type' => $image->mime]);
    }

    public function destroyImage(MarketingCampaign $campaign, MarketingImage $image): RedirectResponse
    {
        abort_unless($image->campaign_id === $campaign->id, 404);
        $this->service->removeImage($campaign, $image);

        return back()->with('success', 'Foto removida.');
    }

    /** Narração de uma cena. O texto vem do roteiro salvo, nunca do navegador. */
    public function narration(MarketingCampaign $campaign, int $scene, Narrator $narrator): Response
    {
        $text = $campaign->steps()->where('agent', 'video')->first()?->video()['cenas'][$scene]['narracao'] ?? '';
        abort_if($text === '', 404);

        return response($narrator->speak($campaign, $text), 200, ['Content-Type' => 'audio/mpeg']);
    }

    public function storeResult(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        if (! $campaign->isReleased()) {
            throw new BusinessRuleViolation('Informe resultados depois que a campanha for aprovada.', 'marketing_status');
        }
        $count = ['nullable', 'integer', 'between:0,2000000000'];
        $data = $request->validate([
            'channel' => ['required', Rule::in(array_keys(MarketingCampaign::CHANNELS))], 'period_start' => ['required', 'date'], 'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'spend' => ['nullable', 'string', 'max:20'], 'revenue' => ['nullable', 'string', 'max:20'],
            'impressions' => $count, 'clicks' => $count, 'leads' => $count, 'appointments' => $count,
        ], [], ['channel' => 'canal', 'period_start' => 'início', 'period_end' => 'fim', 'spend' => 'gasto', 'revenue' => 'faturamento', 'impressions' => 'impressões', 'clicks' => 'cliques', 'leads' => 'contatos', 'appointments' => 'consultas']);
        $campaign->results()->create([
            'channel' => $data['channel'], 'period_start' => $data['period_start'], 'period_end' => $data['period_end'],
            'spend_cents' => $this->money($data['spend'] ?? null, 'spend'), 'revenue_cents' => $this->money($data['revenue'] ?? null, 'revenue'),
        ] + array_map('intval', ['impressions' => $data['impressions'] ?? 0, 'clicks' => $data['clicks'] ?? 0, 'leads' => $data['leads'] ?? 0, 'appointments' => $data['appointments'] ?? 0]));

        return back()->with('success', 'Resultado registrado.');
    }

    public function analyze(MarketingCampaign $campaign): RedirectResponse
    {
        $this->service->analyze($campaign);

        return back()->with('success', 'O agente está analisando os resultados.');
    }

    private function money(?string $value, string $field): int
    {
        if ($value === null || trim($value) === '') {
            return 0;
        }
        $cents = Format::parseMoney($value);
        if ($cents === null || $cents < 0) {
            throw ValidationException::withMessages([$field => 'Valor inválido.']);
        }

        return $cents;
    }
}
