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
    private const STOP = ['paguei', 'pago', 'paga', 'pagamos', 'quitei', 'acabei', 'acabamos', 'recebi', 'recebemos', 'recebido', 'recebida', 'entrou', 'ganhei', 'gastei', 'gastamos', 'comprei', 'compramos',
        'vendi', 'vendemos', 'cadastre', 'cadastrar', 'cadastra', 'lance', 'lancar', 'lanca', 'registre', 'registrar', 'registra', 'anote', 'anotar', 'anota', 'adicione', 'adicionar', 'inclua', 'incluir',
        'reais', 'real', 'r', 'de', 'do', 'da', 'dos', 'das', 'no', 'na', 'nos', 'nas', 'o', 'a', 'os', 'as', 'em', 'com', 'pra', 'para', 'por', 'pelo', 'pela', 'fixa', 'fixo', 'mensal', 'todo', 'mes',
        'conta', 'valor', 'hoje', 'ontem', 'amanha', 'foi', 'e', 'um', 'uma', 'uns', 'umas', 'que', 'vence', 'vencimento', 'dia', 'pagar', 'receber', 'favor', 'por favor', 'ai', 'aí', 'meu', 'minha',
        'nova', 'novo', 'agora', 'ja', 'só', 'so', 'tambem', 'mais', 'referente', 'ref', 'vezes', 'x', 'parcelas', 'parcelado', 'parcelada', 'todos', 'meses', 'empresa', 'empresas', 'lancamento', 'despesa', 'receita', 'entrada',
        'registre', 'registrar', 'registra', 'registrei', 'esse', 'este', 'essa', 'esta', 'isso', 'gasto', 'gastos', 'via', 'pelo', 'pela', 'seu', 'sua', 'eu', 'nos', 'hj', 'agr', 'lanca', 'lance',
        'anote', 'anota', 'pfv', 'pf', 'obrigado', 'obrigada', 'valeu', 'vlw', 'reais', 'real',
        // 1.1.13: palavras de situação da conta não entram na descrição
        'venceu', 'vencida', 'vencido', 'vencendo', 'ainda', 'nao', 'tenho', 'tinha', 'vou', 'vamos', 'preciso', 'devo', 'devendo', 'estou', 'to', 'tou', 'ficou',
        'aberto', 'aberta', 'pro', 'atrasada', 'atrasado', 'atraso', 'pendente', 'paguei,', 'quitada', 'quitado', 'sem', 'que'];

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
        // 1.1.14: mensagem com forma de pergunta — nunca vira lançamento sem confirmação (nem pela IA)
        $r['query_like'] = str_ends_with($original, '?') || (bool) preg_match('/^(e\s+)?(quanto|quantos|quantas|qual|quais|quando|onde|como|o que|oque|sera que|por que|porque)\b/u', $n);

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
        // 1.1.12: correções, exclusões, listas completas, dívidas, limites, metas, simulações, consultor e preferências —
        // nada disso cria lançamento (antes "Corrija o último lançamento… 65 reais" virava uma despesa nova)
        if (($plan = (new PlanningRules($this))->detect($n, $raw, $today, $prep['method'])) !== null) {
            if ($plan['intent'] === 'consultor' && ($plan['topic'] ?? '') === 'categoria_mais') {
                $plan = ['intent' => 'maiores_gastos', 'period' => $this->pastPeriod($n, $today), 'months' => 3, 'business' => false];
            }
            $plan['company_hint'] = $this->companyHint($raw, $n);
            if (in_array($plan['intent'], ['listar'], true)) {
                $plan['period'] = $this->customPeriod($n, $today) ?? (in_array($plan['list'], ['a_pagar', 'a_receber'], true) ? $this->period($n, $today) : $this->pastPeriod($n, $today));
                $plan['period_explicit'] = $this->periodMentioned($n, $today);
            }

            return $plan + $r;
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
                (bool) preg_match('/\b(economiz\w*|economia|poupar|reduzir|diminuir|cortar|enxugar|gastar menos|sobrar mais|saude financeira|vida financeira|situacao financeira|como (estou|esta|ta|to|estamos|anda|andam) (de |com |nas |as )?(dinheiro|financas|contas)|melhorar (a |as |minha |minhas |meu |meus )*(financas|financeiro|situacao|vida financeira)|dicas?|conselhos?|orientac\w*|sugest\w*|estimativa (de |da |das |dos )?(economia|gastos?|despesas?))\b/u', $n) => 'economia',
                default => null,
            };
            if ($advice) {
                $r['company_hint'] = $this->companyHint($raw, $n);
                $r['months'] = $this->monthsAsked($n);
                // 1.1.11: a economia respeita o período pedido (hoje, semana, mês, mês passado, "de 01/11 a 15/11"…);
                // sem período, o consultor decide a base (histórico ou análise preliminar do mês)
                $r['period'] = $advice === 'maiores_gastos' || ($advice === 'economia' && $this->periodMentioned($n, $today)) ? $this->pastPeriod($n, $today) : null;
                $r['business'] = (bool) preg_match('/\b(empresa|negocio|cnpj|firma|loja)\b/u', $n);

                return ['intent' => $advice] + $r;
            }
        }

        // --- relatório da entidade (semana/mês), o mesmo enviado automaticamente
        // 1.1.12: "Quero meu relatório mensal de dezembro, agrupado por categoria" também é pedido de relatório
        if (preg_match('/^((por favor|quero|queria|gostaria|gostaria de|preciso|preciso do|preciso de|me|manda|mande|envia|envie|mostra|mostre|gera|gere|ver|receber|o|meu|um|da|de|do)\s+){0,5}(relatorio|relatorios)\b(?<rest>.*)$/u', $n, $m)) {
            $rest = preg_replace('/\b(agrupad[oa]s?|separad[oa]s?|dividid[oa]s?) por categorias?\b|\bpor categorias?\b|\bcom (as )?categorias\b/u', ' ', $m['rest']) ?? $m['rest'];
            $r['report_kind'] = preg_match('/\b(mes|mensal)\b/u', $rest) ? 'mensal' : 'semanal';
            $r['report_current'] = (bool) preg_match('/\b(deste|desse|este|esse|atual)\b/u', $rest)
                || (bool) preg_match('/\b(do|no) mes\b(?!\s+(passado|anterior))/u', $rest);   // 1.1.11: "relatório do mês" = mês em andamento
            // 1.1.11: "relatório de novembro" → mensal daquele mês (antes caía no semanal)
            foreach (Months::NAMES as $i => $name) {
                if (preg_match('/\b'.Str::ascii($name).'\b/u', $rest)) {
                    $d = CarbonImmutable::create((int) $today->format('Y'), $i + 1, 1);
                    $d = $d->gt($today) ? $d->subYear() : $d;
                    $r['report_kind'] = 'mensal';
                    $r['report_month'] = $d->format('Y-m');
                    $r['report_current'] = $d->format('Y-m') === $today->format('Y-m');
                    $rest = preg_replace('/\b'.Str::ascii($name).'\b/u', ' ', $rest) ?? $rest;
                    break;
                }
            }
            $r['company_hint'] = $this->companyHint($raw, $n);
            $target = preg_replace('/\b(semanal|mensal|semana|mes|passad[ao]|anterior|deste|desse|desta|dessa|este|esse|esta|essa|atual|da|do|de|empresa|completo|detalhado)\b/u', ' ', $rest) ?? '';
            $r['report_target'] = trim(preg_replace('/\s+/', ' ', $target) ?? '') ?: null;

            return ['intent' => 'relatorio'] + $r;
        }

        // --- consultas (somente leitura; os números vêm sempre do banco)
        $isQuestion = str_contains($raw, '?') || preg_match('/^(quanto|quantos|quantas|quais|qual|o que|oque|tenho|mostra|mostre|mostrar|me mostra|me mostre|me manda|me envie|me diga|me fala|me passa|lista|liste|listar|ver|resumo|saldo|extrato|relatorio|como estou|como esta|como estamos|contas|minhas|meus|quero (ver|saber)|despesas|gastos|receitas|entradas|recebimentos|lancamentos)\b/u', $n);
        // 1.1.11: "de 01/11 a 15/11", "últimos 15 dias", "desde 10/11" são período — não valor
        $range = $this->customPeriod($n, $today);
        if ($range && ! $isQuestion && preg_match('/^(gastos?|despesas?|receitas?|entradas?|recebimentos?)\b/u', $n)) {
            $isQuestion = true;
        }
        // 1.1.14: numa pergunta, "de 2025" / "do ano 2025" é período, nunca valor
        $qText = $isQuestion ? (preg_replace('/\b(de|do|em|no)\s+((?:19|20)\d{2})\b(?!\s*(?:reais|real|r\$|conto|contos|mil))/iu', '$1', $raw) ?? $raw) : $raw;
        if ($isQuestion && ($hint = $this->companyHint($raw, $n))) {
            // "qual meu saldo da empresa Obra 15?" — o número do nome da empresa não é valor
            $qText = preg_replace('/\bempresa\s+'.preg_quote($hint, '/').'/iu', ' ', $qText) ?? $qText;
        }
        if ($isQuestion && preg_match('/\b(saldo|sobrou|resumo|extrato|balanco)\b/u', $n) && ! preg_match('/r\$|\b(reais|real|conto|contos|mil)\b/u', $n)) {
            // pergunta de saldo/resumo não tem valor a lançar: números são nomes, datas ou documentos
            $qText = preg_replace('/\d+(?:[.,]\d+)*/u', ' ', $qText) ?? $qText;
        }
        if ($isQuestion && $this->amount($range ? self::stripRange($qText) : $qText) === null) {
            $n = $range ? trim(preg_replace('/\s+/', ' ', self::stripRange($n)) ?? $n) : $n;
            $r['company_hint'] = $this->companyHint($raw, $n);
            $r['intent'] = match (true) {
                (bool) preg_match('/\b(por categoria|categorias|cada categoria|por tipo)\b/u', $n) => 'por_categoria',
                (bool) preg_match('/\b(saldo|sobrou|sobra|quanto (me )?resta|quanto (eu )?tenho (em caixa|na conta|disponivel|sobrando))\b|\bquanto (eu )?(ainda )?tenho( (agora|hoje|ai|ainda|no momento|de dinheiro))?$/u', $n) => 'saldo',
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
            $r['period'] = $range ?? (in_array($r['intent'], ['consulta_pagar', 'consulta_receber'], true) ? $this->period($n, $today) : $this->pastPeriod($n, $today));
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
        $paidVerb = (bool) preg_match('/\b(paguei|pagamos|pago|paga|quitei|quitamos|acabei de pagar|acabamos de pagar|gastei|gastamos|comprei|compramos|debitou|debitado)\b/u', $n);
        $toPay = (bool) preg_match('/\b(para pagar|pra pagar|a pagar|vence|vencimento|boleto|cadastr\w*|agend\w*|lanc\w*|registr\w*|anot\w*|conta de|conta da|conta do)\b/u', $n);
        // 1.1.13: "pagar"/"paguei" sozinhos não quitam nada — a frase inteira decide (negação, intenção futura, situação)
        $unpaid = self::unpaidMarks($n);
        $r['unpaid'] = ! $income && $unpaid;

        $r['intent'] = $income ? 'receita' : 'despesa';
        $r['paid'] = ! $income && $paidVerb && ! $unpaid && ! preg_match('/\b(vence)\b/u', $n);
        // sem verbo nenhum ("100 de combustível"): gasto já feito, salvo marcas de conta futura (vence, dia N, fixa, parcelas)
        $r['no_verb'] = ! $income && ! $paidVerb && ! $toPay && ! $unpaid;
        $r['implicit'] = $r['no_verb'] && ! $r['recurring'] && ! $r['installments'] && ($date === null || ($explicit && $date->lte($today)));
        if (! $income && ! $paidVerb && ! $toPay && ! $unpaid && $r['amount_cents'] === null) {
            return ['intent' => 'desconhecido'] + $r;
        }
        if (! $income && $paidVerb && ! $unpaid && $r['amount_cents'] === null && preg_match('/\b(paguei|pagamos|pago|paga|quitei|quitamos)\b/u', $n)) {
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
            if ($rollover && ! $income && ! $r['paid'] && $date->lt($today) && ! preg_match('/\b(venceu|vencid\w*|atrasad\w*|em atraso)\b/u', $n)) {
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
    /**
     * 1.1.14 — números que NÃO são dinheiro: anos ("outubro de 2026", "10/2026", "em 2026"), datas (15/10, 15/10/2026),
     * horários (14h, 14:30, às 9), "dia 15", percentuais e números de documento (boleto nº 123, pedido 123456, códigos
     * longos). São trocados por espaços antes de procurar o valor — assim "Quanto gastei em outubro de 2026?" não vira
     * uma despesa de R$ 2.026. Valores com R$/reais/conto nunca são mascarados.
     */
    public static function maskNonMoney(string $s): string
    {
        $blank = fn ($m) => str_repeat(' ', strlen($m[0]));
        $money = '(?!\s*(?:reais|real|r\$|conto|contos|mil\b|k\b))';
        $mon = '(?:janeiro|jan|fevereiro|fev|mar[cç]o|mar|abril|abr|maio|mai|junho|jun|julho|jul|agosto|ago|setembro|set|outubro|out|novembro|nov|dezembro|dez)';
        $rules = [
            '/\b\d{1,2}\/\d{1,2}(?:\/\d{2,4})?\b/u',                                                       // datas 15/10, 15/10/2026
            '/\b\d{1,2}\/(?:19|20)\d{2}\b/u',                                                                // 10/2026
            '/\b\d{1,2}\s*(?:h|hs|hrs|horas?)(?:\s*\d{2}(?:\s*min)?)?\b/iu', '/\b\d{1,2}:\d{2}\b/u',      // horários
            '/(?:\bàs|\bas)\s+\d{1,2}\b'.$money.'(?=\s*(?:da|de)\s+(?:manh|tard|noit)|\s*$|\s*[?.!,])/iu',
            '/\d+(?:[.,]\d+)?\s*%/u',                                                                         // percentuais
            '/\bdia\s+\d{1,2}\b'.$money.'/iu',                                                               // "dia 15"
            '/\b(?:n[º°o]|numero|número|#)\.?\s*\d[\d.\-\/]*/iu',                                         // nº 123
            '/\b(?:boleto|nota(?:\s+fiscal)?|nf-?e?|pedido|protocolo|fatura|documento|doc|contrato|cupom|c[oó]digo|matr[ií]cula|placa|conta)\s+\d{5,}\b/iu',
            '/\b\d{9,}\b/u',                                                                                  // telefones, códigos de barras
        ];
        foreach ($rules as $re) {
            $s = preg_replace_callback($re, $blank, $s) ?? $s;
        }
        // anos: depois do mês ("outubro de 2026", "out/2026", "dezembro 2025") ou de "em/no ano/ano de/desde/até"
        $s = preg_replace_callback('/(\b'.$mon.'\s*(?:de|\/|-)?\s*)((?:19|20)\d{2})\b'.$money.'/iu', fn ($m) => $m[1].str_repeat(' ', strlen($m[2])), $s) ?? $s;
        $s = preg_replace_callback('/(\b(?:em|no ano de|no ano|ano de|ano|desde|at[eé]|do ano de|do ano)\s+)((?:19|20)\d{2})\b'.$money.'/iu', fn ($m) => $m[1].str_repeat(' ', strlen($m[2])), $s) ?? $s;

        return $s;
    }

    private function amount(string $s): ?array
    {
        $s = self::maskNonMoney($s);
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
    /**
     * 1.1.13 — a conta ainda NÃO foi paga? Negação do pagamento ("ainda não paguei", "não foi paga"), intenção futura
     * ("tenho que pagar", "vou pagar", "para pagar dia 15") ou situação em aberto ("estou devendo", "ficou em aberto",
     * "conta a pagar", "pendente"). "paguei a conta atrasada" continua sendo pagamento (verbo afirmativo + adjetivo).
     */
    public static function unpaidMarks(string $n): bool
    {
        if (preg_match('/\b(nao|nem|ainda nao|sem)\s+(\w+\s+){0,2}(paguei|pagamos|pago|paga|pagou|pagas|pagos|quitei|quitamos|quitad\w*|pagar)\b/u', $n)) {
            return true;
        }
        if (preg_match('/\b(a pagar|para pagar|pra pagar|tenho que pagar|tem que pagar|tenho (pra|para|de) pagar|vou pagar|vamos pagar|irei pagar|preciso pagar|precisamos pagar|devo pagar|'
            .'estou devendo|to devendo|tou devendo|tamo devendo|estamos devendo|ficou em aberto|ficou aberta|nao quitad\w*|a vencer|vai vencer|vence (amanha|hoje|dia|em|no|na))\b/u', $n)) {
            return true;
        }
        // "conta atrasada" / "venceu" sem verbo afirmativo de pagamento
        // ("acabei de pagar aquela conta que tava em aberto" é pagamento)
        return (bool) preg_match('/\b(atrasad\w*|em atraso|venceu|vencid\w*|em aberto|pendente)\b/u', $n)
            && ! preg_match('/\b(paguei|pagamos|quitei|quitamos|acabei de pagar|ja paguei)\b/u', $n);
    }

    private function date(string $work, CarbonImmutable $today): array
    {
        // 1.1.13: "dia 15 de outubro", "15 de outubro de 2026", "vence 10 de janeiro" — data completa (vencimento)
        $months = implode('|', array_map(fn ($m) => Str::ascii($m), Months::NAMES));
        if (preg_match('/\b(?:dia\s+)?(\d{1,2})\s+de\s+('.$months.'|'.implode('|', Months::NAMES).')(?:\s+de\s+(\d{4}))?\b/iu', $work, $m)) {
            $mon = array_search(Str::lower(Str::ascii($m[2])), array_map(fn ($x) => Str::ascii($x), Months::NAMES), true);
            $y = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : (int) $today->format('Y');
            if ($mon !== false && checkdate($mon + 1, (int) $m[1], $y)) {
                $d = CarbonImmutable::create($y, $mon + 1, (int) $m[1]);
                if (! isset($m[3]) || $m[3] === '') {
                    // sem ano: no máximo ~6 meses para a frente; além disso é do ano passado ("venceu 15 de dezembro" em janeiro)
                    if ($d->gt($today->addMonthsNoOverflow(6))) {
                        $d = $d->subYear();
                    } elseif ($d->lt($today->subMonthsNoOverflow(6))) {
                        $d = $d->addYear();
                    }
                }

                return [$d, true, str_replace($m[0], ' ', $work)];
            }
        }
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
        if ($range = $this->customPeriod($n, $today)) {
            return $range;
        }
        $abbr = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        foreach (Months::NAMES as $i => $name) {
            // 1.1.14: o ano citado vale ("outubro de 2025", "out/2026", "dezembro 2025")
            if (preg_match('/\b(?:(?:em|de|no mes de|do mes de|mes de)\s+'.Str::ascii($name).'|'.Str::ascii($name).'|'.$abbr[$i].')\s*(?:de|\/|-)?\s*((?:19|20)\d{2})\b/u', $n, $y)
                || preg_match('/\b(em|de|no mes de|do mes de|mes de)\s+'.Str::ascii($name).'\b/u', $n)) {
                $d = CarbonImmutable::create(isset($y[1]) ? (int) $y[1] : (int) $today->format('Y'), $i + 1, 1);
                if (! isset($y[1]) && $d->gt($today)) {
                    $d = $d->subYear();
                }

                return ['from' => $d->toDateString(), 'to' => $d->endOfMonth()->toDateString(), 'label' => 'em '.$name.'/'.$d->format('Y'), 'month' => $d->format('Y-m')];
            }
        }
        // 1.1.14: "10/2026" (mês/ano), "dia 15/10/2026" (um dia), "em 2025" / "de 2025" / "no ano de 2025" (o ano inteiro)
        if (preg_match('/(?<![\d\/])(\d{1,2})\/((?:19|20)\d{2})\b/u', $n, $mm) && (int) $mm[1] >= 1 && (int) $mm[1] <= 12) {
            $d = CarbonImmutable::create((int) $mm[2], (int) $mm[1], 1);

            return ['from' => $d->toDateString(), 'to' => $d->endOfMonth()->toDateString(), 'label' => 'em '.Months::NAMES[(int) $mm[1] - 1].'/'.$mm[2], 'month' => $d->format('Y-m')];
        }
        if (preg_match('/(?<![\d\/])(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?(?![\d\/])/u', $n, $dd) && checkdate((int) $dd[2], (int) $dd[1], isset($dd[3]) && $dd[3] !== '' ? (int) (strlen($dd[3]) === 2 ? '20'.$dd[3] : $dd[3]) : (int) $today->format('Y'))) {
            $d = CarbonImmutable::create(isset($dd[3]) && $dd[3] !== '' ? (int) (strlen($dd[3]) === 2 ? '20'.$dd[3] : $dd[3]) : (int) $today->format('Y'), (int) $dd[2], (int) $dd[1]);
            if ((! isset($dd[3]) || $dd[3] === '') && $d->gt($today)) {
                $d = $d->subYear();
            }

            return ['from' => $d->toDateString(), 'to' => $d->toDateString(), 'label' => 'em '.$d->format('d/m/Y')];
        }
        if (preg_match('/\b(?:em|de|do ano de|no ano de|ano de|do ano|no ano|ano)\s+((?:19|20)\d{2})\b/u', $n, $yy)) {
            $d = CarbonImmutable::create((int) $yy[1], 1, 1);

            return ['from' => $d->toDateString(), 'to' => $d->endOfYear()->toDateString(), 'label' => 'em '.$yy[1]];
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
        $strip = '/\b(hoje|ontem|anteontem|(n?esta|n?essa|na|da|desta|dessa) semana|(do|deste|desse|neste|nesse) (mes|ano|dia)|semana passada|(n?este|n?esse|no) mes|mes passado|ultimo mes|mes anterior|(n?este|n?esse|no) ano|ano todo|ate agora|ate hoje|total|no total|ao todo|por favor|'
            .'(em|de|no mes de|do mes de|mes de) ('.implode('|', array_map(fn ($m) => Str::ascii($m), Months::NAMES)).'))\b/u';
        // 1.1.14: anos, datas e o "de 2026" não são descrição ("Quanto gastei em outubro de 2026?" não filtra por "2026")
        $n = preg_replace('/\b(?:de|do|em|no|ano)?\s*(?:19|20)\d{2}\b|\b\d{1,2}\/\d{1,2}(?:\/\d{2,4})?\b|\b\d{1,2}\/(?:19|20)\d{2}\b/u', ' ', $n) ?? $n;
        $q = trim(preg_replace('/\s+/', ' ', preg_replace($strip, ' ', $n) ?? '') ?? '');
        if (! preg_match('/\b(?:de|com|em|no|na|nos|nas|pra|para|do|da)\s+([a-z0-9][a-z0-9 ]{1,40})$/u', $q, $m)) {
            return [null, null];
        }
        $term = trim(preg_replace('/^(o|a|os|as|um|uma|meu|minha|meus|minhas)\s+/u', '', $m[1]) ?? '');
        if ($term === '' || preg_match('/^\d/u', $term) || preg_match('/^(despesas?|gastos?|receitas?|entradas?|dinheiro|reais|tudo|mim|voce|mes|semana|ano|dia|periodo)$/u', $term)) {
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

    /** Padrões de período personalizado (servem para o texto normalizado e para o original, com acentos). */
    private const RANGE_FULL = '/\b(?:(?:de|do dia|entre|entre o dia|entre os dias|dia|dos dias)\s+)?(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\s+(?:a|[aá]t[eé]|e|ao)\s+(?:o dia\s+|dia\s+)?(?:(hoje)|(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?)\b/iu';

    private const RANGE_SINCE = '/\b(?:desde|a partir de)\s+(?:o dia\s+|dia\s+)?(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?/iu';

    private const RANGE_LAST = '/\b(?:(?:n|d)?(?:o|a)s\s+)?(?:[uú]ltim[oa]s|passad[oa]s)\s+(\d{1,3}|dois|duas|tr[eê]s|quatro|cinco|seis|sete|oito|nove)\s+(dias|semanas)\b/iu';

    /**
     * 1.1.11 — período personalizado: "de 01/11 a 15/11", "entre 10/11 e 20/11", "de 05/11 até hoje", "desde 10/11",
     * "últimos 15 dias", "últimas 2 semanas". Até 366 dias; datas sem ano no futuro são do ano anterior.
     *
     * @return array{from:string,to:string,label:string,custom:bool}|null
     */
    public function customPeriod(string $n, CarbonImmutable $today): ?array
    {
        $day = function (string $d, string $m, ?string $y) use ($today): ?CarbonImmutable {
            $year = $y ? ((int) $y < 100 ? 2000 + (int) $y : (int) $y) : (int) $today->format('Y');
            if (! checkdate((int) $m, (int) $d, $year)) {
                return null;
            }
            $dt = CarbonImmutable::create($year, (int) $m, (int) $d);

            return ! $y && $dt->gt($today) ? $dt->subYear() : $dt;
        };
        if (preg_match(self::RANGE_FULL, $n, $m)) {
            $from = $day($m[1], $m[2], $m[3] ?? null);
            $to = ! empty($m[4]) ? $today : $day($m[5] ?? '', $m[6] ?? '', $m[7] ?? null);
            if ($from && $to && empty($m[3]) && empty($m[7]) && $to->lt($from) && $from->subYear()->lte($to)) {
                $from = $from->subYear();   // "de 20/12 a 10/01" em janeiro
            }
            if ($from && $to) {
                [$from, $to] = $from->gt($to) ? [$to, $from] : [$from, $to];
                $from = $from->lt($to->subDays(365)) ? $to->subDays(365) : $from;

                return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'custom' => true,
                    'label' => 'de '.$from->format('d/m').' a '.(! empty($m[4]) ? 'hoje' : $to->format('d/m').($to->year !== $today->year || $from->year !== $to->year ? '/'.$to->format('Y') : ''))];
            }
        }
        if (preg_match(self::RANGE_SINCE, $n, $m) && ($from = $day($m[1], $m[2], $m[3] ?? null))) {
            $from = $from->lt($today->subDays(365)) ? $today->subDays(365) : $from;

            return ['from' => $from->toDateString(), 'to' => $today->toDateString(), 'label' => 'desde '.$from->format('d/m'), 'custom' => true];
        }
        if (preg_match(self::RANGE_LAST, $n, $m)) {
            $words = ['dois' => 2, 'duas' => 2, 'tres' => 3, 'três' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7, 'oito' => 8, 'nove' => 9];
            $k = ctype_digit($m[1]) ? (int) $m[1] : ($words[Str::lower($m[1])] ?? 0);
            $days = min(366, max(1, Str::lower($m[2]) === 'semanas' ? $k * 7 : $k));
            if ($k > 0) {
                return ['from' => $today->subDays($days - 1)->toDateString(), 'to' => $today->toDateString(), 'label' => 'nos últimos '.$days.' dias', 'custom' => true];
            }
        }

        return null;
    }

    /** Retira o período personalizado do texto (para "01/11" e "15 dias" não virarem valor). */
    public static function stripRange(string $s): string
    {
        foreach ([self::RANGE_FULL, self::RANGE_SINCE, self::RANGE_LAST] as $re) {
            $s = preg_replace($re, ' ', $s) ?? $s;
        }

        return $s;
    }

    /** A mensagem cita um período (hoje, semana, mês, mês pelo nome, ano ou período personalizado)? */
    public function periodMentioned(string $n, CarbonImmutable $today): bool
    {
        return $this->customPeriod($n, $today) !== null
            || (bool) preg_match('/\b(hoje|ontem|anteontem|semana|mes|ano|'.implode('|', array_map(fn ($m) => Str::ascii($m), Months::NAMES)).')\b/u', $n);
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

    /** Valor (em centavos) citado num texto livre, ou null. */
    public function amountIn(string $text): ?int
    {
        $v = $this->amount(PtText::prepare($text)['text']);

        return $v[0] ?? null;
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
        // palavras repetidas ("energia de outubro … 15 de outubro") aparecem uma vez só
        $seen = [];
        $keep = array_values(array_filter($keep, function ($w) use (&$seen) {
            $k = Str::lower(Str::ascii($w));

            return isset($seen[$k]) ? false : ($seen[$k] = true);
        }));
        $d = trim(implode(' ', $keep));

        return $d === '' ? '' : Str::ucfirst(Str::limit($d, 120, ''));
    }
}
