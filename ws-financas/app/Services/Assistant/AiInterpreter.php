<?php

namespace App\Services\Assistant;

use App\Models\UsageCounter;
use App\Services\Ai\AiGateway;
use Carbon\CarbonImmutable;

/**
 * Plano B do interpretador: quando as regras não entendem a mensagem, o Claude extrai os campos
 * em JSON (structured outputs). Resultado da IA SEMPRE passa por confirmação do usuário.
 * Também gera a "Análise do Claude" do fechamento do mês.
 */
class AiInterpreter
{
    /** Funcionalidade e cliente da chamada em andamento (para o registro de consumo). */
    protected string $feature = 'interpretar';

    protected ?string $accountId = null;

    public function __construct(private readonly ?AiGateway $gateway = null) {}

    public function available(): bool
    {
        return config('wsf.ai.mode') !== 'off' && $this->gateway()->available();
    }

    public const INTENTS = ['despesa', 'receita', 'pagar', 'consulta_pagar', 'consulta_receber', 'consulta_gastos', 'consulta_recebido', 'saldo', 'por_categoria', 'resumo',
        'economia', 'maiores_gastos', 'comparar', 'relatorio', 'conversa', 'ajuda', 'desconhecido',
        // 1.1.12 — nunca criam lançamento; a execução é das regras do sistema, sempre com confirmação quando alteram algo
        'corrigir', 'excluir', 'listar', 'dividas', 'posso_gastar', 'orcamento_consulta', 'simular', 'meta_consulta'];

    /**
     * Interpreta a mensagem (1.1.10: linguagem natural, valores por extenso, erros de digitação, datas, forma de pagamento,
     * contexto da conversa). A IA só EXTRAI campos — valores são conferidos com o texto pelo sistema e todos os cálculos
     * são do sistema.
     *
     * @param  list<string>  $companyNames
     * @param  list<array{0:string,1:string}>  $history  últimas trocas (cliente, assistente) desta conversa
     */
    public function interpret(string $accountId, string $text, array $companyNames, CarbonImmutable $today, array $history = [], array $costCenters = []): ?array
    {
        $cats = array_values(array_merge((array) config('wsf.categories.despesa'), (array) config('wsf.categories.receita')));
        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['intent', 'amount', 'date', 'paid', 'description', 'company', 'installments', 'recurring', 'category', 'period', 'ambiguous', 'payment_method', 'cost_center', 'months', 'clarify'],
            'properties' => [
                'intent' => ['type' => 'string', 'enum' => self::INTENTS],
                'category' => ['anyOf' => [['type' => 'string', 'enum' => $cats], ['type' => 'null']], 'description' => 'Categoria do lançamento ou filtro da consulta, ou null'],
                'period' => ['anyOf' => [['type' => 'string', 'enum' => ['hoje', 'ontem', 'semana', 'semana_passada', 'mes', 'mes_passado', 'ano']], ['type' => 'null']], 'description' => 'Período das consultas'],
                'ambiguous' => ['type' => 'boolean', 'description' => 'true se valor, tipo (receita/despesa), empresa ou data não estiverem claros'],
                'clarify' => ['type' => ['string', 'null'], 'description' => 'Se ambiguous, UMA pergunta curta ao cliente para esclarecer; senão null'],
                'amount' => ['type' => ['number', 'null'], 'description' => 'Valor em reais exatamente como dito pelo cliente (por extenso ou algarismos), ex.: 120 ou 39.9; null se não houver'],
                'date' => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-DD (data do gasto/recebimento ou vencimento)'],
                'paid' => ['type' => 'boolean', 'description' => 'true SOMENTE se a frase afirma que já foi pago. false para conta a pagar, "ainda não paguei", "tenho que pagar", "vou pagar", "vence dia X", "venceu", "estou devendo", "em aberto", "atrasada"'],
                'description' => ['type' => 'string', 'description' => 'Descrição curta do lançamento (2 a 5 palavras), sem valor, data ou forma de pagamento'],
                'company' => ['type' => ['string', 'null'], 'description' => 'Nome exato de uma das empresas listadas, ou null'],
                'cost_center' => ['type' => ['string', 'null'], 'description' => 'Centro de custo citado pelo cliente, ou null'],
                'payment_method' => ['anyOf' => [['type' => 'string', 'enum' => ['Pix', 'Cartão de crédito', 'Cartão de débito', 'Cartão', 'Dinheiro', 'Boleto', 'Transferência']], ['type' => 'null']]],
                'installments' => ['type' => ['integer', 'null']],
                'recurring' => ['type' => 'boolean'],
                'months' => ['type' => ['integer', 'null'], 'description' => 'Quantidade de meses em comparações (ex.: últimos 3 meses → 3)'],
            ],
        ];
        $system = "Você é o interpretador do assistente financeiro WS Finanças em Dia (WhatsApp, português do Brasil). Extraia os campos pedidos.\n"
            ."despesa = NOVO gasto (ex.: \"abasteci e paguei 120 no pix, registre\", \"gastei 50 no almoço\", \"comprei um tênis por 89,90\");\n"
            ."receita = dinheiro recebido; pagar = marcar como paga uma conta JÁ CADASTRADA e em aberto (ex.: \"paguei a conta de luz que estava em aberto\").\n"
            ."Na dúvida entre despesa e pagar, prefira despesa. Entenda valores por extenso (\"cento e vinte reais\" = 120; \"trinta e nove e noventa\" = 39.9), "
            ."erros de digitação, abreviações (hj, pgto, cc), datas relativas (hoje, ontem, anteontem, segunda passada) e formas de pagamento (pix, cartão, dinheiro, boleto).\n"
            ."consulta_pagar = contas em aberto/a vencer; consulta_receber = a receber; consulta_gastos = quanto gastou; consulta_recebido = quanto recebeu; saldo; "
            ."por_categoria; resumo = resumo do mês; economia = onde economizar/reduzir despesas/saúde financeira; maiores_gastos; comparar = comparar meses; "
            ."relatorio; conversa = outra pergunta ou análise sobre as finanças do cliente; ajuda = como usar; desconhecido = não é sobre finanças.\n"
            ."corrigir = alterar um lançamento JÁ registrado (valor, categoria, forma de pagamento, data, não pago) — nunca é despesa nova; "
            ."excluir = apagar/cancelar um lançamento já registrado; listar = ver a lista completa de lançamentos; dividas = contas atrasadas, o que está devendo, contas de meses anteriores; "
            ."posso_gastar = quanto ainda pode gastar ou se pode fazer um gasto; orcamento_consulta = limites/orçamentos; simular = o que acontece com o saldo se seguir sugestões; meta_consulta = metas de economia.\n"
            ."Use o histórico para entender perguntas complementares (ex.: \"e no mês passado?\" repete a consulta anterior com outro período).\n"
            .'Nunca invente valores: se o cliente não disse o valor, amount = null. Não responda a pergunta: só extraia os campos.';
        $hist = '';
        foreach (array_slice($history, -4) as [$u, $a]) {
            $hist .= 'Cliente: '.mb_substr($u, 0, 300)."\nAssistente: ".mb_substr($a, 0, 300)."\n";
        }
        $user = 'Hoje é '.$today->toDateString().' ('.['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][$today->dayOfWeek].').'
            .' Empresas do cliente: '.($companyNames ? implode('; ', $companyNames) : 'nenhuma').'.'
            .($costCenters ? ' Centros de custo: '.implode('; ', array_slice($costCenters, 0, 30)).'.' : '')
            .($hist !== '' ? "\nHistórico recente:\n".$hist : "\n")
            .'Mensagem: '.$text;

        $data = $this->call($accountId, $system, $user, 1024, $schema);
        if (! is_array($data) || ! in_array($data['intent'] ?? null, self::INTENTS, true)) {
            return null;
        }

        $periodWord = ['hoje' => 'hoje', 'ontem' => 'ontem', 'semana' => 'semana', 'semana_passada' => 'semana passada', 'mes' => '', 'mes_passado' => 'mes passado', 'ano' => 'este ano'][$data['period'] ?? 'mes'] ?? '';
        $cat = isset($data['category']) && is_string($data['category']) && in_array($data['category'], $cats, true) ? $data['category'] : null;
        $queryIntents = ['consulta_gastos', 'consulta_recebido', 'saldo', 'por_categoria', 'maiores_gastos'];
        $date = isset($data['date']) && is_string($data['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['date']) && checkdate((int) substr($data['date'], 5, 2), (int) substr($data['date'], 8, 2), (int) substr($data['date'], 0, 4))
            ? $data['date'] : null;

        return [
            'intent' => $data['intent'],
            'category' => $cat,
            'term' => null,
            'ai_ambiguous' => (bool) ($data['ambiguous'] ?? false),
            'clarify' => isset($data['clarify']) && is_string($data['clarify']) ? mb_substr(trim(strip_tags($data['clarify'])), 0, 200) : null,
            'period_q' => in_array($data['intent'], $queryIntents, true) ? (new MessageInterpreter)->pastPeriod($periodWord, $today) : null,
            'amount_cents' => isset($data['amount']) && is_numeric($data['amount']) && $data['amount'] > 0 ? (int) round($data['amount'] * 100) : null,
            'date' => $date,
            'date_explicit' => $date !== null,
            'paid' => (bool) ($data['paid'] ?? false),
            'recurring' => (bool) ($data['recurring'] ?? false),
            'installments' => isset($data['installments']) && $data['installments'] >= 2 ? min(120, (int) $data['installments']) : null,
            'description' => mb_substr(trim(strip_tags((string) ($data['description'] ?? ''))), 0, 120),
            'company_hint' => ($data['company'] ?? null) ?: null,
            'cost_center_hint' => isset($data['cost_center']) && is_string($data['cost_center']) && $data['cost_center'] !== '' ? mb_substr($data['cost_center'], 0, 80) : null,
            'payment_method' => $data['payment_method'] ?? null,
            'months' => isset($data['months']) && is_numeric($data['months']) ? max(2, min(12, (int) $data['months'])) : null,
            'period' => null,
            'raw' => $text,
            'ai' => true,
        ];
    }

    /**
     * Texto livre escrito pela IA (orientações, conversa). Contabilizado por cliente e fornecedor como as demais chamadas.
     *
     * @return array{text:string}|null
     */
    public function compose(string $accountId, string $system, string $user, string $feature = 'orientar', int $maxTokens = 700): ?array
    {
        $text = $this->call($accountId, $system, $user, $maxTokens, null, $feature);

        return is_string($text) && $text !== '' ? ['text' => $text] : null;
    }

    /** Classifica a categoria de um lançamento quando as regras não reconhecem a descrição (resposta restrita à lista). */
    public function categorize(string $accountId, string $description, string $type, array $categories): ?string
    {
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['category'],
            'properties' => ['category' => ['type' => 'string', 'enum' => array_values($categories)]]];
        $data = $this->call($accountId, 'Classifique o lançamento financeiro de um brasileiro em uma das categorias da lista. Responda só o campo pedido.',
            'Tipo: '.$type."\nDescrição: ".mb_substr($description, 0, 200), 200, $schema, 'categorizar');
        $cat = is_array($data) ? ($data['category'] ?? null) : null;

        return is_string($cat) && in_array($cat, $categories, true) ? $cat : null;
    }

    /** Análise do fechamento em linguagem simples (substitui o "Pedir análise ao Claude" do painel original). */
    public function analysis(string $accountId, string $prompt): ?string
    {
        return $this->call($accountId, null, $prompt, 2000, null, 'analise');
    }

    protected function call(string $accountId, ?string $system, string $user, int $maxTokens, ?array $schema, string $feature = 'interpretar'): mixed
    {
        if (! $this->available()) {
            return null;
        }
        $this->feature = $feature;
        $this->accountId = $accountId;
        $r = $this->send($system, $user, $maxTokens, $schema);
        if ($r === null) {
            return null;
        }
        UsageCounter::bump($accountId, ['ai_calls' => 1, 'ai_input_tokens' => $r['input_tokens'], 'ai_output_tokens' => $r['output_tokens']]);
        if (in_array($r['stop_reason'], ['refusal', 'max_tokens'], true)) {
            return null;
        }
        $text = $r['text'];

        return $schema ? json_decode($text, true) : trim($text);
    }

    /**
     * Envio ao fornecedor de IA configurado (principal → secundário), pelo AiGateway — único ponto com rede;
     * substituível em testes.
     *
     * @return array{text: string, input_tokens: int, output_tokens: int, stop_reason: ?string}|null
     */
    protected function send(?string $system, string $user, int $maxTokens, ?array $schema): ?array
    {
        return $this->gateway()->chat($this->feature, $this->accountId, $system, $user, $maxTokens, $schema);
    }

    private function gateway(): AiGateway
    {
        return $this->gateway ?? app(AiGateway::class);
    }
}
