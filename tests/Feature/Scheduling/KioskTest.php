<?php

namespace Tests\Feature\Scheduling;

use App\Modules\Platform\Models\Company;
use App\Modules\Queue\Models\QueueTicket;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Totem de autoatendimento: senha retirada pelo paciente, por ordem de chegada, chamada no painel da TV. */
class KioskTest extends TestCase
{
    use SchedulingSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpScheduling();
    }

    private function enableKiosk(array $data = []): string
    {
        $this->actingAs($this->clinic['admin'])->put(route('queue.kiosk.update'), array_merge([
            'branch_id' => $this->branch()->id, 'enabled' => 1, 'types' => ['geral', 'prioridade'], 'return_seconds' => 8,
        ], $data))->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        return json_decode(DB::table('branches')->where('id', $this->branch()->id)->value('settings'), true)['kiosk']['token'];
    }

    private function tickets()
    {
        return $this->context()->runFor($this->company()->id, fn () => QueueTicket::query()->orderBy('arrived_at')->orderBy('number')->get());
    }

    public function test_patient_takes_ticket_at_kiosk_in_arrival_order_and_is_called_on_tv_panel(): void
    {
        $token = $this->enableKiosk();

        $this->get("/totem/{$token}")->assertOk()->assertSee('Toque para retirar sua senha')
            ->assertSee('Atendimento geral')->assertSee('Prioridade')->assertDontSee('Convênio');

        $first = $this->post("/totem/{$token}/senha", ['type' => 'geral']);
        $first->assertRedirect();
        $this->get($first->headers->get('Location'))->assertOk()->assertSee('A001')->assertSee('data-autoprint', false)
            ->assertSee('data-return-url="'.route('kiosk.show', $token).'"', false);

        $this->travel(1)->minutes();
        $this->post("/totem/{$token}/senha", ['type' => 'geral'])->assertRedirect();
        $this->travel(1)->minutes();
        $this->post("/totem/{$token}/senha", ['type' => 'prioridade'])->assertRedirect();
        $this->post("/totem/{$token}/senha", ['type' => 'convenio'])->assertSessionHasErrors('type');

        $this->assertSame(['A001', 'A002', 'P001'], $this->tickets()->pluck('code')->all());
        $this->assertTrue($this->tickets()->every(fn ($t) => $t->created_by === null && $t->status === 'waiting'));

        // Recepção chama: prioridade primeiro, depois ordem de chegada.
        $client = $this->api($this->clinic['admin'])->withHeader('X-Branch-Id', $this->branch()->id);
        $client->postJson('/api/v1/queue/call-next')->assertOk()->assertJsonPath('data.code', 'P001');
        $client->postJson('/api/v1/queue/call-next')->assertOk()->assertJsonPath('data.code', 'A001');
        $client->postJson('/api/v1/queue/call-next')->assertOk()->assertJsonPath('data.code', 'A002');

        // E aparece no painel da TV.
        $this->actingAs($this->clinic['admin'])->put(route('queue.panel.update'), ['branch_id' => $this->branch()->id, 'show_name' => 'none', 'repeat' => 1, 'volume' => 1]);
        $panel = json_decode(DB::table('branches')->where('id', $this->branch()->id)->value('settings'), true)['panel']['token'];
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->getJson("/painel/{$panel}/estado")->assertOk()->assertJsonPath('current.code', 'A002');
    }

    public function test_kiosk_is_protected_by_token_and_can_be_turned_off_or_rotated(): void
    {
        $this->get('/totem/'.str_repeat('x', 40))->assertNotFound();
        $this->get('/totem/curto')->assertNotFound();

        $token = $this->enableKiosk();
        $this->get("/totem/{$token}")->assertOk();

        $this->enableKiosk(['enabled' => 0]);
        $this->get("/totem/{$token}")->assertNotFound();
        $this->post("/totem/{$token}/senha", ['type' => 'geral'])->assertNotFound();

        $new = $this->enableKiosk(['rotate_token' => 1]);
        $this->assertNotSame($token, $new);
        $this->get("/totem/{$token}")->assertNotFound();
        $this->get("/totem/{$new}")->assertOk();

        // Token nunca vai para a auditoria.
        $this->assertStringNotContainsString($new, DB::table('audit_logs')->get()->toJson());
    }

    public function test_kiosk_only_shows_its_own_tickets_and_stops_when_clinic_is_blocked(): void
    {
        $token = $this->enableKiosk();
        $reception = $this->api($this->clinic['admin'])->withHeader('X-Branch-Id', $this->branch()->id)
            ->postJson('/api/v1/queue/tickets', ['type' => 'geral'])->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->get("/totem/{$token}/senha/{$reception}")->assertNotFound();

        $this->context()->runAsSystem(fn () => Company::query()->whereKey($this->company()->id)->update(['status' => Company::STATUS_SUSPENDED]));
        $this->get("/totem/{$token}")->assertNotFound();
    }

    public function test_settings_require_at_least_one_type_and_page_renders(): void
    {
        $this->actingAs($this->clinic['admin'])->put(route('queue.kiosk.update'), [
            'branch_id' => $this->branch()->id, 'enabled' => 1, 'types' => [], 'return_seconds' => 8,
        ])->assertSessionHasErrors('types');

        $this->enableKiosk();
        $this->actingAs($this->clinic['admin'])->get(route('queue.panel'))->assertOk()->assertSee('Totem de autoatendimento')->assertSee('Abrir totem');
    }
}
