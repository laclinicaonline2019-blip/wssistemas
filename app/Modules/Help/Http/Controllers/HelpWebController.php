<?php

namespace App\Modules\Help\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Help\Models\TutorialVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Ajuda e tutoriais (clínicas): vídeos da plataforma, filtráveis por tela. */
class HelpWebController extends Controller
{
    public function index(Request $request): View
    {
        $screens = config('help.screens');
        $screen = $request->query('tela');
        $screen = is_string($screen) && isset($screens[$screen]) ? $screen : null;
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $videos = TutorialVideo::query()->active()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', $like)->orWhere('description', 'like', $like)))
            ->ordered()->get();

        // Tela sem vídeo (botão "Ajuda"): mostra todos, avisando.
        $missing = null;
        if ($screen !== null && ! $videos->contains('screen', $screen)) {
            $missing = $screens[$screen][0];
            $screen = null;
        }

        // Agrupa na ordem das telas (config/help.php); vídeos sem tela ficam em "Geral".
        $groups = [];
        foreach ($screens as $key => [$label]) {
            $items = $videos->where('screen', $key)->values();
            if ($items->isNotEmpty() && ($screen === null || $screen === $key)) {
                $groups[$key] = ['label' => $label, 'videos' => $items];
            }
        }
        $general = $videos->filter(fn ($v) => ! $v->screen || ! isset($screens[$v->screen]))->values();
        if ($general->isNotEmpty() && $screen === null) {
            $groups['geral'] = ['label' => 'Geral', 'videos' => $general];
        }

        $available = collect($screens)->filter(fn ($s, $key) => $videos->contains('screen', $key))->map(fn ($s) => $s[0]);

        return view('help.index', [
            'groups' => $groups, 'screen' => $screen, 'screenLabel' => $screen ? $screens[$screen][0] : null,
            'available' => $available, 'q' => $q, 'missing' => $missing, 'total' => $videos->count(),
        ]);
    }

    /** Tela (config/help.php) a que pertence a rota atual — usado pelo botão "Ajuda" do topo. */
    public static function screenFor(?string $routeName): ?string
    {
        if (! $routeName) {
            return null;
        }

        foreach (config('help.screens') as $key => [, $patterns]) {
            foreach ($patterns as $pattern) {
                if (Str::is($pattern, $routeName)) {
                    return $key;
                }
            }
        }

        return null;
    }
}
