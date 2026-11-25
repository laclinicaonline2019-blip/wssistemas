<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WhatsappContact;
use App\Services\WhatsApp\OfficialNumber;
use Tests\TestCase;

/**
 * 1.1.8 — número oficial do WhatsApp: cadastrado pelo proprietário, exibido ao cliente, botões
 * "Validar pelo WhatsApp" e "Abrir assistente financeiro no WhatsApp", sem link quando não configurado.
 */
class WhatsAppOfficialNumberTest extends TestCase
{
    private function owner(): User
    {
        return User::query()->create(['name' => 'Dono', 'email' => 'dono@t.local', 'password' => 'Senha@Forte123', 'is_platform_admin' => true]);
    }

    private function contactRegistered($u, string $phone = '(11) 98765-4321')
    {
        return $this->actingAs($u)->post('/app/whatsapp', ['phone' => $phone, 'label' => 'Celular', 'can_write' => '1']);
    }

    public function test_proprietario_cadastra_altera_e_remove_o_numero_oficial(): void
    {
        config(['services.whatsapp.display_number' => null]);
        $owner = $this->owner();
        $this->actingAs($owner)->get('/admin/sistema')->assertOk()->assertSee('WhatsApp oficial do WS Finanças em Dia')->assertSee('Nenhum número oficial configurado');

        $this->actingAs($owner)->post('/admin/sistema/whatsapp-oficial', ['numero' => 'abc'])->assertSessionHas('error');
        $this->assertNull(OfficialNumber::get());

        $this->actingAs($owner)->post('/admin/sistema/whatsapp-oficial', ['numero' => '(11) 3003-4000', 'acao' => 'salvar'])->assertSessionHas('ok');
        $this->assertSame('551130034000', OfficialNumber::get()['digits']);
        $this->actingAs($owner)->post('/admin/sistema/whatsapp-oficial', ['numero' => '+55 21 99876-5432', 'acao' => 'salvar'])->assertSessionHas('ok');
        OfficialNumber::flush();
        $this->assertSame(['digits' => '5521998765432', 'display' => '+55 (21) 99876-5432', 'source' => 'painel'], OfficialNumber::get());
        $this->actingAs($owner)->get('/admin/sistema')->assertSee('+55 (21) 99876-5432')->assertSee('https://wa.me/5521998765432', false);
        $this->assertSame(2, AuditLog::query()->where('action', 'plataforma.whatsapp_oficial')->count());

        $this->actingAs($owner)->post('/admin/sistema/whatsapp-oficial', ['numero' => '+55 21 99876-5432', 'acao' => 'remover'])->assertSessionHas('ok');
        OfficialNumber::flush();
        $this->assertNull(OfficialNumber::get());

        // sem cadastro no painel, vale o .env (compatibilidade); o painel tem prioridade
        config(['services.whatsapp.display_number' => '(11) 4000-1234']);
        OfficialNumber::flush();
        $this->assertSame(['551140001234', 'env'], [OfficialNumber::get()['digits'], OfficialNumber::get()['source']]);

        // cliente não acessa a configuração
        [, $u] = $this->makeClient('profissional');
        $this->actingAs($u)->post('/admin/sistema/whatsapp-oficial', ['numero' => '11999999999'])->assertNotFound();   // área do proprietário não existe para clientes
        $this->assertNotSame('5511999999999', OfficialNumber::get()['digits'] ?? null);
    }

    public function test_cliente_ve_o_numero_valida_pelo_botao_e_depois_abre_o_assistente(): void
    {
        OfficialNumber::save('5511930001111');
        [$a, $u] = $this->makeClient('profissional');
        $this->actingAs($u)->get('/app/whatsapp')->assertOk()->assertSee('+55 (11) 93000-1111')->assertDontSee('Abrir assistente financeiro');

        $r = $this->contactRegistered($u);
        $code = session('wa_code')['code'];
        $page = $this->actingAs($u)->withSession(['wa_code' => session('wa_code')])->get('/app/whatsapp')->assertOk();
        $link = 'https://wa.me/5511930001111?text='.rawurlencode('Código de validação do WS Finanças em Dia: '.substr($code, 0, 3).' '.substr($code, 3));
        $page->assertSee('Validar pelo WhatsApp')->assertSee(e($link), false);

        // a mensagem pré-preenchida do botão valida o número de verdade
        config(['services.whatsapp.app_secret' => 'segredo']);
        $text = OfficialNumber::validationText($code);
        $m = ['id' => 'wamid.x1', 'from' => '5511987654321', 'type' => 'text', 'text' => ['body' => $text]];
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [$m]]]]]]]);
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'segredo')], $body)->assertOk();
        $this->assertTrue(WhatsappContact::withoutGlobalScopes()->sole()->verified());

        $this->actingAs($u)->get('/app/whatsapp')->assertSee('Abrir assistente financeiro no WhatsApp')->assertSee('https://wa.me/5511930001111?text=ajuda', false);
        $this->actingAs($u)->get('/app/resumo')->assertSee('Abrir assistente financeiro no WhatsApp');

        // outro cliente: mesmo número oficial, mas não vê nada do primeiro (nem o botão do assistente, sem número validado)
        [, $u2] = $this->makeClient('profissional');
        $this->actingAs($u2)->get('/app/whatsapp')->assertSee('+55 (11) 93000-1111')->assertDontSee('final 4321')->assertDontSee('Abrir assistente financeiro');
    }

    public function test_sem_numero_oficial_mostra_aviso_e_nao_gera_link(): void
    {
        config(['services.whatsapp.display_number' => null]);
        [, $u] = $this->makeClient('profissional');
        $this->contactRegistered($u);
        $flash = session('wa_code');
        $page = $this->actingAs($u)->withSession(['wa_code' => $flash])->get('/app/whatsapp')->assertOk();
        $page->assertSee('ainda não foi configurado')->assertDontSee('wa.me', false)->assertDontSee('Validar pelo WhatsApp')->assertSee(substr($flash['code'], 0, 3));
        WhatsappContact::withoutGlobalScopes()->update(['verified_at' => now()]);
        $this->actingAs($u)->get('/app/whatsapp')->assertDontSee('wa.me', false)->assertDontSee('Abrir assistente financeiro');
        $this->actingAs($u)->get('/app/resumo')->assertDontSee('wa.me', false);
        $this->assertNull(OfficialNumber::link('ajuda'));
    }

    public function test_normalizacao_do_numero(): void
    {
        $this->assertSame('5511987654321', OfficialNumber::normalize('(11) 98765-4321'));
        $this->assertSame('5511987654321', OfficialNumber::normalize('+55 11 98765 4321'));
        $this->assertSame('551130034000', OfficialNumber::normalize('11 3003-4000'));
        $this->assertSame('14155552671', OfficialNumber::normalize('+1 415 555 2671'));
        $this->assertNull(OfficialNumber::normalize('12345'));
        $this->assertNull(OfficialNumber::normalize('55119876543210'));
        $this->assertNull(OfficialNumber::normalize(''));
        $this->assertSame('+55 (11) 98765-4321', OfficialNumber::format('5511987654321'));
    }
}
