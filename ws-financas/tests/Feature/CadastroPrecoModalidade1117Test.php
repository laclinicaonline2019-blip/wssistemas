<?php

namespace Tests\Feature;

use App\Core\Support\BusinessRule;
use App\Models\Plan;
use App\Models\PlanAiPrice;
use App\Models\Subscription;
use App\Services\Billing\BillingService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 1.1.17 — cadastro público: o campo Plano mostra o preço da modalidade escolhida (mensal/anual), com e sem IA,
 * sempre com os valores do banco (painel do proprietário); o valor enviado ao Asaas corresponde à modalidade.
 */
class CadastroPrecoModalidade1117Test extends TestCase
{
    /** Preços "do painel" propositalmente diferentes do seeder: prova que nada está fixo no código. */
    private function precosDoPainel(): Plan
    {
        $p = Plan::query()->where('code', 'profissional')->sole();
        $p->update(['price_monthly_cents' => 7345, 'price_yearly_cents' => 73111]);
        PlanAiPrice::query()->updateOrCreate(['plan_id' => $p->id], ['offered' => true, 'price_monthly_cents' => 10123, 'price_yearly_cents' => 101777]);

        return $p->fresh();
    }

    private function cadastrar(string $email, string $plan, string $cycle)
    {
        return $this->post('/cadastro', ['person_type' => 'pj', 'name' => 'Cliente '.$email, 'admin_name' => 'Adm', 'email' => $email,
            'password' => 'Senha@Forte123', 'password_confirmation' => 'Senha@Forte123', 'plan' => $plan, 'cycle' => $cycle, 'accept' => '1']);
    }

    public function test_pagina_traz_precos_mensal_e_anual_do_banco_para_planos_com_e_sem_ia(): void
    {
        $this->precosDoPainel();
        $html = $this->get('/cadastro')->assertOk()->getContent();

        $this->assertStringContainsString('data-plan-prices', $html);
        $this->assertStringContainsString('data-plan-cycle="plan"', $html);
        // sem IA
        $this->assertStringContainsString('data-mensal="R$ 73,45/mês" data-anual="R$ 731,11/ano"', $html);
        // com IA
        $this->assertStringContainsString('data-mensal="R$ 101,23/mês" data-anual="R$ 1.017,77/ano"', $html);
        // padrão mensal: o texto visível é o mensal
        $this->assertStringContainsString('>Profissional — sem IA — R$ 73,45/mês</option>', $html);
        $this->assertStringContainsString('>Profissional — com inteligência artificial — R$ 101,23/mês</option>', $html);
        // planos sem oferta de IA também têm os dois preços; plano grátis aparece como grátis
        foreach (Plan::query()->where('active', true)->get() as $p) {
            $this->assertStringContainsString('data-mensal="'.e($p->priceLabel('monthly')).'" data-anual="'.e($p->priceLabel('yearly')).'"', $html, $p->code);
        }
        // nenhum preço do seeder ficou fixo na tela do profissional
        $this->assertStringNotContainsString('R$ 69,90', $html);
        $this->assertStringNotContainsString('R$ 699,00', $html);
    }

    public function test_ao_voltar_com_anual_selecionado_a_tela_ja_mostra_os_precos_anuais(): void
    {
        $this->precosDoPainel();
        $html = $this->withSession(['_old_input' => ['cycle' => 'yearly', 'plan' => 'profissional|ia']])->get('/cadastro')->assertOk()->getContent();

        $this->assertStringContainsString('>Profissional — sem IA — R$ 731,11/ano</option>', $html);
        $this->assertStringContainsString('>Profissional — com inteligência artificial — R$ 1.017,77/ano</option>', $html);
        $this->assertStringContainsString('<option value="yearly" selected', $html);
        $this->assertStringContainsString('<b data-plan-price-value>R$ 1.017,77/ano</b>', $html);
    }

    public function test_script_atualiza_os_precos_sem_recarregar(): void
    {
        $js = (string) file_get_contents(public_path('assets/js/ui.js'));
        $this->assertStringContainsString('[data-plan-cycle]', $js);
        $this->assertStringContainsString('o.dataset.anual', $js);
        $this->assertStringContainsString('o.dataset.mensal', $js);
        // CSP: nada de script inline na página
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/', $this->get('/cadastro')->getContent());
    }

    public function test_cadastro_grava_o_preco_da_modalidade_com_e_sem_ia(): void
    {
        $this->precosDoPainel();
        $casos = [
            ['a@t.local', 'profissional', 'monthly', 7345],
            ['b@t.local', 'profissional', 'yearly', 73111],
            ['c@t.local', 'profissional|ia', 'monthly', 10123],
            ['d@t.local', 'profissional|ia', 'yearly', 101777],
        ];
        foreach ($casos as [$email, $plan, $cycle, $cents]) {
            $this->cadastrar($email, $plan, $cycle)->assertRedirect();
            auth()->logout();
            $sub = Subscription::query()->whereHas('account', fn ($q) => $q->where('email', $email))->sole();
            $this->assertSame($cycle, $sub->cycle, $email);
            $this->assertSame($cents, $sub->price_cents, $email);
        }
    }

    public function test_valor_e_modalidade_enviados_ao_asaas_correspondem_a_escolha(): void
    {
        $this->precosDoPainel();
        config(['services.asaas.mode' => 'asaas', 'services.asaas.api_key' => 'chave', 'services.asaas.sandbox' => true]);
        Http::fake([
            'api-sandbox.asaas.com/v3/customers?*' => Http::response(['data' => []]),
            'api-sandbox.asaas.com/v3/customers' => Http::response(['id' => 'cus_1']),
            'api-sandbox.asaas.com/v3/subscriptions' => Http::response(['id' => 'sub_1']),
            'api-sandbox.asaas.com/v3/subscriptions/sub_1' => Http::response(['id' => 'sub_1']),
        ]);
        [$a, $u] = $this->makeClient('profissional');
        $a->update(['document' => '11222333000181']);

        // anual com IA → YEARLY, R$ 1.017,77
        $this->actingAs($u)->post('/app/assinatura', ['plan' => 'profissional', 'cycle' => 'yearly', 'ia' => '1'])->assertRedirect()->assertSessionHas('ok');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api-sandbox.asaas.com/v3/subscriptions' && $r['cycle'] === 'YEARLY' && (float) $r['value'] === 1017.77);

        // troca para mensal sem IA (com autorização) → MONTHLY, R$ 73,45
        $this->actingAs($u)->post('/app/assinatura', ['plan' => 'profissional', 'cycle' => 'monthly', 'consent' => '1'])->assertRedirect()->assertSessionHas('ok');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions/sub_1') && $r['cycle'] === 'MONTHLY' && (float) $r['value'] === 73.45);

        // troca para anual sem IA → YEARLY, R$ 731,11
        $this->actingAs($u)->post('/app/assinatura', ['plan' => 'profissional', 'cycle' => 'yearly', 'consent' => '1'])->assertRedirect()->assertSessionHas('ok');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions/sub_1') && $r['cycle'] === 'YEARLY' && (float) $r['value'] === 731.11);

        $sub = Subscription::query()->sole();
        $this->assertSame(['yearly', 73111], [$sub->cycle, $sub->price_cents]);
    }

    public function test_trava_impede_envio_de_valor_que_nao_corresponde_a_modalidade(): void
    {
        $plan = $this->precosDoPainel();
        [$a] = $this->makeClient('profissional');
        $sub = $a->subscription;
        $billing = app(BillingService::class);

        // valor mensal com modalidade anual (o defeito relatado) → bloqueado
        $sub->fill(['plan_id' => $plan->id, 'cycle' => 'yearly', 'price_cents' => 7345]);
        try {
            $billing->assertChargeMatches($sub, $plan, 'yearly', false);
            $this->fail('deveria bloquear');
        } catch (BusinessRule $e) {
            $this->assertStringContainsString('Nada foi enviado ao Asaas', $e->getMessage());
        }
        // preço sem IA com opção com IA → bloqueado
        $sub->fill(['cycle' => 'monthly', 'price_cents' => 7345]);
        $this->expectException(BusinessRule::class);
        try {
            $billing->assertChargeMatches($sub, $plan, 'monthly', true);
        } finally {
            // valores corretos passam
            $sub->fill(['cycle' => 'yearly', 'price_cents' => 101777]);
            $billing->assertChargeMatches($sub, $plan, 'yearly', true);
            $sub->fill(['cycle' => 'monthly', 'price_cents' => 7345]);
            $billing->assertChargeMatches($sub, $plan, 'monthly', false);
        }
    }
}
