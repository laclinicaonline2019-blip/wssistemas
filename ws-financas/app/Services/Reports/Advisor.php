<?php

namespace App\Services\Reports;

use App\Core\Support\Money;
use App\Core\Support\Months;
use App\Models\Budget;
use App\Models\Company;
use App\Models\Entry;
use App\Services\Assistant\AiInterpreter;
use App\Services\CategoryGuesser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Consultor financeiro (1.1.9) — "onde posso economizar?", "maiores gastos", "compare os últimos 3 meses",
 * "como melhorar a saúde financeira?". Para UMA entidade (CPF ou CNPJ), só com os dados autorizados.
 *
 * Os NÚMEROS são sempre calculados aqui (banco de dados). A IA, quando o plano tem IA, só escreve o texto da orientação
 * a partir de um resumo agregado (totais por categoria e por mês — sem descrições, nomes, documentos ou telefones);
 * texto com número que não esteja no resumo é descartado e vale a orientação por regras.
 */
class Advisor
{
    private const FLEXIBLE = ['Delivery e lanches', 'Refeições', 'Lazer', 'Assinaturas', 'Compras', 'Combustível', 'Marketing', 'Transporte', 'Alimentação'];

    public function __construct(private readonly PeriodReport $reports, private readonly AiInterpreter $ai) {}

    /** Totais por mês (receitas, despesas e por categoria) dos últimos N meses COMPLETOS + o mês atual até hoje. */
    public function months(Company $company, int $n, CarbonImmutable $today): array
    {
        $first = $today->startOfMonth()->subMonthsNoOverflow($n);
        $rows = Entry::query()->where('company_id', $company->id)->whereBetween('competence', [$first->format('Y-m'), $today->format('Y-m')])
            ->get(['type', 'amount_cents', 'category', 'competence']);
        $out = [];
        for ($i = $n; $i >= 0; $i--) {
            $ym = $today->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m');
            $m = $rows->where('competence', $ym);
            $exp = $m->where('type', 'despesa');
            $out[$ym] = ['mes' => $ym, 'rotulo' => Months::label($ym), 'parcial' => $i === 0, 'receitas' => (int) $m->where('type', 'receita')->sum('amount_cents'),
                'despesas' => (int) $exp->sum('amount_cents'), 'categorias' => $exp->groupBy(fn ($e) => $e->category ?: 'Outros')->map(fn ($g) => (int) $g->sum('amount_cents'))->sortDesc()->all()];
        }

        return $out;
    }

    /**
     * Dados agregados da entidade para a conversa com a IA (1.1.10) — só totais calculados pelo sistema, em reais formatados:
     * sem descrições de lançamentos, nomes, documentos ou telefones (minimização LGPD).
     */
    public function facts(Company $company, CarbonImmutable $today): array
    {
        $months = $this->months($company, 3, $today);
        $cur = $today->format('Y-m');
        $out = ['tipo_entidade' => $company->isPerson() ? 'pessoa física' : 'empresa', 'hoje' => $today->format('d/m/Y'), 'meses' => []];
        foreach ($months as $m) {
            $out['meses'][] = ['mes' => $m['rotulo'].($m['parcial'] ? ' (até hoje)' : ''), 'receitas' => Money::brl($m['receitas']), 'despesas' => Money::brl($m['despesas']),
                'saldo' => Money::brl($m['receitas'] - $m['despesas']),
                'categorias' => collect($m['categorias'])->take(8)->map(fn ($v, $c) => ['categoria' => $c, 'valor' => Money::brl($v)])->values()->all()];
        }
        $open = Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->where('paid', false);
        $out['contas_vencidas'] = Money::brl((int) (clone $open)->where('due_date', '<', $today->toDateString())->sum('amount_cents'));
        $out['contas_a_vencer_no_mes'] = Money::brl((int) (clone $open)->whereBetween('due_date', [$today->toDateString(), $today->endOfMonth()->toDateString()])->sum('amount_cents'));
        $out['metas'] = Budget::query()->where('company_id', $company->id)->get()->map(fn ($b) => ['periodo' => $b->period === 'mes' ? 'mensal' : 'semanal',
            'categoria' => $b->category ?: 'total', 'meta' => Money::brl($b->amount_cents)])->all();
        $prevMonth = $today->startOfMonth()->subMonthNoOverflow();
        $rec = $this->reports->facts($company, 'mensal', $prevMonth, $prevMonth->endOfMonth()->startOfDay())['recorrentes'];
        $out['gastos_recorrentes_por_mes'] = $rec ? Money::brl(array_sum(array_column($rec, 'valor'))) : Money::brl(0);
        unset($cur);

        return $out;
    }

    /** "Compare minhas despesas dos últimos N meses". */
    public function compare(Company $company, int $n, CarbonImmutable $today, ?string $accountId = null, bool $useAi = false): string
    {
        $months = array_values(array_filter($this->months($company, $n, $today), fn ($m) => ! $m['parcial']));
        $lines = ['📊 *Comparação dos últimos '.$n.' meses — '.$company->name.'*', ''];
        $prev = null;
        foreach ($months as $m) {
            $var = $prev !== null && $prev > 0 ? ' ('.self::signed(($m['despesas'] - $prev) * 100 / $prev).')' : '';
            $lines[] = '• '.ucfirst($m['rotulo']).': despesas '.Money::brl($m['despesas']).$var.' · receitas '.Money::brl($m['receitas']).' · saldo '.Money::brl($m['receitas'] - $m['despesas']);
            $prev = $m['despesas'];
        }
        $firstM = $months[0] ?? null;
        $lastM = end($months) ?: null;
        $facts = [];
        if ($firstM && $lastM && $firstM !== $lastM) {
            $cats = collect(array_keys($firstM['categorias'] + $lastM['categorias']))
                ->map(fn ($c) => ['categoria' => $c, 'de' => $firstM['categorias'][$c] ?? 0, 'para' => $lastM['categorias'][$c] ?? 0])
                ->map(fn ($c) => $c + ['dif' => $c['para'] - $c['de']])->sortByDesc(fn ($c) => abs($c['dif']))->take(4)->values();
            if ($cats->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '*O que mais mudou* ('.$firstM['rotulo'].' → '.$lastM['rotulo'].')';
                foreach ($cats as $c) {
                    if ($c['dif'] !== 0) {
                        $lines[] = CategoryGuesser::emoji($c['categoria']).' '.$c['categoria'].': '.Money::brl($c['de']).' → '.Money::brl($c['para']).' ('.($c['dif'] > 0 ? '+' : '−').Money::brl(abs($c['dif'])).')';
                    }
                }
            }
            $avg = (int) round(array_sum(array_column($months, 'despesas')) / max(1, count($months)));
            $lines[] = '';
            $lines[] = 'Média mensal de despesas: '.Money::brl($avg).'.';
            $facts = ['meses' => array_map(fn ($m) => ['mes' => $m['rotulo'], 'despesas' => Money::brl($m['despesas']), 'receitas' => Money::brl($m['receitas'])], $months),
                'maiores_variacoes' => $cats->map(fn ($c) => ['categoria' => $c['categoria'], 'de' => Money::brl($c['de']), 'para' => Money::brl($c['para'])])->all(), 'media' => Money::brl($avg)];
        }
        if (array_sum(array_column($months, 'despesas')) === 0) {
            return '📭 Ainda não há despesas registradas nos últimos '.$n.' meses em '.$company->name.'. Lance pelo WhatsApp (ex.: "100 almoço") para acompanhar.';
        }
        $text = implode("\n", $lines);

        return $text.$this->aiNote($useAi, $accountId, 'comparação de despesas mês a mês', $facts);
    }

    /** "Quais são meus maiores gastos?" (período pedido; padrão: este mês). */
    public function biggest(Company $company, array $period, ?string $accountId = null, bool $useAi = false): string
    {
        $rows = Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->whereBetween('due_date', [$period['from'], $period['to']])->get(['description', 'amount_cents', 'category', 'due_date']);
        if ($rows->isEmpty()) {
            return '📭 Nenhuma despesa '.$period['label'].' em '.$company->name.'.';
        }
        $total = (int) $rows->sum('amount_cents');
        $cats = $rows->groupBy(fn ($e) => $e->category ?: 'Outros')->map(fn ($g) => (int) $g->sum('amount_cents'))->sortDesc()->take(5);
        $lines = ['🔝 *Maiores gastos '.$period['label'].' — '.$company->name.'*', 'Total de despesas: '.Money::brl($total), '', '*Por categoria*'];
        foreach ($cats as $c => $v) {
            $lines[] = CategoryGuesser::emoji($c).' '.$c.': '.Money::brl($v).' ('.self::pct($v * 100 / $total).')';
        }
        $lines[] = '';
        $lines[] = '*Maiores lançamentos*';
        foreach ($rows->sortByDesc('amount_cents')->take(5) as $e) {
            $lines[] = '• '.$e->due_date->format('d/m').' '.$e->description.' — '.Money::brl($e->amount_cents);
        }
        $facts = ['total' => Money::brl($total), 'categorias' => $cats->map(fn ($v, $c) => ['categoria' => $c, 'valor' => Money::brl($v), 'participacao' => self::pct($v * 100 / $total)])->values()->all()];

        return implode("\n", $lines).$this->aiNote($useAi, $accountId, 'onde estão os maiores gastos e o que dá para fazer', $facts);
    }

    /** "Onde posso economizar?" / "Como reduzir despesas?" / "Como melhorar a saúde financeira?" */
    public function savings(Company $company, CarbonImmutable $today, ?string $accountId = null, bool $useAi = false): string
    {
        $months = array_values(array_filter($this->months($company, 3, $today), fn ($m) => ! $m['parcial']));
        $count = max(1, count(array_filter($months, fn ($m) => $m['despesas'] > 0 || $m['receitas'] > 0)));
        $sumCats = [];
        foreach ($months as $m) {
            foreach ($m['categorias'] as $c => $v) {
                $sumCats[$c] = ($sumCats[$c] ?? 0) + $v;
            }
        }
        $avgCats = collect($sumCats)->map(fn ($v) => (int) round($v / $count))->sortDesc();
        $avgExp = (int) round(array_sum(array_column($months, 'despesas')) / $count);
        $avgInc = (int) round(array_sum(array_column($months, 'receitas')) / $count);
        if ($avgExp === 0) {
            return '📭 Ainda não há despesas suficientes em '.$company->name.' para sugerir economia. Lance seus gastos pelo WhatsApp por algumas semanas (ex.: "100 almoço") e pergunte de novo.';
        }
        $lines = ['💡 *Onde economizar — '.$company->name.'*', 'Base: média dos últimos '.$count.' mês(es) completos.', '',
            '💵 Receitas médias: '.Money::brl($avgInc), '💸 Despesas médias: '.Money::brl($avgExp), '💰 Sobra média: '.Money::brl($avgInc - $avgExp)];
        if ($avgInc > 0) {
            $lines[] = '📈 Comprometimento da renda: '.self::pct($avgExp * 100 / $avgInc).($avgExp > $avgInc ? ' — as despesas passam das receitas.' : '');
        }
        $tips = [];
        $flex = $avgCats->filter(fn ($v, $c) => in_array($c, self::FLEXIBLE, true) && $v >= 5000)->take(3);
        foreach ($flex as $c => $v) {
            $tips[] = '✂️ '.$c.': média de '.Money::brl($v).'/mês. Reduzir 20% libera cerca de '.Money::brl((int) round($v * 0.2)).'/mês (estimativa).';
        }
        $recurring = $this->reports->facts($company, 'mensal', $today->startOfMonth()->subMonthNoOverflow(), $today->startOfMonth()->subMonthNoOverflow()->endOfMonth()->startOfDay())['recorrentes'];
        if ($recurring) {
            $tips[] = '🔁 Gastos que se repetem todo mês somam cerca de '.Money::brl(array_sum(array_column($recurring, 'valor'))).' ('.implode(', ', array_slice(array_column($recurring, 'descricao'), 0, 3)).'): revise os que não usa.';
        }
        $top = $avgCats->keys()->first();
        if ($top && $avgCats[$top] * 100 / $avgExp >= 35) {
            $tips[] = '🥇 '.$top.' concentra '.self::pct($avgCats[$top] * 100 / $avgExp).' das despesas: é onde um ajuste tem mais efeito.';
        }
        $overdue = (int) Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->where('paid', false)->where('due_date', '<', $today->toDateString())->sum('amount_cents');
        if ($overdue > 0) {
            $tips[] = '⏰ Há '.Money::brl($overdue).' em contas vencidas: priorize para evitar multa e juros.';
        }
        if (! Budget::query()->where('company_id', $company->id)->exists()) {
            $tips[] = '🎯 Defina uma meta mensal de gastos (por exemplo, '.Money::brl((int) round($avgExp * 0.9 / 100) * 100).', 10% abaixo da média) para receber alertas ao lançar.';
        }
        if (! $tips) {
            $tips[] = '✅ Gastos sem grandes concentrações. Continue lançando para acompanhar a evolução.';
        }
        $lines[] = '';
        $lines[] = '*Sugestões*';
        array_push($lines, ...$tips);
        $facts = ['receitas_medias' => Money::brl($avgInc), 'despesas_medias' => Money::brl($avgExp), 'sobra_media' => Money::brl($avgInc - $avgExp),
            'categorias_media_mensal' => $avgCats->take(8)->map(fn ($v, $c) => ['categoria' => $c, 'valor' => Money::brl($v)])->values()->all(),
            'contas_vencidas' => Money::brl($overdue), 'tem_meta' => Budget::query()->where('company_id', $company->id)->exists(),
            'gastos_recorrentes_total' => $recurring ? Money::brl(array_sum(array_column($recurring, 'valor'))) : null];   // sem descrições (minimização de dados)

        return implode("\n", $lines).$this->aiNote($useAi, $accountId, 'como economizar e melhorar a saúde financeira de '.($company->isPerson() ? 'uma pessoa física' : 'uma empresa'), $facts);
    }

    /**
     * Parágrafo de orientação escrito pela IA (só quando o plano tem IA). Recebe apenas o resumo agregado; qualquer número
     * que não esteja no resumo invalida o texto (fica só a resposta por regras).
     */
    private function aiNote(bool $useAi, ?string $accountId, string $topic, array $facts): string
    {
        if (! $useAi || ! $facts || ! $this->ai->available()) {
            return '';
        }
        $json = json_encode($facts, JSON_UNESCAPED_UNICODE);
        $system = 'Você é um consultor financeiro brasileiro. Escreva em português do Brasil, de forma objetiva e acolhedora, no máximo 90 palavras, '
            .'sem títulos e sem markdown. Use SOMENTE os números do resumo (não calcule nem invente valores, percentuais ou prazos) e não prometa economia garantida.';
        $r = $this->ai->compose((string) $accountId, $system, 'Tema: '.$topic.".\nResumo calculado pelo sistema (JSON):\n".$json."\n\nDê de 2 a 3 recomendações práticas.", 'orientar', 700);
        if (! $r || trim($r['text']) === '') {
            return '';
        }
        if (! self::numbersAllowed($r['text'], $json)) {
            return '';   // número que não veio do sistema: descarta
        }

        return "\n\n🤖 *Orientação*\n".trim(strip_tags($r['text']));
    }

    /** Todo número do texto da IA precisa existir nos dados do sistema (ou na pergunta do cliente); 1 a 12 são livres (meses, itens). */
    public static function numbersAllowed(string $text, string ...$sources): bool
    {
        $allowed = PeriodReport::numbers(implode(' ', $sources));
        foreach (PeriodReport::numbers($text) as $n) {
            if (! in_array($n, $allowed, true) && ! (ctype_digit($n) && (int) $n >= 1 && (int) $n <= 12)) {
                return false;
            }
        }

        return true;
    }

    private static function pct(float $v): string
    {
        return str_replace('.', ',', (string) round($v, $v < 10 ? 1 : 0)).'%';
    }

    private static function signed(float $v): string
    {
        return ($v >= 0 ? '+' : '−').self::pct(abs($v));
    }
}
