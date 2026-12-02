<?php

namespace Tests\Unit;

use App\Services\Assistant\MessageInterpreter;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** 1.1.11 — período personalizado nas perguntas ("de 01/11 a 15/11", "últimos 15 dias"…) e relatório pelo nome do mês. */
class PeriodoPersonalizadoTest extends TestCase
{
    private function i(string $text, string $today = '2026-12-02'): array
    {
        return (new MessageInterpreter)->interpret($text, CarbonImmutable::parse($today));
    }

    public function test_periodos_personalizados_viram_consulta_e_nao_lancamento(): void
    {
        $cases = [
            'quanto gastei de 01/11 a 15/11?' => ['2026-11-01', '2026-11-15'],
            'quanto gastei entre 10/11 e 20/11' => ['2026-11-10', '2026-11-20'],
            'gastos dos últimos 15 dias' => ['2026-11-18', '2026-12-02'],
            'quanto gastei nas últimas duas semanas?' => ['2026-11-19', '2026-12-02'],
            'despesas desde 20/11' => ['2026-11-20', '2026-12-02'],
            'quanto gastei de combustível de 01/11 até hoje?' => ['2026-11-01', '2026-12-02'],
        ];
        foreach ($cases as $text => [$from, $to]) {
            $r = $this->i($text);
            $this->assertSame('consulta_gastos', $r['intent'], $text);
            $this->assertSame([$from, $to], [$r['period']['from'], $r['period']['to']], $text);
            $this->assertNull($r['amount_cents'], $text);
        }
        $this->assertSame('Combustível', $this->i('quanto gastei de combustível de 01/11 até hoje?')['category']);
        // virada de ano e datas futuras sem ano
        $r = $this->i('quanto gastei de 20/12 a 10/01?', '2027-01-15');
        $this->assertSame(['2026-12-20', '2027-01-10'], [$r['period']['from'], $r['period']['to']]);
        $this->assertNull((new MessageInterpreter)->customPeriod('de 31/02 a 05/03', CarbonImmutable::parse('2026-12-02')));
    }

    public function test_lancamentos_continuam_iguais(): void
    {
        $this->assertSame([5000, 'despesa'], [$this->i('paguei 50 de luz dia 01/11')['amount_cents'], $this->i('paguei 50 de luz dia 01/11')['intent']]);
        $this->assertSame(10000, $this->i('100 almoço')['amount_cents']);
        $this->assertSame('despesa', $this->i('100 almoço')['intent']);
    }

    public function test_economia_com_periodo_e_relatorio_por_mes(): void
    {
        $this->assertNull($this->i('onde posso economizar?')['period']);
        $this->assertSame('hoje', $this->i('onde economizar hoje?')['period']['label']);
        $this->assertSame('nesta semana', $this->i('onde posso economizar esta semana?')['period']['label']);
        $this->assertSame('2026-11-30', $this->i('sugestões de economia de 01/11 a 30/11')['period']['to']);
        $this->assertSame('economia', $this->i('e uma estimativa de economia?')['intent']);
        $r = $this->i('relatório de novembro');
        $this->assertSame(['mensal', '2026-11', false], [$r['report_kind'], $r['report_month'], $r['report_current']]);
        $this->assertTrue($this->i('relatório de dezembro')['report_current']);
        $this->assertTrue($this->i('relatório do mês')['report_current']);
        $this->assertFalse($this->i('relatório do mês passado')['report_current']);
        $this->assertFalse($this->i('relatório mensal')['report_current']);
        $this->assertSame('semanal', $this->i('relatório')['report_kind']);
    }
}
