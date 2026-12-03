<?php

namespace Tests\Feature\Platform;

use App\Modules\Help\Http\Controllers\HelpWebController;
use App\Modules\Help\Models\TutorialVideo;
use App\Modules\Help\Services\VideoUrl;
use App\Modules\Identity\Models\User;
use Tests\TestCase;

/** Fase 21 — tutoriais em vídeo: cadastrados pela plataforma, vistos por todas as clínicas. */
class TutorialVideoTest extends TestCase
{
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wsfacilitsaude.security.super_admin_requires_2fa' => false]);
        $this->super = $this->context()->runAsSystem(function () {
            $u = new User(['name' => 'Root', 'email' => 'root@example.test', 'password' => self::PASSWORD]);
            $u->is_super_admin = true;
            $u->save();

            return $u;
        });
    }

    public function test_video_url_parser_accepts_youtube_and_vimeo_only(): void
    {
        $this->assertSame(['provider' => 'youtube', 'video_id' => 'dQw4w9WgXcQ'], VideoUrl::parse('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10'));
        $this->assertSame(['provider' => 'youtube', 'video_id' => 'dQw4w9WgXcQ'], VideoUrl::parse('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame(['provider' => 'youtube', 'video_id' => 'dQw4w9WgXcQ'], VideoUrl::parse('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame(['provider' => 'youtube', 'video_id' => 'dQw4w9WgXcQ'], VideoUrl::parse('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(['provider' => 'vimeo', 'video_id' => '76979871'], VideoUrl::parse('https://vimeo.com/76979871'));
        $this->assertSame(['provider' => 'vimeo', 'video_id' => '76979871'], VideoUrl::parse('https://player.vimeo.com/video/76979871'));
        $this->assertNull(VideoUrl::parse('https://evil.test/watch?v=dQw4w9WgXcQ'));
        $this->assertNull(VideoUrl::parse('javascript:alert(1)'));
        $this->assertNull(VideoUrl::parse('https://www.youtube.com/watch?v=<script>'));
    }

    public function test_super_admin_publishes_video_and_every_clinic_sees_it(): void
    {
        $this->actingAs($this->super)->post(route('platform.tutorials.store'), [
            'title' => 'Como montar a agenda', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'screen' => 'agenda',
            'duration_minutes' => 4, 'position' => 1, 'is_active' => '1', 'description' => 'Grade de horários.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->super)->post(route('platform.tutorials.store'), [
            'title' => 'Vídeo rascunho', 'url' => 'https://vimeo.com/76979871', 'is_active' => '0',
        ])->assertRedirect();

        $video = TutorialVideo::query()->where('title', 'Como montar a agenda')->firstOrFail();
        $this->assertSame(['youtube', 'dQw4w9WgXcQ'], [$video->provider, $video->video_id]);

        foreach (['Clínica Um', 'Clínica Dois'] as $name) {
            ['admin' => $admin] = $this->createClinic($name);
            $response = $this->actingAs($admin)->get(route('help.index'))->assertOk()
                ->assertSee('Como montar a agenda')->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
                ->assertDontSee('Vídeo rascunho');
            $this->assertStringContainsString('https://www.youtube-nocookie.com', $response->headers->get('Content-Security-Policy'));
        }

        // Outras telas não liberam players externos.
        $csp = $this->actingAs($admin)->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('youtube', $csp);
    }

    public function test_help_page_filters_by_screen_and_falls_back_when_screen_has_no_video(): void
    {
        TutorialVideo::create(['title' => 'Agenda básica', 'url' => 'https://youtu.be/aaaaaaaaaaa', 'provider' => 'youtube', 'video_id' => 'aaaaaaaaaaa', 'screen' => 'agenda']);
        TutorialVideo::create(['title' => 'Cadastro de pacientes', 'url' => 'https://youtu.be/bbbbbbbbbbb', 'provider' => 'youtube', 'video_id' => 'bbbbbbbbbbb', 'screen' => 'pacientes']);
        ['admin' => $admin] = $this->createClinic();

        $this->actingAs($admin)->get(route('help.index', ['tela' => 'agenda']))->assertOk()
            ->assertSee('Agenda básica')->assertDontSee('Cadastro de pacientes');
        $this->actingAs($admin)->get(route('help.index', ['tela' => 'conciliacao']))->assertOk()
            ->assertSee('Ainda não há vídeo específico')->assertSee('Agenda básica')->assertSee('Cadastro de pacientes');
        $this->actingAs($admin)->get(route('help.index', ['q' => 'pacientes']))->assertOk()
            ->assertSee('Cadastro de pacientes')->assertDontSee('Agenda básica');

        $this->assertSame('agenda', HelpWebController::screenFor('agenda.index'));
        $this->assertSame('financeiro', HelpWebController::screenFor('payables.show'));
        $this->assertNull(HelpWebController::screenFor('rota.desconhecida'));

        // Botão "Ajuda" do topo aponta para a tela atual.
        $this->actingAs($admin)->get(route('agenda.index'))->assertOk()->assertSee(route('help.index', ['tela' => 'agenda']), false);
    }

    public function test_invalid_link_is_rejected_and_only_super_admin_manages_videos(): void
    {
        $this->actingAs($this->super)->post(route('platform.tutorials.store'), ['title' => 'X', 'url' => 'https://evil.test/video.mp4', 'is_active' => '1'])
            ->assertSessionHasErrors('url');
        $this->assertSame(0, TutorialVideo::query()->count());

        ['admin' => $admin] = $this->createClinic();
        $this->actingAs($admin)->get(route('platform.tutorials.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('platform.tutorials.store'), ['title' => 'X', 'url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertForbidden();
    }

    public function test_super_admin_updates_and_removes_video(): void
    {
        $video = TutorialVideo::create(['title' => 'Antigo', 'url' => 'https://youtu.be/aaaaaaaaaaa', 'provider' => 'youtube', 'video_id' => 'aaaaaaaaaaa']);

        $this->actingAs($this->super)->get(route('platform.tutorials.index'))->assertOk()->assertSee('Antigo');
        $this->actingAs($this->super)->put(route('platform.tutorials.update', $video), [
            'title' => 'Novo título', 'url' => 'https://vimeo.com/76979871', 'screen' => 'financeiro', 'is_active' => '0',
        ])->assertRedirect();
        $video->refresh();
        $this->assertSame(['Novo título', 'vimeo', '76979871', 'financeiro', false], [$video->title, $video->provider, $video->video_id, $video->screen, $video->is_active]);

        $this->actingAs($this->super)->delete(route('platform.tutorials.destroy', $video))->assertRedirect();
        $this->assertSame(0, TutorialVideo::query()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'tutorial_video.deleted']);
    }
}
