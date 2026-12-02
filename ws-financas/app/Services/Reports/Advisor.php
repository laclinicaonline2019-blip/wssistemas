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
    public function facts(Company $company, CarbonImmutable $today, ?array $period = null): array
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
        // 1.1.11: estimativas de economia (preliminares quando o histórico é curto), calculadas pelo sistema
        $out['economia'] = $this->savingsFacts($this->savingsAnalysis($company, $today, $period));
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

    /**
     * Base da análise de economia (1.1.11) — números SEMPRE do banco (lançamentos efetivos; pendentes de aprovação não entram):
     *  - período pedido (hoje, semana, mês, "de 01/11 a 15/11"…) → os lançamentos desse período;
     *  - sem período e com meses completos lançados → média mensal desses meses (como na 1.1.9);
     *  - sem período e sem nenhum mês completo (cliente começando) → análise PRELIMINAR do mês em andamento, desde a 1ª despesa.
     */
    public function savingsAnalysis(Company $company, CarbonImmutable $today, ?array $period = null): array
    {
        $firstDate = Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->where('due_date', '<=', $today->toDateString())->min('due_date');
        $first = $firstDate ? CarbonImmutable::parse($firstDate)->startOfDay() : null;
        $historyDays = $first ? (int) round($first->diffInDays($today)) + 1 : 0;
        $complete = array_values(array_filter($this->months($company, 3, $today), fn ($m) => ! $m['parcial']));
        $withData = array_values(array_filter($complete, fn ($m) => $m['despesas'] > 0 || $m['receitas'] > 0));

        $a = ['mode' => 'periodo', 'label' => '', 'months' => 0, 'count' => null, 'total' => 0, 'income' => 0, 'cats' => [], 'qtd' => [],
            'history_days' => $historyDays, 'complete_months' => count($withData), 'projection' => null, 'month' => null];
        if ($period === null && $withData) {
            $n = count($withData);
            $sum = [];
            foreach ($complete as $m) {
                foreach ($m['categorias'] as $c => $v) {
                    $sum[$c] = ($sum[$c] ?? 0) + $v;
                }
            }
            $a['mode'] = 'historico';
            $a['months'] = $n;
            $a['label'] = 'média dos últimos '.$n.' mês(es) completos';
            $a['total'] = (int) round(array_sum(array_column($complete, 'despesas')) / $n);
            $a['income'] = (int) round(array_sum(array_column($complete, 'receitas')) / $n);
            $a['cats'] = collect($sum)->map(fn ($v) => (int) round($v / $n))->sortDesc()->all();
        } else {
            if ($period === null) {
                $a['mode'] = 'preliminar';
                $period = ['from' => $today->startOfMonth()->toDateString(), 'to' => $today->endOfMonth()->toDateString(), 'label' => 'neste mês ('.Months::label($today->format('Y-m')).')', 'month' => $today->format('Y-m')];
            }
            $rows = Entry::query()->where('company_id', $company->id)->whereBetween('due_date', [$period['from'], $period['to']])->get(['type', 'amount_cents', 'category', 'due_date']);
            $exp = $rows->where('type', 'despesa');
            $a['label'] = $period['label'];
            $a['month'] = $period['month'] ?? null;
            $a['count'] = $exp->count();
            $a['total'] = (int) $exp->sum('amount_cents');
            $a['income'] = (int) $rows->where('type', 'receita')->sum('amount_cents');
            $groups = $exp->groupBy(fn ($e) => $e->category ?: 'Outros');
            $a['cats'] = $groups->map(fn ($g) => (int) $g->sum('amount_cents'))->sortDesc()->all();
            $a['qtd'] = $groups->map(fn ($g) => $g->count())->all();
            // projeção do mês em andamento: só com pelo menos 7 dias de lançamentos (antes disso não é confiável)
            if ($a['month'] === $today->format('Y-m') && $first) {
                $start = $first->gt($today->startOfMonth()) ? $first : $today->startOfMonth();
                $days = (int) round($start->diffInDays($today)) + 1;
                $done = (int) $exp->filter(fn ($e) => $e->due_date->lte($today))->sum('amount_cents');
                $later = (int) $exp->filter(fn ($e) => $e->due_date->gt($today))->sum('amount_cents');
                $a['projection'] = $days >= 7 && $done > 0
                    ? ['ok' => true, 'days' => $days, 'per_day' => (int) round($done / $days), 'month_days' => $today->daysInMonth, 'value' => (int) round($done / $days) * $today->daysInMonth, 'scheduled' => $later]
                    : ['ok' => false, 'days' => $days];
            }
        }
        // sugestões de redução: categorias em que costuma haver espaço (20%); sem elas, a maior categoria (10%)
        $total = max(1, $a['total']);
        $cuts = [];
        foreach ($a['cats'] as $c => $v) {
            if (in_array($c, self::FLEXIBLE, true) && $v >= 2000 && count($cuts) < 3) {
                $cuts[] = ['categoria' => $c, 'valor' => $v, 'taxa' => 20, 'economia' => (int) round($v * 0.2)];
            }
        }
        $top = array_key_first($a['cats']);
        if (! $cuts && $top !== null && $a['cats'][$top] * 100 / $total >= 25) {
            $cuts[] = ['categoria' => $top, 'valor' => $a['cats'][$top], 'taxa' => 10, 'economia' => (int) round($a['cats'][$top] * 0.1)];
        }
        $a['cuts'] = $cuts;
        $a['saving'] = array_sum(array_column($cuts, 'economia'));
        $a['overdue'] = (int) Entry::query()->where('company_id', $company->id)->where('type', 'despesa')->where('paid', false)->where('due_date', '<', $today->toDateString())->sum('amount_cents');
        $a['has_goal'] = Budget::query()->where('company_id', $company->id)->exists();
        $prev = $today->startOfMonth()->subMonthNoOverflow();
        $a['recurring'] = $this->reports->facts($company, 'mensal', $prev, $prev->endOfMonth()->startOfDay())['recorrentes'];

        return $a;
    }

    /** Resumo agregado da análise de economia para a IA (só totais, percentuais e categorias — sem descrições). */
    public function savingsFacts(array $a): array
    {
        $total = max(1, $a['total']);
        $proj = $a['projection'];

        return [
            'analise' => match ($a['mode']) {
                'historico' => 'média mensal dos meses completos', 'preliminar' => 'preliminar (histórico curto, mês em andamento)', default => 'período pedido'
            },
            'periodo' => $a['label'], 'despesas' => Money::brl($a['total']), 'receitas' => Money::brl($a['income']), 'saldo' => Money::brl($a['income'] - $a['total']),
            'quantidade_de_despesas' => $a['count'],
            // 1.1.12: contagens separadas e explícitas — a IA confundia "10 lançamentos" com "10 categorias"
            'quantidade_de_lancamentos_de_despesa' => $a['count'],
            'quantidade_de_categorias' => count($a['cats']),
            'categorias' => collect($a['cats'])->take(8)->map(fn ($v, $c) => ['categoria' => $c, 'valor' => Money::brl($v), 'participacao' => self::pct($v * 100 / $total)])->values()->all(),
            'reducoes_sugeridas' => array_map(fn ($c) => ['categoria' => $c['categoria'], 'reducao' => $c['taxa'].'%', 'economia' => Money::brl($c['economia']),
                'percentual_das_despesas' => self::pct($c['economia'] * 100 / $total)], $a['cuts']),
            'economia_estimada_total' => Money::brl($a['saving']), 'economia_estimada_percentual' => self::pct($a['saving'] * 100 / $total),
            'projecao_do_mes' => $proj === null ? null : ($proj['ok'] ? Money::brl($proj['value']) : 'insuficiente: menos de 7 dias de lançamentos'),
            'comparacao_entre_meses' => $a['complete_months'] >= 2 ? 'disponível' : 'insuficiente: menos de 2 meses completos',
            'contas_vencidas' => Money::brl($a['overdue']), 'tem_meta' => $a['has_goal'],
            'gastos_recorrentes_total' => $a['recurring'] ? Money::brl(array_sum(array_column($a['recurring'], 'valor'))) : null,
        ];
    }

    /**
     * "Onde posso economizar?" / "Como reduzir despesas?" / "Como melhorar a saúde financeira?"
     * 1.1.11: análise desde a PRIMEIRA despesa (preliminar), no período pedido, com estimativas em R$ e % calculadas aqui.
     */
    public function savings(Company $company, CarbonImmutable $today, ?string $accountId = null, bool $useAi = false, ?array $period = null): string
    {
        $a = $this->savingsAnalysis($company, $today, $period);
        if ($a['total'] === 0) {
            if ($period) {
                $none = '📭 Nenhuma despesa registrada '.$period['label'].' em '.$company->name.'.';
                // período vazio, mas há outros lançamentos: avisa e orienta com o que existe (sem impedir a orientação)
                $general = $this->savingsAnalysis($company, $today);

                return $general['total'] > 0 ? $none."\nAbaixo, a análise com os lançamentos disponíveis.\n\n".$this->savings($company, $today, $accountId, $useAi)
                    : $none.' Para outro período, mande por exemplo: onde posso economizar este mês?';
            }

            return '📭 Ainda não há despesas lançadas em '.$company->name.' neste mês. Assim que você lançar o primeiro gasto (ex.: "100 almoço"), já mostro uma análise preliminar.';
        }
        $hist = $a['mode'] === 'historico';
        $unit = $hist ? '/mês' : '';
        $total = $a['total'];
        $lines = ['💡 *Onde economizar — '.$company->name.'*'];
        if ($hist) {
            array_push($lines, 'Base: '.$a['label'].'.', '', '💵 Receitas médias: '.Money::brl($a['income']), '💸 Despesas médias: '.Money::brl($total), '💰 Sobra média: '.Money::brl($a['income'] - $total));
        } else {
            array_push($lines, ($a['mode'] === 'preliminar' ? '🔎 Análise preliminar — ' : '📅 Período: ').$a['label'].' · '.$a['count'].' despesa'.($a['count'] > 1 ? 's' : '').' lançada'.($a['count'] > 1 ? 's' : ''), '',
                '💸 Despesas: '.Money::brl($total), '💵 Receitas: '.Money::brl($a['income']), '💰 Saldo: '.Money::brl($a['income'] - $total));
        }
        if ($a['income'] > 0) {
            $lines[] = '📈 Comprometimento da renda: '.self::pct($total * 100 / $a['income']).($total > $a['income'] ? ' — as despesas passam das receitas.' : '');
        }
        $lines[] = '';
        $lines[] = '*Gastos por categoria*';
        foreach (array_slice($a['cats'], 0, 6, true) as $c => $v) {
            $q = $a['qtd'][$c] ?? null;
            $lines[] = CategoryGuesser::emoji($c).' '.$c.': '.Money::brl($v).$unit.' ('.self::pct($v * 100 / $total).')'.($q ? ' · '.$q.' lançamento'.($q > 1 ? 's' : '') : '');
        }

        $tips = [];
        foreach ($a['cuts'] as $c) {
            $tips[] = $hist
                ? '✂️ '.$c['categoria'].': média de '.Money::brl($c['valor']).'/mês. Reduzir '.$c['taxa'].'% libera cerca de '.Money::brl($c['economia']).'/mês ('.self::pct($c['economia'] * 100 / $total).' das despesas, estimativa).'
                : '✂️ '.$c['categoria'].': '.Money::brl($c['valor']).'. Reduzir '.$c['taxa'].'% economizaria cerca de '.Money::brl($c['economia']).' ('.self::pct($c['economia'] * 100 / $total).' das despesas do período, estimativa).';
        }
        if ($a['recurring']) {
            $tips[] = '🔁 Gastos que se repetem todo mês somam cerca de '.Money::brl(array_sum(array_column($a['recurring'], 'valor'))).' ('.implode(', ', array_slice(array_column($a['recurring'], 'descricao'), 0, 3)).'): revise os que não usa.';
        }
        $top = array_key_first($a['cats']);
        if ($top !== null && count($a['cats']) > 1 && $a['cats'][$top] * 100 / $total >= 35) {
            $tips[] = '🥇 '.$top.' concentra '.self::pct($a['cats'][$top] * 100 / $total).' das despesas: é onde um ajuste tem mais efeito.';
        }
        if ($a['overdue'] > 0) {
            $tips[] = '⏰ Há '.Money::brl($a['overdue']).' em contas vencidas: priorize para evitar multa e juros.';
        }
        if (! $a['has_goal']) {
            $base = $hist ? $total : (($a['projection']['ok'] ?? false) ? $a['projection']['value'] : null);
            $tips[] = $base
                ? '🎯 Defina uma meta mensal de gastos (por exemplo, '.Money::brl((int) round($base * 0.9 / 100) * 100).', 10% abaixo '.($hist ? 'da média' : 'da projeção do mês').') para receber alertas ao lançar.'
                : '🎯 Defina uma meta mensal de gastos para receber alertas ao lançar.';
        }
        if (! $tips) {
            $tips[] = '✅ Gastos sem grandes concentrações. Continue lançando para acompanhar a evolução.';
        }
        $lines[] = '';
        $lines[] = '*Sugestões*';
        array_push($lines, ...$tips);
        if ($a['saving'] > 0) {
            $lines[] = '';
            $lines[] = '💰 *Economia estimada:* cerca de '.Money::brl($a['saving']).$unit.' ('.self::pct($a['saving'] * 100 / $total).' das despesas'.($hist ? '' : ' do período').'), seguindo as sugestões acima.';
        }
        if ($p = $a['projection']) {
            $lines[] = $p['ok']
                ? '📅 Projeção do mês, se o ritmo continuar: cerca de '.Money::brl($p['value']).' (média de '.Money::brl($p['per_day']).' por dia × '.$p['month_days'].' dias'.($p['scheduled'] > 0 ? '; já há '.Money::brl($p['scheduled']).' em contas agendadas para depois de hoje' : '').').'
                : '📅 Projeção do mês: ainda não dá para estimar com segurança (menos de 7 dias de lançamentos).';
        }
        if (! $hist && $a['complete_months'] === 0) {
            $lines[] = 'ℹ️ Histórico curto: são orientações preliminares. Médias e comparações entre meses ficam confiáveis depois de pelo menos 1 mês completo de lançamentos.';
        } elseif ($a['complete_months'] === 1 && $hist) {
            $lines[] = 'ℹ️ Base de 1 mês completo: para comparar meses e ver tendências são necessários ao menos 2.';
        }

        return implode("\n", $lines).$this->aiNote($useAi, $accountId, 'como economizar e melhorar a saúde financeira de '.($company->isPerson() ? 'uma pessoa física' : 'uma empresa')
            .($a['mode'] === 'preliminar' ? ' (análise preliminar: deixe claro que o histórico ainda é curto)' : ''), $this->savingsFacts($a));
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
        // 1.1.12: "N categorias" / "N lançamentos" precisam bater com as contagens do resumo (não basta o número existir)
        $src = implode(' ', $sources);
        foreach (['categorias?' => ['quantidade_de_categorias'], '(?:lan[cç]amentos?|despesas?|gastos?)' => ['quantidade_de_lancamentos_de_despesa', 'quantidade_de_despesas', 'lancamentos']] as $word => $keys) {
            if (preg_match_all('/\b(\d{1,4})\s+'.$word.'\b/iu', $text, $mm)) {
                $known = [];
                foreach ($keys as $k) {
                    if (preg_match_all('/"'.$k.'":\s*"?(\d+)/u', $src, $km)) {
                        array_push($known, ...$km[1]);
                    }
                }
                foreach ($mm[1] as $v) {
                    if ($known && ! in_array($v, $known, true)) {
                        return false;
                    }
                }
            }
        }
        $allowed = PeriodReport::numbers($src);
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
