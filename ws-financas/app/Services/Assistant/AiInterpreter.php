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

    /** @param list<string> $companyNames */
    public function interpret(string $accountId, string $text, array $companyNames, CarbonImmutable $today): ?array
    {
        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['intent', 'amount', 'date', 'paid', 'description', 'company', 'installments', 'recurring', 'category', 'period', 'ambiguous'],
            'properties' => [
                'intent' => ['type' => 'string', 'enum' => ['despesa', 'receita', 'pagar', 'consulta_pagar', 'consulta_receber', 'consulta_gastos', 'consulta_recebido', 'saldo', 'por_categoria', 'resumo', 'desconhecido']],
                'category' => ['anyOf' => [['type' => 'string', 'enum' => array_values(array_merge((array) config('wsf.categories.despesa'), (array) config('wsf.categories.receita')))], ['type' => 'null']],
                    'description' => 'Categoria do lançamento ou filtro da consulta (ex.: "quanto gastei de combustível" → Combustível), ou null'],
                'period' => ['anyOf' => [['type' => 'string', 'enum' => ['hoje', 'ontem', 'semana', 'semana_passada', 'mes', 'mes_passado', 'ano']], ['type' => 'null']], 'description' => 'Período das consultas'],
                'ambiguous' => ['type' => 'boolean', 'description' => 'true se valor, tipo (receita/despesa) ou data não estiverem claros'],
                'amount' => ['type' => ['number', 'null'], 'description' => 'Valor em reais (ex.: 1200.5)'],
                'date' => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-DD (vencimento ou data do pagamento/recebimento)'],
                'paid' => ['type' => 'boolean'],
                'description' => ['type' => 'string'],
                'company' => ['type' => ['string', 'null'], 'description' => 'Nome exato de uma das empresas listadas, ou null'],
                'installments' => ['type' => ['integer', 'null']],
                'recurring' => ['type' => 'boolean'],
            ],
        ];
        $system = "Você interpreta mensagens curtas de WhatsApp de brasileiros sobre finanças e devolve só os campos pedidos.\n"
            ."despesa = conta/gasto; receita = dinheiro recebido; pagar = marcar como paga uma conta já cadastrada (sem valor novo);\n"
            ."consulta_pagar = contas em aberto/a vencer; consulta_receber = a receber; consulta_gastos = quanto gastou; consulta_recebido = quanto recebeu;\n"
            ."saldo = saldo; por_categoria = despesas por categoria; resumo = resumo do mês. Se não for sobre finanças, use desconhecido.\n"
            .'Nunca invente valores nem responda números: só extraia os campos. Na dúvida sobre valor, tipo ou data, marque ambiguous=true.';
        $user = 'Hoje é '.$today->toDateString().'. Empresas do cliente: '.($companyNames ? implode('; ', $companyNames) : 'nenhuma')."\nMensagem: ".$text;

        $data = $this->call($accountId, $system, $user, 1024, $schema);
        if (! is_array($data) || ($data['intent'] ?? 'desconhecido') === 'desconhecido') {
            return null;
        }

        $today_ = $today;
        $periodWord = ['hoje' => 'hoje', 'ontem' => 'ontem', 'semana' => 'semana', 'semana_passada' => 'semana passada', 'mes' => '', 'mes_passado' => 'mes passado', 'ano' => 'este ano'][$data['period'] ?? 'mes'] ?? '';
        $cat = isset($data['category']) && is_string($data['category']) ? $data['category'] : null;
        $queryIntents = ['consulta_gastos', 'consulta_recebido', 'saldo', 'por_categoria'];

        return [
            'intent' => $data['intent'],
            'category' => $cat,
            'term' => null,
            'ai_ambiguous' => (bool) ($data['ambiguous'] ?? false),
            'period_q' => in_array($data['intent'], $queryIntents, true) ? (new MessageInterpreter)->pastPeriod($periodWord, $today_) : null,
            'amount_cents' => isset($data['amount']) && $data['amount'] > 0 ? (int) round($data['amount'] * 100) : null,
            'date' => $data['date'] && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['date']) ? $data['date'] : $today->toDateString(),
            'date_explicit' => true,
            'paid' => (bool) $data['paid'],
            'recurring' => (bool) $data['recurring'],
            'installments' => isset($data['installments']) && $data['installments'] >= 2 ? min(120, (int) $data['installments']) : null,
            'description' => mb_substr(trim((string) $data['description']), 0, 120),
            'company_hint' => $data['company'] ?: null,
            'period' => null,
            'raw' => $text,
            'ai' => true,
        ];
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
