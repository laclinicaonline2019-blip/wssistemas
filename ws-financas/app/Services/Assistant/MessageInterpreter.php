<?php

namespace App\Services\Assistant;

use App\Core\Support\Money;
use App\Core\Support\Months;
use App\Services\CategoryGuesser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Interpretador por regras (sem custo, sem IA) das mensagens em português:
 *  "Paguei R$ 350 de energia da empresa A."   → despesa paga
 *  "Recebi R$ 5.000 de um cliente."           → receita
 *  "Cadastre uma conta de R$ 1.200 para pagar dia 20." → despesa em aberto vencendo dia 20
 *  "Quanto tenho para pagar amanhã?"          → consulta
 *  "luz 230 vence 15" / "aluguel 1100 dia 5 fixa" / "geladeira 3000 em 10x" (formatos do painel original)
 * Quando não entende, devolve intent "desconhecido" (e o assistente pode recorrer à IA, se o plano permitir).
 */
class MessageInterpreter
{
    private const STOP = ['paguei', 'pago', 'paga', 'pagamos', 'quitei', 'recebi', 'recebemos', 'recebido', 'recebida', 'entrou', 'ganhei', 'gastei', 'gastamos', 'comprei', 'compramos',
        'vendi', 'vendemos', 'cadastre', 'cadastrar', 'cadastra', 'lance', 'lancar', 'lanca', 'registre', 'registrar', 'registra', 'anote', 'anotar', 'anota', 'adicione', 'adicionar', 'inclua', 'incluir',
        'reais', 'real', 'r', 'de', 'do', 'da', 'dos', 'das', 'no', 'na', 'nos', 'nas', 'o', 'a', 'os', 'as', 'em', 'com', 'pra', 'para', 'por', 'pelo', 'pela', 'fixa', 'fixo', 'mensal', 'todo', 'mes',
        'conta', 'valor', 'hoje', 'ontem', 'amanha', 'foi', 'e', 'um', 'uma', 'uns', 'umas', 'que', 'vence', 'vencimento', 'dia', 'pagar', 'receber', 'favor', 'por favor', 'ai', 'aí', 'meu', 'minha',
        'nova', 'novo', 'agora', 'ja', 'só', 'so', 'tambem', 'mais', 'referente', 'ref', 'vezes', 'x', 'parcelas', 'parcelado', 'parcelada', 'todos', 'meses', 'empresa', 'empresas', 'lancamento', 'despesa', 'receita', 'entrada',
        'registre', 'registrar', 'registra', 'registrei', 'esse', 'este', 'essa', 'esta', 'isso', 'gasto', 'gastos', 'via', 'pelo', 'pela', 'seu', 'sua', 'eu', 'nos', 'hj', 'agr', 'lanca', 'lance',
        'anote', 'anota', 'pfv', 'pf', 'obrigado', 'obrigada', 'valeu', 'vlw', 'reais', 'real'];

    public function interpret(string $text, ?CarbonImmutable $today = null, bool $rollover = true): array
    {
        $today ??= CarbonImmutable::today();
        $original = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        // 1.1.10: erros de digitação, abreviações, forma de pagamento e valores por extenso — antes de tudo
        $prep = PtText::prepare($original);
        $raw = $prep['text'];
        $n = $this->norm($raw);
        $r = ['intent' => 'desconhecido', 'amount_cents' => null, 'date' => null, 'date_explicit' => false, 'paid' => false, 'recurring' => false,
            'installments' => null, 'description' => '', 'company_hint' => null, 'period' => null, 'raw' => $raw, 'original' => $original,
            'payment_method' => $prep['method'], 'amount_words' => $prep['words_amount'], 'confidence' => 'alta'];

        if ($n === '') {
            return $r;
        }

        // --- respostas curtas (usadas quando há pergunta pendente)
        if (preg_match('/^(sim|s|confirmo|confirmar|confirma|ok|isso|pode|pode sim|certo|correto|isso mesmo|yes|👍)$/u', $n)) {
            return ['intent' => 'sim'] + $r;
        }
        if (preg_match('/^(nao|n|nao obrigado|negativo|errado|esquece|deixa)$/u', $n)) {
            return ['intent' => 'nao'] + $r;
        }
        if (preg_match('/^(\d{1,2})$/', $n, $m)) {
            return ['intent' => 'escolha', 'choice' => (int) $m[1]] + $r;
        }
        if (preg_match('/^(ajuda|menu|help|comandos|oi|ola|bom dia|boa tarde|boa noite|inicio|\?)$/u', $n)) {
            return ['intent' => 'ajuda'] + $r;
        }
        if (preg_match('/\b(desfazer|desfaz|desfaca)\b|\b(cancela|cancelar|apaga|apagar|exclui|excluir|remove|remover|estorna|estornar)( o| a)? (ultimo|ultima|lancamento|isso)\b|^(cancela|cancelar)$/u', $n)) {
            return ['intent' => 'desfazer'] + $r;
        }
        if (preg_match('/\b(corrig\w*|na verdade|errei|o certo e|o correto e)\b/u', $n) && ($v = $this->amount($raw)) !== null) {
            return ['intent' => 'corrigir', 'amount_cents' => $v[0]] + $r;
        }

        // --- aprovação de despesas de funcionários (1.1.7; só administrador/gestor executam)
        if (preg_match('/^(pendentes|pendencias|aprovacoes|aprovacao|despesas pendentes|lancamentos pendentes|o que (tem|falta) (para|pra) aprovar)\??$/u', $n)) {
            return ['intent' => 'pendentes'] + $r;
        }
        if (preg_match('/^(aprovar|aprova|aprovo|aprovado)\s+(todos|todas|tudo|\d{1,2})$/u', $n, $m)) {
            return ['intent' => 'aprovar', 'choice' => ctype_digit($m[2]) ? (int) $m[2] : 0, 'all' => ! ctype_digit($m[2])] + $r;
        }
        if (preg_match('/^(rejeitar|rejeita|rejeito|recusar|recusa|recuso|reprovar|reprova)\s+(\d{1,2})$/u', $n, $m)) {
            return ['intent' => 'rejeitar', 'choice' => (int) $m[2]] + $r;
        }

        // --- centro de custo novo (1.1.9): "criar centro de custo Obra 15 [empresa X]"
        if (preg_match('/^(?:criar|cria|crie|cadastrar|cadastra|cadastre|adicionar|adiciona|adicione|novo|nova|incluir|inclua)\s+(?:um\s+|o\s+)?(?:novo\s+)?centro\s+de\s+custos?\s+(.+)$/iu', $raw, $m)) {
            $name = trim($m[1], " \t.!?\"'");
            $r['company_hint'] = $this->companyHint($raw, $n);
            if ($r['company_hint']) {
                $name = trim(preg_replace('/\s*\b(da|na|para a|pra)?\s*empresa\s+'.preg_quote($r['company_hint'], '/').'\b.*$/iu', '', $name) ?? $name);
            }

            return ['intent' => 'criar_centro', 'cost_center_name' => Str::limit($name, 80, '')] + $r;
        }

        // --- consultor (1.1.9): economia, maiores gastos, comparação — números sempre calculados pelo sistema
        $launchLike = (bool) preg_match('/\b(paguei|pagamos|gastei|gastamos|comprei|compramos|recebi|recebemos)\b/u', $n) && $this->amount($raw) !== null;
        if (! $launchLike) {
            $advice = match (true) {
                (bool) preg_match('/\b(compar\w*|evolucao|evoluiu|variacao)\b/u', $n) => 'comparar',
                (bool) preg_match('/\b(maior(es)? (gasto|gastos|despesa|despesas|custo|custos)|onde (eu )?(mais )?gast\w* mais|onde (eu )?mais gast\w*|com o que (eu )?mais gast\w*|(gasto|gastos|despesa|despesas) mais alt\w*|top (gastos|despesas))\b/u', $n) => 'maiores_gastos',
                (bool) preg_match('/\b(economiz\w*|poupar|reduzir|diminuir|cortar|enxugar|gastar menos|sobrar mais|saude financeira|vida financeira|situacao financeira|como (estou|esta|ta|to|estamos|anda|andam) (de |com |nas |as )?(dinheiro|financas|contas)|melhorar (a |as |minha |minhas |meu |meus )*(financas|financeiro|situacao|vida financeira)|dicas?|conselhos?|orientac\w*|sugest\w*)\b/u', $n) => 'economia',
                default => null,
            };
            if ($advice) {
                $r['company_hint'] = $this->companyHint($raw, $n);
                $r['months'] = $this->monthsAsked($n);
                $r['period'] = $advice === 'maiores_gastos' ? $this->pastPeriod($n, $today) : null;
                $r['business'] = (bool) preg_match('/\b(empresa|negocio|cnpj|firma|loja)\b/u', $n);

                return ['intent' => $advice] + $r;
            }
        }

        // --- relatório da entidade (semana/mês), o mesmo enviado automaticamente
        if (preg_match('/^(me (manda|envia|mostra|mostre) (o )?)?(relatorio|relatorios)\b(.*)$/u', $n, $m)) {
            $rest = $m[5];
            $r['report_kind'] = preg_match('/\b(mes|mensal)\b/u', $rest) ? 'mensal' : 'semanal';
            $r['report_current'] = (bool) preg_match('/\b(deste|desse|este|esse|atual)\b/u', $rest);
            $r['company_hint'] = $this->companyHint($raw, $n);
            $target = preg_replace('/\b(semanal|mensal|semana|mes|passad[ao]|anterior|deste|desse|desta|dessa|este|esse|esta|essa|atual|da|do|de|empresa|completo|detalhado)\b/u', ' ', $rest) ?? '';
            $r['report_target'] = trim(preg_replace('/\s+/', ' ', $target) ?? '') ?: null;

            return ['intent' => 'relatorio'] + $r;
        }

        // --- consultas (somente leitura; os números vêm sempre do banco)
        $isQuestion = str_contains($raw, '?') || preg_match('/^(quanto|quantos|quantas|quais|qual|o que|oque|tenho|mostra|mostre|mostrar|me mostra|me mostre|me manda|me envie|me diga|me fala|me passa|lista|liste|listar|ver|resumo|saldo|extrato|relatorio|como estou|como esta|como estamos|contas|minhas|meus|quero (ver|saber)|despesas|gastos|receitas|entradas|recebimentos|lancamentos)\b/u', $n);
        if ($isQuestion && $this->amount($raw) === null) {
            $r['company_hint'] = $this->companyHint($raw, $n);
            $r['intent'] = match (true) {
                (bool) preg_match('/\b(por categoria|categorias|cada categoria|por tipo)\b/u', $n) => 'por_categoria',
                (bool) preg_match('/\b(saldo|sobrou|sobra|quanto (me )?resta|quanto (eu )?tenho (em caixa|na conta|disponivel|sobrando))\b/u', $n) => 'saldo',
                (bool) preg_match('/\b(resumo|como estou|como esta|como estamos|fechamento|extrato|balanco)\b/u', $n) => 'resumo',
                (bool) preg_match('/\b(a receber|para receber|pra receber|vou receber|tenho (para|pra) receber|falta receber)\b/u', $n) => 'consulta_receber',
                (bool) preg_match('/\b(recebi|recebemos|recebido|recebidos|recebida|recebidas|entrou|entraram|entradas?|receitas?|ganhei|ganhamos|faturei|faturamos|faturamento|vendi|vendemos|vendas)\b/u', $n) => 'consulta_recebido',
                (bool) preg_match('/\b(para pagar|pra pagar|a pagar|vence|vencem|vencendo|vencid\w*|atrasad\w*|em aberto|tenho que pagar|contas)\b/u', $n) => 'consulta_pagar',
                (bool) preg_match('/\b(gastei|gastamos|gasto|gastos|despesas?|paguei|pagamos|pago|saiu|sairam|saidas?|custou|torrei)\b/u', $n) => 'consulta_gastos',
                (bool) preg_match('/\b(receber|recebo|entrar|entra|recebimentos)\b/u', $n) => 'consulta_receber',
                default => 'consulta_pagar',
            };
            // pergunta que não bateu com nenhum padrão (caiu no padrão "contas a pagar") ou longa: regras sem certeza
            $specific = (bool) preg_match('/\b(para pagar|pra pagar|a pagar|vence|vencem|vencendo|vencid\w*|atrasad\w*|em aberto|tenho que pagar|contas)\b/u', $n);
            if (($r['intent'] === 'consulta_pagar' && ! $specific) || str_word_count(Str::ascii($n)) > 12) {
                $r['confidence'] = 'baixa';
            }
            $r['period'] = in_array($r['intent'], ['consulta_pagar', 'consulta_receber'], true) ? $this->period($n, $today) : $this->pastPeriod($n, $today);
            if (in_array($r['intent'], ['consulta_gastos', 'consulta_recebido'], true)) {
                [$r['category'], $r['term']] = $this->queryFilter($n, $r['intent'] === 'consulta_recebido' ? 'receita' : 'despesa');
            }

            return $r;
        }

        // --- lançamentos
        $work = ' '.$raw.' ';
        $r['company_hint'] = $this->companyHint($raw, $n);
        if ($r['company_hint']) {
            $work = preg_replace('/\b(da|na|pela|para a|pra|p\/)?\s*empresa\s+'.preg_quote($r['company_hint'], '/').'\b/iu', ' ', $work) ?? $work;
        }
        // centro de custo citado de forma explícita ("… centro de custo Obra 15", "… cc Obra 15") — antes dos valores,
        // para o "15" do nome não virar valor
        if (preg_match('/\b(?:n[oa]\s+|para\s+o\s+|pro\s+|do\s+)?(?:centro\s+de\s+custos?|c\.?c\.?)\s*:?\s+((?!empresa\b|de\b|da\b|do\b)[\p{L}\p{N}][\p{L}\p{N}\-]*(?:\s+(?!empresa\b|dia\b|vence\b|em\b|de\b|da\b|do\b|fixa\b|ontem\b|hoje\b)[\p{L}\p{N}\-]+){0,3})/iu', $work, $m)) {
            $r['cost_center_hint'] = trim($m[1]);
            $work = str_replace($m[0], ' ', $work);
        }

        // parcelas: "em 10x", "10 vezes", "em 3 parcelas"
        if (preg_match('/\b(?:em\s+)?(\d{1,3})\s*(?:x|vezes|parcelas)\b/iu', $work, $m) && (int) $m[1] >= 2) {
            $r['installments'] = min(120, (int) $m[1]);
            $work = str_replace($m[0], ' ', $work);
        }
        $r['recurring'] = (bool) preg_match('/\b(fixa|fixo|todo mes|todos os meses|mensal|mensalmente|recorrente)\b/u', $n);

        // datas (antes dos valores, para "20/11" não virar valor)
        [$date, $explicit, $work] = $this->date($work, $today);

        if (($v = $this->amount($work)) !== null) {
            [$r['amount_cents'], $matched] = $v;
            $work = preg_replace('/'.preg_quote($matched, '/').'/u', ' ', $work, 1) ?? $work;
            // outro número com cara de valor na mesma mensagem ("gastei 50 e 30") → ambíguo
            $others = [];
            $rest = $work;
            while (($o = $this->amount($rest)) !== null) {
                $rest = preg_replace('/'.preg_quote($o[1], '/').'/u', ' ', $rest, 1) ?? '';
                if ($o[0] !== $r['amount_cents'] && $o[0] >= 100) {
                    $others[] = $o[0];
                }
            }
            if ($others) {
                $r['amount_options'] = array_values(array_unique(array_merge([$r['amount_cents']], $others)));
            }
        }

        $income = (bool) preg_match('/\b(recebi|recebemos|recebido|recebida|recebimento|entrou|entraram|ganhei|vendi|vendemos|faturei|salario caiu|pix recebido|receita|entrada)\b/u', $n);
        $paidVerb = (bool) preg_match('/\b(paguei|pagamos|pago|paga|quitei|quitamos|gastei|gastamos|comprei|compramos|debitou|debitado)\b/u', $n);
        $toPay = (bool) preg_match('/\b(para pagar|pra pagar|a pagar|vence|vencimento|boleto|cadastr\w*|agend\w*|lanc\w*|registr\w*|anot\w*|conta de|conta da|conta do)\b/u', $n);

        $r['intent'] = $income ? 'receita' : 'despesa';
        $r['paid'] = ! $income && $paidVerb && ! preg_match('/\b(para pagar|pra pagar|a pagar|vence)\b/u', $n);
        // sem verbo nenhum ("100 de combustível"): gasto já feito, salvo marcas de conta futura (vence, dia N, fixa, parcelas)
        $r['no_verb'] = ! $income && ! $paidVerb && ! $toPay;
        $r['implicit'] = $r['no_verb'] && ! $r['recurring'] && ! $r['installments'] && ($date === null || ($explicit && $date->lte($today)));
        if (! $income && ! $paidVerb && ! $toPay && $r['amount_cents'] === null) {
            return ['intent' => 'desconhecido'] + $r;
        }
        if (! $income && $paidVerb && $r['amount_cents'] === null && preg_match('/\b(paguei|pagamos|pago|paga|quitei|quitamos)\b/u', $n)) {
            $r['intent'] = 'pagar'; // "paguei a luz" → marca a conta em aberto ("gastei no mercado" sem valor → pede o valor)
        }
        // gasto novo dito com todas as letras ("registre esse gasto", "abasteci", "comprei") nunca é "pagar conta existente"
        $r['new_expense'] = (bool) preg_match('/\b(registr\w*|lanc\w*|anot\w*) (esse|este|essa|esta|o|a|um|uma)? ?(gasto|despesa|compra|valor)\b|\b(abasteci|abastecemos|comprei|compramos|gastei|gastamos)\b/u', $n);
        if ($r['intent'] === 'pagar' && $r['new_expense']) {
            $r['intent'] = 'despesa';   // sem valor: o assistente pergunta o valor
        }
        $words = str_word_count(Str::ascii($n));
        if ($r['amount_words'] || $words > 9 || $r['intent'] === 'pagar' || $r['amount_cents'] === null || ! empty($r['amount_options'])) {
            $r['confidence'] = 'baixa';
        }

        if ($date === null) {
            $date = $today;
        } elseif (! $explicit) {
            // "dia 20" para conta a pagar: se o dia já passou neste mês, entende próximo mês
            if ($rollover && ! $income && ! $r['paid'] && $date->lt($today)) {
                $date = $date->addMonthNoOverflow();
            }
        }
        $r['date'] = $date->toDateString();
        $r['date_explicit'] = $explicit;
        $r['description'] = $this->description($work);

        return $r;
    }

    public function norm(string $s): string
    {
        $s = Str::lower(Str::ascii($s));
        $s = preg_replace('/[^a-z0-9$,.\/?! ]+/u', ' ', $s) ?? '';
        $s = preg_replace('/[.!?,]+(\s|$)/u', ' ', $s) ?? '';

        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }

    /** @return array{0:int,1:string}|null valor em centavos + trecho original */
    private function amount(string $s): ?array
    {
        $re = '/(?:r\$\s*)?(\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?)(\s*(?:mil|k)\b)?(\s*(?:reais|real|conto|contos))?/iu';
        if (! preg_match_all($re, $s, $all, PREG_SET_ORDER)) {
            return null;
        }
        // preferir o número com R$ ou com "reais"/"mil"; senão o primeiro
        $pick = null;
        foreach ($all as $m) {
            if (stripos($m[0], 'r$') !== false || ! empty($m[2]) || ! empty($m[3])) {
                $pick = $m;
                break;
            }
        }
        $pick ??= $all[0];
        $cents = Money::parse($pick[1].(! empty($pick[2]) ? ' mil' : ''));

        return $cents !== null && $cents > 0 ? [$cents, $pick[0]] : null;
    }

    /** @return array{0:?CarbonImmutable,1:bool,2:string} data, se é explícita (dd/mm) e texto sem a data */
    private function date(string $work, CarbonImmutable $today): array
    {
        if (preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\b/u', $work, $m)) {
            $y = isset($m[3]) ? ((int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3]) : (int) $today->format('Y');
            if (checkdate((int) $m[2], (int) $m[1], $y)) {
                $d = CarbonImmutable::create($y, (int) $m[2], (int) $m[1]);

                return [$d, true, str_replace($m[0], ' ', $work)];
            }
        }
        $n = Str::lower(Str::ascii($work));
        foreach (['depois de amanha' => 2, 'amanha' => 1, 'hoje' => 0, 'ontem' => -1, 'anteontem' => -2] as $word => $add) {
            if (preg_match('/\b'.$word.'\b/u', $n)) {
                // remove só a palavra da data (sem tirar os acentos do resto da mensagem)
                $pattern = '/(?<![\p{L}])'.str_replace('amanha', 'amanh[aã]', $word).'(?![\p{L}])/iu';

                return [$today->addDays($add), true, preg_replace($pattern, ' ', $work) ?? $work];
            }
        }
        if (preg_match('/\b(?:vence|venc\.?|vencimento|vencendo|dia|todo dia|para o dia|pro dia)\s*(?:dia\s*)?(\d{1,2})\b/iu', $work, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 31) {
            $d = $today->setDay(min((int) $m[1], $today->daysInMonth));

            return [$d, false, str_replace($m[0], ' ', $work)];
        }

        return [null, false, $work];
    }

    /** Período de consultas sobre o que já aconteceu (gastos, recebimentos, saldo). */
    public function pastPeriod(string $n, CarbonImmutable $today): array
    {
        foreach (Months::NAMES as $i => $name) {
            if (preg_match('/\b(em|de|no mes de|do mes de|mes de)\s+'.Str::ascii($name).'\b/u', $n)) {
                $d = CarbonImmutable::create((int) $today->format('Y'), $i + 1, 1);
                if ($d->gt($today)) {
                    $d = $d->subYear();
                }

                return ['from' => $d->toDateString(), 'to' => $d->endOfMonth()->toDateString(), 'label' => 'em '.$name.'/'.$d->format('Y'), 'month' => $d->format('Y-m')];
            }
        }
        $mon = $today->startOfWeek(CarbonImmutable::MONDAY);

        return match (true) {
            (bool) preg_match('/\banteontem\b/u', $n) => ['from' => $today->subDays(2)->toDateString(), 'to' => $today->subDays(2)->toDateString(), 'label' => 'anteontem'],
            (bool) preg_match('/\bontem\b/u', $n) => ['from' => $today->subDay()->toDateString(), 'to' => $today->subDay()->toDateString(), 'label' => 'ontem'],
            (bool) preg_match('/\bhoje\b/u', $n) => ['from' => $today->toDateString(), 'to' => $today->toDateString(), 'label' => 'hoje'],
            (bool) preg_match('/\bsemana passada\b/u', $n) => ['from' => $mon->subWeek()->toDateString(), 'to' => $mon->subDay()->toDateString(), 'label' => 'na semana passada'],
            (bool) preg_match('/\b(semana|7 dias|sete dias)\b/u', $n) => ['from' => $mon->toDateString(), 'to' => $today->toDateString(), 'label' => 'nesta semana'],
            (bool) preg_match('/\b(mes passado|ultimo mes|mes anterior)\b/u', $n) => ['from' => $today->subMonthNoOverflow()->startOfMonth()->toDateString(), 'to' => $today->subMonthNoOverflow()->endOfMonth()->toDateString(),
                'label' => 'no mês passado', 'month' => $today->subMonthNoOverflow()->format('Y-m')],
            (bool) preg_match('/\b(este ano|esse ano|neste ano|nesse ano|no ano|ano todo)\b/u', $n) => ['from' => $today->startOfYear()->toDateString(), 'to' => $today->endOfYear()->toDateString(), 'label' => 'em '.$today->format('Y')],
            default => ['from' => $today->startOfMonth()->toDateString(), 'to' => $today->endOfMonth()->toDateString(), 'label' => 'neste mês', 'month' => $today->format('Y-m')],
        };
    }

    /**
     * Filtro de consulta: "de combustível", "com mercado", "no ifood" → categoria (nome ou palavra-chave) ou termo da descrição.
     *
     * @return array{0:?string,1:?string}
     */
    private function queryFilter(string $n, string $type): array
    {
        $strip = '/\b(hoje|ontem|anteontem|(n?esta|n?essa|na) semana|semana passada|(n?este|n?esse|no) mes|mes passado|ultimo mes|mes anterior|(n?este|n?esse|no) ano|ano todo|ate agora|ate hoje|total|no total|ao todo|por favor|'
            .'(em|de|no mes de|do mes de|mes de) ('.implode('|', array_map(fn ($m) => Str::ascii($m), Months::NAMES)).'))\b/u';
        $q = trim(preg_replace('/\s+/', ' ', preg_replace($strip, ' ', $n) ?? '') ?? '');
        if (! preg_match('/\b(?:de|com|em|no|na|nos|nas|pra|para|do|da)\s+([a-z0-9][a-z0-9 ]{1,40})$/u', $q, $m)) {
            return [null, null];
        }
        $term = trim(preg_replace('/^(o|a|os|as|um|uma|meu|minha|meus|minhas)\s+/u', '', $m[1]) ?? '');
        if ($term === '' || preg_match('/^(despesas?|gastos?|receitas?|entradas?|dinheiro|reais|tudo|mim|voce)$/u', $term)) {
            return [null, null];
        }
        $cat = CategoryGuesser::find($term, $type);

        return [$cat, $cat ? null : $term];
    }

    private function period(string $n, CarbonImmutable $today): array
    {
        return match (true) {
            (bool) preg_match('/\b(vencid\w*|atrasad\w*|em atraso)\b/u', $n) => ['from' => null, 'to' => $today->subDay()->toDateString(), 'label' => 'vencidas', 'overdue' => true],
            (bool) preg_match('/\bdepois de amanha\b/u', $n) => ['from' => $today->addDays(2)->toDateString(), 'to' => $today->addDays(2)->toDateString(), 'label' => 'depois de amanhã'],
            (bool) preg_match('/\bamanha\b/u', $n) => ['from' => $today->addDay()->toDateString(), 'to' => $today->addDay()->toDateString(), 'label' => 'amanhã'],
            (bool) preg_match('/\bhoje\b/u', $n) => ['from' => $today->toDateString(), 'to' => $today->toDateString(), 'label' => 'hoje'],
            (bool) preg_match('/\b(semana|7 dias|sete dias)\b/u', $n) => ['from' => $today->toDateString(), 'to' => $today->addDays(6)->toDateString(), 'label' => 'nos próximos 7 dias'],
            (bool) preg_match('/\b(proximo mes|mes que vem)\b/u', $n) => ['from' => $today->addMonthNoOverflow()->startOfMonth()->toDateString(), 'to' => $today->addMonthNoOverflow()->endOfMonth()->toDateString(), 'label' => 'no próximo mês'],
            default => ['from' => $today->startOfMonth()->toDateString(), 'to' => $today->endOfMonth()->toDateString(), 'label' => 'neste mês'],
        };
    }

    /** "últimos três meses", "6 meses", "trimestre", "semestre" → quantidade de meses (2 a 12; padrão 3). */
    private function monthsAsked(string $n): int
    {
        $words = ['dois' => 2, 'duas' => 2, 'tres' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7, 'oito' => 8, 'nove' => 9, 'dez' => 10, 'onze' => 11, 'doze' => 12];
        $k = match (true) {
            (bool) preg_match('/\b(\d{1,2})\s+mes(es)?\b/u', $n, $m) => (int) $m[1],
            (bool) preg_match('/\b('.implode('|', array_keys($words)).')\s+mes(es)?\b/u', $n, $m) => $words[$m[1]],
            str_contains($n, 'semestre') => 6,
            (bool) preg_match('/\b(ano|anual|12 meses)\b/u', $n) => 12,
            default => 3,
        };

        return max(2, min(12, $k));
    }

    /** Valor de uma resposta curta ("120", "cento e vinte", "R$ 39,90") — para quando o assistente perguntou o valor. */
    public function amountOf(string $text): ?int
    {
        $prep = PtText::prepare($text);
        $v = $this->amount($prep['text']);
        if ($v === null) {
            // resposta só com o número ("120"): o leitor de valores pede contexto; aqui aceita o número sozinho
            if (preg_match('/^\s*(?:r\$\s*)?(\d{1,3}(?:\.\d{3})*(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?)\s*(?:reais)?\s*$/iu', $prep['text'], $m)) {
                return \App\Core\Support\Money::parse($m[1]);
            }

            return null;
        }

        return $v[0];
    }

    /** Texto da mensagem já normalizado (minúsculas, sem acento) — usado também pelo assistente. */
    public static function normalize(string $text): string
    {
        return Str::lower(Str::ascii(trim(preg_replace('/\s+/u', ' ', $text) ?? '')));
    }

    private function companyHint(string $raw, string $n): ?string
    {
        if (preg_match('/\bempresa\s+([\p{L}\p{N}][\p{L}\p{N}&\-]*(?:\s+(?!de\b|do\b|da\b|para\b|pra\b|no\b|na\b|dia\b|vence\b|com\b|em\b)[\p{L}\p{N}&\-]+){0,3})/iu', $raw, $m)) {
            return trim(rtrim($m[1], '.,!?'));
        }

        return null;
    }

    private function description(string $work): string
    {
        $work = preg_replace('/\b(?:em|de)\s+(?:dinheiro|pix|boleto|cartao|cartão|debito|débito|credito|crédito)\b/iu', ' ', $work) ?? $work;
        $words = preg_split('/\s+/u', trim($work)) ?: [];
        $keep = [];
        foreach ($words as $w) {
            $clean = trim($w, " \t.,!?:;\"'()");
            $key = Str::lower(Str::ascii($clean));
            if ($clean === '' || in_array($key, self::STOP, true) || preg_match('/^\d+$/', $key)) {
                continue;
            }
            $keep[] = $clean;
        }
        $d = trim(implode(' ', $keep));

        return $d === '' ? '' : Str::ucfirst(Str::limit($d, 120, ''));
    }
}
