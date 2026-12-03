<?php

namespace Tests\Feature\Scheduling;

use Tests\TestCase;

/** Comprovante de agendamento entregue ao paciente: bobina térmica na recepção ou folha A4. */
class AppointmentVoucherTest extends TestCase
{
    use SchedulingSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpScheduling();
    }

    public function test_reception_prints_appointment_voucher_on_thermal_or_a4(): void
    {
        $client = $this->api($this->clinic['admin']);
        $id = $client->postJson('/api/v1/appointments', $this->bookPayload($this->patient('Joana Comprovante'), '09:30'))->assertCreated()->json('data.id');
        $protocol = $client->getJson("/api/v1/appointments/{$id}")->json('data.protocol');
        $this->app['auth']->forgetGuards();

        $admin = $this->clinic['admin'];
        $this->actingAs($admin)->get(route('agenda.show', $id))->assertOk()->assertSee(route('agenda.voucher', $id), false);

        $this->actingAs($admin)->get(route('agenda.voucher', $id))->assertOk()
            ->assertSee('fmt-thermal', false)->assertSee('data-autoprint', false)
            ->assertSee('Joana Comprovante')->assertSee('09:30')->assertSee($protocol);
        $this->actingAs($admin)->get(route('agenda.voucher', [$id, 'format' => 'a4']))->assertOk()->assertSee('fmt-a4', false);
    }

    public function test_voucher_is_isolated_between_clinics(): void
    {
        $id = $this->api($this->clinic['admin'])->postJson('/api/v1/appointments', $this->bookPayload($this->patient('Sigilo'), '08:00'))->assertCreated()->json('data.id');
        $this->app['auth']->forgetGuards();

        ['admin' => $other] = $this->createClinic('Outra Clínica');
        $this->actingAs($other)->get(route('agenda.voucher', $id))->assertNotFound();
    }
}
