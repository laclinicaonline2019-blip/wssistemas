<?php

namespace App\Modules\Help\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Help\Models\TutorialVideo;
use App\Modules\Help\Services\VideoUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Plataforma → Tutoriais: o Super Admin mantém os vídeos que todas as clínicas veem. */
class PlatformTutorialController extends Controller
{
    public function index(): View
    {
        return view('platform.tutorials', [
            'videos' => TutorialVideo::query()->ordered()->get(),
            'screens' => collect(config('help.screens'))->map(fn ($s) => $s[0]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        TutorialVideo::create($this->data($request));

        return back()->with('success', 'Vídeo publicado para todas as clínicas.');
    }

    public function update(Request $request, TutorialVideo $video): RedirectResponse
    {
        $video->update($this->data($request));

        return back()->with('success', 'Vídeo atualizado.');
    }

    public function destroy(TutorialVideo $video): RedirectResponse
    {
        $video->delete();

        return back()->with('success', 'Vídeo removido.');
    }

    private function data(Request $request): array
    {
        $v = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'url' => ['required', 'string', 'max:500'],
            'screen' => ['nullable', Rule::in(array_keys(config('help.screens')))],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], ['title' => 'título', 'url' => 'link do vídeo', 'screen' => 'tela']);

        $parsed = VideoUrl::parse($v['url']);
        if ($parsed === null) {
            throw ValidationException::withMessages(['url' => 'Informe um link do YouTube ou do Vimeo (ex.: https://www.youtube.com/watch?v=…).']);
        }

        return [
            ...$v, ...$parsed,
            'url' => trim($v['url']),
            'position' => $v['position'] ?? 0,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
