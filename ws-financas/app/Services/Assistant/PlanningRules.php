<?php

namespace App\Services\Assistant;

use App\Core\Support\Months;
use App\Services\CategoryGuesser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * 1.1.12 — regras (sem IA, sem custo) para o que NUNCA pode virar lançamento:
 * correções, exclusões, listas completas, continuação de listas, dívidas, orçamentos (limites), "quanto posso gastar",
 * simulações, metas, perguntas ao consultor e preferências. Também cobre a linguagem informal ("qto", "oq", "tô",
 * "dá pra"). Só identifica a intenção e extrai campos; quem decide e calcula é o assistente/sistema.
 */
final class PlanningRules
{
    public function __construct(private readonly MessageInterpreter $mi) {}

    /** @return array<string,mixed>|null campos a mesclar na interpretação (com 'intent'), ou null */
    public function detect(string $n, string $raw, CarbonImmutable $today, ?string $method = null): ?array
    {
        // ---------------------------------------------------------------- continuação de listas
        if (preg_match('/^(ver mais|mais|mostra mais|mostre mais|manda mais|continua|continue|continuar|proxima|proxima pagina|proximos|o resto|mostra o resto|mostre o resto|mostra o restante|mostre o restante|manda o resto|manda o restante|restante|e o resto|e os outros|mostra os outros)$/u', $n)) {
            return ['intent' => 'mais', 'all' => false];
        }
        if (preg_match('/^(mostra|mostre|manda|mande|ver|quero ver|lista|liste)? ?(tudo|todos|todas|a lista toda|a lista completa|lista completa|completo|completa)$/u', $n)) {
            return ['intent' => 'mais', 'all' => true];
        }

        $amount = $this->amount($raw);
        $category = $this->category($n);

        // ---------------------------------------------------------------- correções (nunca criam lançamento)
        $fix = '(corrige|corrija|corrigir|corrigi|corrijam|conserte|conserta|consertar|arruma|arrume|arrumar|ajusta|ajuste|ajustar|altera|altere|alterar|muda|mude|mudar|troca|troque|trocar|edita|edite|editar|atualiza|atualize|atualizar)';
        $launchVerb = (bool) preg_match('/\b(paguei|pagamos|gastei|gastamos|comprei|compramos|recebi|recebemos|abasteci|botei|coloquei)\b/u', $n);
        if (preg_match('/\b(nao foi pag[oa]|ainda nao (foi )?pag[oa]|nao (esta|ta|to) pag[oa]|nao paguei (ainda )?(a|o)?|marca\w* como (nao paga|em aberto|aberta)|desmarca\w* (o )?pagamento|reabr\w*)\b/u', $n)
            && ! preg_match('/\?$/', trim($raw))
            // 1.1.13: "não paguei a energia de 250" (com valor) é uma conta nova em aberto, não correção de uma existente
            && ! ($amount && preg_match('/\b(ainda )?nao paguei\b/u', $n))) {
            return ['intent' => 'corrigir', 'field' => 'pago', 'value' => false, 'term' => $this->term($n, 'pago'), 'target_date' => $this->dateHint($n, $today), 'amount_cents' => null];
        }
        if (preg_match('/^(por favor )?'.$fix.' (o|a|os|as|esse|essa|este|esta|isso|meu|minha|ultimo|ultima|valor|categoria|forma|data|descricao|lancamento|gasto|despesa|receita|para|pra)\b|\b(errei|me enganei|o certo (e|era|foi)|o correto (e|era|foi)|valor (correto|certo)|foi na verdade)\b|\b'.$fix.' (o |a )?(valor|categoria|forma|data|descricao|ultimo|ultima|lancamento|gasto|despesa|receita|esse|essa|este|esta)\b|^na verdade\b|\b'.$fix.' (pra|para) (r\$ ?)?\d/u', $n)
            // 1.1.13: "muda meu limite de lazer para 600" altera o LIMITE (orçamento), não um lançamento
            && ! preg_match('/\b(limite|orcamento|teto)\b/u', $n)) {
            $field = match (true) {
                (bool) preg_match('/\b(forma de pagamento|pagamento para|pagamento pra|(para|pra|no|em) (pix|cartao|dinheiro|boleto|debito|credito|transferencia))\b/u', $n) && ! $amount => 'forma',
                (bool) preg_match('/\bcategoria\b/u', $n) => 'categoria',
                (bool) preg_match('/\b(data|dia)\b/u', $n) && ! $amount => 'data',
                (bool) preg_match('/\b(descricao|nome)\b/u', $n) && ! $amount => 'descricao',
                default => 'valor',
            };
            if ($field === 'valor' && ! $amount && ! preg_match('/\b(errei|na verdade)\b/u', $n)) {
                $field = 'valor';
            }

            if ($field === 'valor' && ! $amount && $method !== null && preg_match('/\b(pagamento|pago|paguei|forma)\b/u', $n)) {
                $field = 'forma';   // "troque o pagamento do mercado para pix" (o "pix" já foi reconhecido no pré-processamento)
            }

            return ['intent' => 'corrigir', 'field' => $field, 'amount_cents' => $amount, 'value' => $field === 'forma' && $method !== null ? $method : $this->fieldValue($field, $n, $raw, $today),
                'term' => $this->term($n, $field), 'target_date' => $this->dateHint($n, $today)];
        }

        // ---------------------------------------------------------------- exclusão (sempre confirmada)
        if (preg_match('/\b(apaga|apague|apagar|exclui|exclua|excluir|deleta|delete|deletar|remove|remova|remover|cancela|cancele|cancelar|estorna|estorne|estornar|tira|tire|tirar|desconsidera|desconsidere)\b.*\b(gasto|despesa|receita|entrada|lancamento|conta|pagamento|compra|esse|essa|isso|ultimo|ultima)\b/u', $n) && ! $launchVerb
            && ! preg_match('/\b(limite|orcamento|meta|alerta|lembrete|aviso)\b/u', $n)) {
            return ['intent' => 'excluir', 'term' => $this->term($n, 'excluir'), 'target_date' => $this->dateHint($n, $today), 'amount_cents' => $amount,
                'last' => (bool) preg_match('/\b(esse|essa|isso|este|esta|ultimo|ultima)\b/u', $n) && $this->term($n, 'excluir') === null];
        }

        // ---------------------------------------------------------------- preferências (ativar/desativar recursos opcionais)
        if (! $amount && preg_match('/\b(ativa|ative|ativar|desativa|desative|desativar|liga|ligue|ligar|desliga|desligue|desligar|habilita|habilite|habilitar|desabilita|desabilite|desabilitar|para de|parar de|pare de|nao quero (mais )?receber|quero receber|me avisa|me avise|me lembra|me lembre)\b/u', $n)
            && preg_match('/\b(alert\w*|avis\w*|lembr\w*|notific\w*|consultor\w*|consultoria|relatorio\w*|vencimento|vencer|vence)\b/u', $n)) {
            $on = ! preg_match('/\b(desativ\w*|deslig\w*|desabilit\w*|para de|parar de|pare de|nao quero)\b/u', $n);
            $key = match (true) {
                (bool) preg_match('/\b(antes do vencimento|antes de vencer|dias antes|vencimento|vencer|vence)\b/u', $n) => 'due_reminders',
                (bool) preg_match('/\b(atrasad\w*|vencid\w*)\b/u', $n) => 'overdue_alerts',
                (bool) preg_match('/\b(divida\w*|meses anteriores)\b/u', $n) => 'debt_summary',
                (bool) preg_match('/\b(receber|recebimento\w*)\b/u', $n) => 'receivable_alerts',
                (bool) preg_match('/\b(saldo|risco|comprometid\w*)\b/u', $n) => 'risk_alerts',
                (bool) preg_match('/\b(meta|metas|objetivo\w*)\b/u', $n) => 'goal_alerts',
                (bool) preg_match('/\b(limite\w*|orcamento\w*)\b/u', $n) => 'budget_alerts',
                (bool) preg_match('/\bconsult\w*\b/u', $n) => 'consultant',
                (bool) preg_match('/\brelatorio\w* semana\w*|\bsemanal\b/u', $n) => 'weekly_report',
                (bool) preg_match('/\brelatorio\w* mensa\w*|\bmensal\b/u', $n) => 'monthly_report',
                default => 'all_alerts',
            };
            $days = preg_match('/\b(\d{1,2}) dias? antes\b/u', $n, $m) ? (int) $m[1] : null;

            return ['intent' => 'preferencia', 'pref' => $key, 'on' => $on, 'days' => $days];
        }

        // ---------------------------------------------------------------- orçamento / limites
        $limitWord = '(limite|orcamento|teto|maximo|no maximo|ate|so|somente|apenas)';
        if (preg_match('/\b(retir\w*|remov\w*|tir\w*|apag\w*|exclu\w*|cancel\w*|acab\w* com|sem)\b.{0,20}\b(limite|orcamento|teto)\b/u', $n)) {
            return ['intent' => 'orcamento_remover', 'category' => $category, 'general' => ! $category, 'month_only' => $this->monthOnly($n), 'amount_cents' => null];
        }
        if ($amount && ! $launchVerb && ! str_contains($raw, '?') && (
            preg_match('/\b(quero|vou|pretendo|preciso|desejo|posso|minha meta|meu limite|meu orcamento|limite|orcamento|teto)\b.{0,40}\b(gastar|gasto|gastos|despesas?)\b.{0,30}\b(no maximo|ate|maximo|so|limite)\b/u', $n)
            || preg_match('/\b(no maximo|limite de|teto de|orcamento de)\b/u', $n) && preg_match('/\b(gastar|gasto|gastos|despesas?|com|de|para|pra|mes|mensal)\b/u', $n)
            || preg_match('/\b(aument\w*|diminu\w*|reduz\w*|mud\w*|alter\w*|ajust\w*|coloc\w*|defin\w*|cri\w*|bot\w*|pon\w*)\b.{0,30}\b(limite|orcamento|teto)\b/u', $n)
            || ($category && preg_match('/^[a-z ]{3,30} (so|ate|no maximo|maximo) (r\$ ?)?\d/u', $n))
            || preg_match('/\b(limite|orcamento|teto)\b( (geral|total|mensal|de gastos?|das despesas))?( (do|deste|para o|pro|neste) mes)?( (geral|total))? (e|sera|vai ser|fica|ficara|seja|=)\s*(de )?(r\$ ?)?\d/u', $n)
        ) && ! preg_match('/\b(economiz\w*|guardar|juntar|poupar)\b/u', $n)) {
            return ['intent' => 'orcamento_definir', 'category' => $category, 'general' => ! $category, 'amount_cents' => $amount, 'month_only' => $this->monthOnly($n),
                'budget_month' => $this->budgetMonth($n, $today)];
        }
        if (preg_match('/\b(meus limites|meu limite|meus orcamentos|meu orcamento|limite de|limites|orcamento)\b/u', $n) && ! $amount) {
            return ['intent' => 'orcamento_consulta', 'category' => $category, 'amount_cents' => null];
        }

        // ---------------------------------------------------------------- metas financeiras
        if ($amount && ! str_contains($raw, '?') && preg_match('/\b(quero|vou|pretendo|preciso|meta|objetivo|plano)\b.{0,30}\b(economiz\w*|guardar|juntar|poupar|reserva\w*|quitar|pagar (todas )?(as )?(minhas )?dividas)\b/u', $n)) {
            $kind = match (true) {
                (bool) preg_match('/\b(todo mes|por mes|mensal\w*|ao mes|cada mes)\b/u', $n) && (bool) preg_match('/\b(economiz\w*|guardar|poupar)\b/u', $n) => 'economia_mensal',
                (bool) preg_match('/\breserva\b/u', $n) => 'reserva',
                (bool) preg_match('/\b(quitar|dividas?)\b/u', $n) => 'quitar_dividas',
                default => 'juntar',
            };

            return ['intent' => 'meta_definir', 'goal_kind' => $kind, 'amount_cents' => $amount, 'goal_name' => $this->goalName($n, $kind), 'deadline' => $this->deadline($n, $today)];
        }
        if ($amount && preg_match('/\b(guardei|separei|reservei|depositei|juntei|coloquei|apliquei)\b.*\b(meta|reserva|viagem|objetivo|poupanca|guardar|juntar)\b|\b(guardei|separei|reservei|juntei)\b/u', $n)) {
            return ['intent' => 'meta_aporte', 'amount_cents' => $amount, 'goal_term' => $this->goalTerm($n)];
        }
        if (preg_match('/\b(minhas metas|minha meta|metas|objetivos?|quanto (ja )?(guardei|juntei)|como (esta|estao|anda|andam) (a |as |minha |minhas )?metas?)\b/u', $n) && ! $amount) {
            return ['intent' => 'meta_consulta', 'amount_cents' => null];
        }

        // ---------------------------------------------------------------- "posso gastar?" / "quanto posso gastar?"
        if (preg_match('/\b(posso|da pra|daria pra|consigo|devo|vale a pena) (gastar|comprar|torrar|usar|pagar)\b/u', $n) && $amount) {
            $desc = trim(preg_replace('/^.*\b(numa|num|em uma|em um|com|de|no|na|para|pra)\s+/u', '', CategoryGuesser::norm(MessageInterpreter::stripRange($n))) ?? '');

            return ['intent' => 'posso_gastar', 'amount_cents' => $amount, 'category' => $category ?? (CategoryGuesser::find($n) ?: null), 'term' => Str::limit($desc, 40, ''), 'per_day' => false];
        }
        if (preg_match('/\b(quanto|qto|qnto|qual valor|o que) (ainda |mais )?(eu )?(posso|consigo|da pra|tenho pra|tenho para|sobra pra|sobra para) (gastar|usar|torrar)\b|\b(quanto (ainda )?(me )?resta (pra|para) gastar|disponivel para gastar|disponivel pra gastar)\b/u', $n)) {
            return ['intent' => 'posso_gastar', 'amount_cents' => null, 'category' => $category, 'per_day' => (bool) preg_match('/\b(por dia|ao dia|diario|cada dia|diariamente)\b/u', $n), 'term' => null];
        }

        // ---------------------------------------------------------------- simulação ("se eu seguir as sugestões…")
        if (preg_match('/\b(se eu|caso eu|se a gente|e se)\b.{0,40}\b(seguir|fizer|aplicar|reduzir|cortar|diminuir|economizar|adotar)\b/u', $n)
            || preg_match('/\bseguindo (as|essas|suas) (sugest\w*|dicas?)\b/u', $n)) {
            return ['intent' => 'simular', 'amount_cents' => $amount, 'category' => $category];
        }

        // ---------------------------------------------------------------- consultor (perguntas sobre a situação)
        if (! $amount || str_contains($raw, '?')) {
            $topic = match (true) {
                (bool) preg_match('/\b(vou conseguir|consigo|da pra|vai dar pra|vai dar para) pagar (todas |minhas |as )*(minhas )?contas\b/u', $n) => 'pagar_contas',
                (bool) preg_match('/\b(o que|oque|oq) (eu )?(devo|preciso) priorizar|\bprioridade\w*|\bpriorizar\b/u', $n) => 'priorizar',
                (bool) preg_match('/\bquanto (eu )?(preciso|tenho que|teria que) (ganhar|receber|faturar)\b/u', $n) => 'ganhar',
                (bool) preg_match('/\bquanto (eu )?(preciso|tenho que|devo|deveria) (economizar|guardar|poupar|cortar|reduzir)\b/u', $n) => 'quanto_economizar',
                (bool) preg_match('/\b(qual|que) categoria (esta|ta|que) (consumindo|gastando|pesando|levando)\b|\bcategoria (que )?(mais )?(consome|pesa|gasta)\b/u', $n) => 'categoria_mais',
                default => null,
            };
            if ($topic) {
                return ['intent' => 'consultor', 'topic' => $topic, 'amount_cents' => null];
            }
        }

        // ---------------------------------------------------------------- dívidas e atrasos
        if (preg_match('/\b(o que|oque|oq|quanto|qto) (eu )?(to|tou|estou|ando|tamo|estamos) devendo\b|\b(minhas dividas|meus debitos|dividas antigas|dividas|contas antigas|contas de meses anteriores|meses anteriores|contas em atraso|contas atrasadas|conta atrasada|algo atrasado|alguma conta atrasada|tem conta atrasada|tem atraso|estou devendo|to devendo|tou devendo|devo quanto|quanto devo)\b/u', $n) && ! $amount) {
            return ['intent' => 'dividas', 'amount_cents' => null];
        }

        // ---------------------------------------------------------------- listas completas (sem limite de 8)
        if (preg_match('/\b(todas|todos|tudo|lista|listar|liste|listagem|relacao|detalhad\w*|detalhes|um por um|uma por uma)\b/u', $n)
            && preg_match('/\b(receitas?|entradas?|recebimentos?|despesas?|gastos?|lancamentos?|contas?|pagamentos?|dividas?)\b/u', $n) && ! $amount
            && ! preg_match('/\b(por categoria|categorias|maior\w*)\b/u', $n)) {
            $kind = match (true) {
                (bool) preg_match('/\b(atrasad\w*|vencid\w*|em atraso)\b/u', $n) => 'atrasadas',
                (bool) preg_match('/\b(a receber|para receber|pra receber)\b/u', $n) => 'a_receber',
                (bool) preg_match('/\b(receitas?|entradas?|recebimentos?|recebid\w*)\b/u', $n) => 'receitas',
                (bool) preg_match('/\b(a pagar|para pagar|pra pagar|em aberto|pendentes?|abert\w*)\b/u', $n) => 'a_pagar',
                (bool) preg_match('/\b(contas pagas|pagas|pagos|ja paguei|quitad\w*)\b/u', $n) => 'pagas',
                (bool) preg_match('/\b(recorrentes?|fixas?|fixos|todo mes|mensais)\b/u', $n) => 'recorrentes',
                (bool) preg_match('/\blancamentos?\b/u', $n) => 'todos',
                default => 'despesas',
            };
            $method = null;
            foreach (\App\Services\Assistant\PtText::METHODS as $k => $label) {
                if (preg_match('/\b(no|na|por|via|em|com|pelo|pela) '.$k.'\b/u', $n)) {
                    $method = $label;
                    break;
                }
            }

            return ['intent' => 'listar', 'list' => $kind, 'category' => $category, 'method' => $method, 'amount_cents' => null];
        }

        return null;
    }

    public function amount(string $raw): ?int
    {
        $text = MessageInterpreter::stripRange($raw);
        // datas e dias não são valor ("de ontem", "dia 20", "3 dias antes")
        $text = preg_replace('/\b\d{1,2}\/\d{1,2}(\/\d{2,4})?\b|\b\d{1,2}\s*(dias?|meses|mes|vezes|x)\b|\bdia\s+\d{1,2}\b|\b\d{1,3}\s*%/iu', ' ', $text) ?? $text;

        return $this->mi->amountIn($text);
    }

    /** Categoria citada pelo nome ou palavra-chave ("lazer", "alimentação", "mercado", "festa"). */
    public function category(string $n): ?string
    {
        if (! function_exists('app') || ! app()->bound('config')) {
            return null;   // testes unitários sem a aplicação (sem configuração carregada)
        }
        $cats = array_values(array_unique(array_merge((array) config('wsf.categories.despesa'),
            (array) config('wsf.categories_by_person.pf.despesa'), (array) config('wsf.categories_by_person.pj.despesa'))));
        foreach ($cats as $c) {
            if (preg_match('/\b'.preg_quote(trim(CategoryGuesser::norm($c)), '/').'\b/u', $n)) {
                return $c;
            }
        }
        // "com lazer", "de alimentacao", "em mercado"
        // todas as ocorrências ("no maximo 800 com mercado": a primeira, "no maximo", não é categoria)
        if (preg_match_all('/\b(com|de|em|para|pra|no|na)\s+([a-z]{3,}(?: [a-z]{3,})?)/u', $n, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                if (preg_match('/^(maximo|minimo|mes|limite|orcamento|teto|gastos?|despesas?)\b/u', $m[2])) {
                    continue;
                }
                $hit = CategoryGuesser::find($m[2]) ?: CategoryGuesser::find(explode(' ', $m[2])[0]);
                if ($hit && $hit !== 'Outros') {
                    return $hit;
                }
            }
        }
        if (preg_match('/^([a-z]{3,}) (so|ate|no maximo|maximo|limite)\b/u', $n, $m)) {
            $hit = CategoryGuesser::find($m[1]);

            return $hit && $hit !== 'Outros' ? $hit : null;
        }

        return null;
    }

    /**
     * 1.1.14 — alcance da alteração do limite: true = só um mês ("só este mês", "somente para dezembro", "apenas em
     * dezembro", "este mês"); false = recorrente ("todo mês", "mensalmente", "por mês", "a partir de agora");
     * null = não disse (o assistente decide ou pergunta). "somente/só/apenas" + mês prevalece sobre o nome "limite mensal".
     */
    private function monthOnly(string $n): ?bool
    {
        $months = $this->monthsRe();
        $only = '(so|somente|apenas|exclusivamente|unicamente)';
        if (preg_match('/\b'.$only.'\s+((no|o|para o|pro|neste|nesse|este|esse|em|de|para|pra|durante|mes de|no mes de|para o mes de|pro mes de)\s+)*('.$months.'|(este|esse|neste|nesse|deste|desse) mes)\b/u', $n)
            || preg_match('/\b('.$months.'|(este|esse|neste|nesse) mes)\s+'.$only.'\b/u', $n)) {
            return true;
        }
        $recurring = (bool) preg_match('/\b(por mes|todo mes|todos os meses|mensal|mensalmente|cada mes|ao mes|a partir (de agora|de hoje|deste mes|do proximo mes)|daqui (pra|para) frente|sempre|recorrente|permanente)\b/u', $n);
        $thisMonth = (bool) preg_match('/\b(este|esse|neste|nesse|deste|desse) mes\b|\b(em|para|pra|de) ('.$months.')\b/u', $n);
        if ($recurring && ! $thisMonth) {
            return false;
        }
        if ($thisMonth && ! $recurring) {
            return true;
        }

        return null;   // não disse — ou disse as duas coisas
    }

    /** Mês citado para um limite só de um mês ("somente para janeiro" → 2027-01 em dezembro de 2026). */
    public function budgetMonth(string $n, CarbonImmutable $today): string
    {
        foreach (Months::NAMES as $i => $name) {
            if (preg_match('/\b'.Str::ascii($name).'\b/u', $n)) {
                $d = CarbonImmutable::create((int) $today->format('Y'), $i + 1, 1);

                return ($d->format('Y-m') < $today->format('Y-m') ? $d->addYear() : $d)->format('Y-m');
            }
        }

        return $today->format('Y-m');
    }

    private function monthsRe(): string
    {
        return implode('|', array_map(fn ($m) => Str::ascii($m), Months::NAMES));
    }

    /** Descrição do lançamento alvo ("o estacionamento", "o gasto com combustível de ontem", "a energia"). */
    private function term(string $n, string $field): ?string
    {
        $s = ' '.$n.' ';
        $s = preg_replace('/\b(corrig\w*|corrij\w*|conserta\w*|arrum\w*|ajust\w*|alter\w*|mud\w*|troc\w*|edit\w*|atualiz\w*|apag\w*|exclu\w*|delet\w*|remov\w*|cancel\w*|tir\w*|estorn\w*|reabr\w*|marca\w*|desmarca\w*)\b/u', ' ', $s) ?? $s;
        $s = preg_replace('/\b(nao foi pag[oa]|ainda nao|foi pag[oa]|nao esta pag[oa]|nao ta pag[oa]|nao paguei|como nao paga|como em aberto|em aberto|ainda|pagamento)\b/u', ' ', $s) ?? $s;
        $s = preg_replace('/\b(para|pra|por) (r\$ ?)?\d.*$|\b(r\$ ?)?\d+([.,]\d+)?( mil)?( reais| real)?\b/u', ' ', $s) ?? $s;
        $s = preg_replace('/\b(a forma de pagamento|forma de pagamento|a categoria|categoria|o valor|valor|a data|data|a descricao|descricao) (d[oa]s?|para|pra)?\b/u', ' ', $s) ?? $s;
        $s = preg_replace('/\b(para|pra) (pix|cartao|dinheiro|boleto|debito|credito|transferencia)\b.*$|\b(para|pra) [a-z ]+$/u', ' ', $field === 'categoria' || $field === 'forma' || $field === 'descricao' ? $s : $s) ?? $s;
        $s = preg_replace('/\b(hoje|ontem|anteontem|(de|do|em|no) ('.$this->monthsRe().')|(d?esta|d?essa|na) semana|(d?este|d?esse|no) mes|mes passado)\b/u', ' ', $s) ?? $s;
        $s = preg_replace('/\b(o|a|os|as|um|uma|meu|minha|esse|essa|este|esta|isso|ultimo|ultima|lancamento|gasto|gastos|despesa|receita|entrada|conta|compra|de|do|da|com|no|na|em|que|foi|era|e|errei|me enganei|na verdade|certo|correto|eu|por favor|favor|valor|reais|real|ja|nao|registrei|lancei|anotei)\b/u', ' ', $s) ?? $s;
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');

        return mb_strlen($s) >= 3 ? $s : null;
    }

    /** "de ontem", "de hoje", "de outubro" → filtro de data do lançamento alvo. @return array{from:string,to:string}|null */
    private function dateHint(string $n, CarbonImmutable $today): ?array
    {
        if (preg_match('/\banteontem\b/u', $n)) {
            return ['from' => $today->subDays(2)->toDateString(), 'to' => $today->subDays(2)->toDateString()];
        }
        if (preg_match('/\bontem\b/u', $n)) {
            return ['from' => $today->subDay()->toDateString(), 'to' => $today->subDay()->toDateString()];
        }
        if (preg_match('/\bhoje\b/u', $n)) {
            return ['from' => $today->toDateString(), 'to' => $today->toDateString()];
        }
        if ($m = $this->monthNamed($n, $today)) {
            return ['from' => $m.'-01', 'to' => CarbonImmutable::parse($m.'-01')->endOfMonth()->toDateString(), 'month' => $m];
        }

        return null;
    }

    /** "de outubro" → "2026-10" (mês no futuro = ano anterior). */
    public function monthNamed(string $n, CarbonImmutable $today): ?string
    {
        foreach (Months::NAMES as $i => $name) {
            if (preg_match('/\b'.Str::ascii($name).'\b/u', $n)) {
                $d = CarbonImmutable::create((int) $today->format('Y'), $i + 1, 1);

                return ($d->gt($today) ? $d->subYear() : $d)->format('Y-m');
            }
        }

        return null;
    }

    private function fieldValue(string $field, string $n, string $raw, CarbonImmutable $today): mixed
    {
        return match ($field) {
            'forma' => (function () use ($n) {
                foreach (PtText::METHODS as $k => $label) {
                    if (preg_match('/\b(para|pra|no|em|por) '.$k.'\b/u', $n)) {
                        return $label;
                    }
                }
                foreach (['credito' => 'Cartão de crédito', 'debito' => 'Cartão de débito'] as $k => $label) {
                    if (str_contains($n, $k)) {
                        return $label;
                    }
                }

                return null;
            })(),
            'categoria' => preg_match('/\b(para|pra|como|em)\s+([a-z ]{3,40})$/u', $n, $m) ? (CategoryGuesser::find(trim($m[2])) ?: null) : null,
            'descricao' => preg_match('/\b(para|pra)\s+(.{3,60})$/u', $n, $m) ? Str::ucfirst(trim($m[2])) : null,
            'data' => preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\b/u', $raw, $m) && checkdate((int) $m[2], (int) $m[1], isset($m[3]) ? ((int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3]) : (int) $today->format('Y'))
                ? CarbonImmutable::create(isset($m[3]) ? ((int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3]) : (int) $today->format('Y'), (int) $m[2], (int) $m[1])->toDateString()
                : (preg_match('/\bontem\b/u', $n) ? $today->subDay()->toDateString() : (preg_match('/\bhoje\b/u', $n) ? $today->toDateString() : null)),
            default => null,
        };
    }

    private function goalName(string $n, string $kind): string
    {
        if (preg_match('/\b(para|pra) (a |o |uma |um |minha |meu )?([a-z ]{3,40})$/u', $n, $m) && ! preg_match('/\b(mes|ano|dezembro|janeiro|dias?|meses)\b/u', $m[3])) {
            return Str::ucfirst(Str::limit(trim($m[3]), 60, ''));
        }

        return \App\Models\FinancialGoal::KINDS[$kind];
    }

    private function goalTerm(string $n): ?string
    {
        return preg_match('/\b(para|pra|na|no) (a |o |minha |meu )?(meta )?(de |da |do )?([a-z ]{3,40})$/u', $n, $m) ? trim($m[5]) : null;
    }

    /** "até dezembro", "em 10 meses", "até 12/2027" → prazo (fim do mês). */
    private function deadline(string $n, CarbonImmutable $today): ?string
    {
        if (preg_match('/\bem (\d{1,2}) meses\b/u', $n, $m)) {
            return $today->addMonthsNoOverflow((int) $m[1])->endOfMonth()->toDateString();
        }
        if (preg_match('/\bem (um|1) ano\b/u', $n)) {
            return $today->addYear()->endOfMonth()->toDateString();
        }
        if (preg_match('/\bate (o fim de |o final de )?('.$this->monthsRe().')(?: de (\d{4}))?\b/u', $n, $m)) {
            $i = array_search($m[2], array_map(fn ($x) => Str::ascii($x), Months::NAMES), true);
            $d = CarbonImmutable::create(! empty($m[3]) ? (int) $m[3] : (int) $today->format('Y'), $i + 1, 1);
            $d = $d->lt($today->startOfMonth()) ? $d->addYear() : $d;

            return $d->endOfMonth()->toDateString();
        }

        return null;
    }
}
