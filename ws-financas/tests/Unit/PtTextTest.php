<?php

namespace Tests\Unit;

use App\Services\Assistant\MessageInterpreter;
use App\Services\Assistant\PtText;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** 1.1.10 — leitura de português sem IA: valores por extenso, erros de digitação, abreviações e forma de pagamento. */
class PtTextTest extends TestCase
{
    public function test_valores_por_extenso(): void
    {
        $this->assertSame(120, PtText::value('cento e vinte'));
        $this->assertSame(2500, PtText::value('dois mil e quinhentos'));
        $this->assertSame(1_000_000, PtText::value('um milhão'));
        $this->assertSame(350, PtText::value('trezentos e cinquenta'));
        $this->assertSame([39, 90], PtText::parse('trinta e nove e noventa'));
        $this->assertNull(PtText::value('cento e vinte banana'));
    }

    public function test_prepare_converte_so_quando_parece_valor(): void
    {
        $p = PtText::prepare('Hoje abasteci meu carro e paguei cento e vinte reais no Pix.');
        $this->assertStringContainsString('120 reais', $p['text']);
        $this->assertTrue($p['words_amount']);
        $this->assertSame('Pix', $p['method']);
        $this->assertStringNotContainsString('Pix', $p['text']);

        // "um cliente", "dois cafés": não é valor
        $this->assertStringContainsString('dois cafés', PtText::prepare('comprei dois cafés por 12')['text']);
        // "5 mil": o "mil" pertence ao algarismo
        $this->assertStringContainsString('5 mil', PtText::prepare('gastei 5 mil no conserto')['text']);
        $this->assertStringContainsString('25,50 reais', PtText::prepare('vinte e cinco reais e cinquenta centavos de lanche')['text']);
    }

    public function test_erros_de_digitacao_abreviacoes_e_formas_de_pagamento(): void
    {
        $this->assertStringContainsString('paguei 120 reais hoje', PtText::prepare('pguei 120 conto hj')['text']);
        $this->assertStringContainsString('recebi 50 reais', PtText::prepare('resebi 50 pila')['text']);
        $this->assertSame('Cartão de crédito', PtText::prepare('mercado 80 no cartão de crédito')['method']);
        $this->assertSame('Cartão de débito', PtText::prepare('farmácia 30 no débito')['method']);
        $this->assertSame('Dinheiro', PtText::prepare('feira 40 em dinheiro')['method']);
        $this->assertSame('Boleto', PtText::prepare('internet 99 no boleto')['method']);
    }

    public function test_interpretador_distingue_gasto_novo_de_pagamento_de_conta(): void
    {
        $today = CarbonImmutable::parse('2026-12-01');
        $r = (new MessageInterpreter)->interpret('Hoje abasteci meu carro e paguei cento e vinte reais no Pix. Registre esse gasto.', $today);
        $this->assertSame('despesa', $r['intent']);
        $this->assertSame(12000, $r['amount_cents']);
        $this->assertTrue($r['new_expense']);
        $this->assertSame('Pix', $r['payment_method']);
        $this->assertSame('baixa', $r['confidence'], 'valor por extenso em frase longa: a IA confere');

        $simples = (new MessageInterpreter)->interpret('100 almoço', $today);
        $this->assertSame('despesa', $simples['intent']);
        $this->assertNotSame('baixa', $simples['confidence'], 'comando simples fica só nas regras');
    }
}
