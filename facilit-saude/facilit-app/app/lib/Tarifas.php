<?php
declare(strict_types=1);

/**
 * Tarifas do Asaas x comissão. O Asaas desconta a tarifa da conta da plataforma: se a comissão for menor que ela,
 * o repasse da clínica não cabe no valor líquido e a cobrança é recusada. Aqui isso é resolvido antes de cobrar:
 *   - comissão cobre todas as formas: o cliente escolhe Pix, cartão ou boleto;
 *   - cobre só o Pix: a cobrança sai só por Pix;
 *   - não cobre nenhuma: conforme a regra escolhida pelo administrador, a venda é impedida com mensagem clara,
 *     ou a diferença da tarifa sai do repasse da clínica (e fica registrada no pedido).
 */
final class Tarifas
{
    /** @return array{pix:float, boleto:float, cartao:float} */
    public static function tabela(float $valor): array
    {
        $n = fn(string $k, float $d) => max(0.0, (float)setting($k, $d));
        return ['pix' => $n('tarifa_pix', 1.99), 'boleto' => $n('tarifa_boleto', 1.99), 'cartao' => round($valor * $n('tarifa_cartao_pct', 2.99) / 100 + $n('tarifa_cartao_fixa', 0.49), 2)];
    }

    public static function politica(): string
    {
        return setting('tarifa_politica', 'impedir') === 'clinica' ? 'clinica' : 'impedir';
    }

    /** @return array{situacao:string, formas:?string, ajuste:float, texto:string} */
    public static function avaliar(float $total, float $comissao): array
    {
        $t = self::tabela($total);
        if ($comissao + 0.001 >= max($t)) return ['situacao' => 'ok', 'formas' => null, 'ajuste' => 0.0, 'texto' => 'A comissão cobre a tarifa de todas as formas de pagamento.'];
        if ($comissao + 0.001 >= $t['pix']) return ['situacao' => 'pix', 'formas' => 'PIX', 'ajuste' => 0.0, 'texto' => 'A comissão cobre a tarifa do Pix, mas não a do cartão: a cobrança sai só por Pix.'];
        $falta = round($t['pix'] - $comissao, 2);
        if (self::politica() === 'clinica' && $total - $comissao - $falta >= 0.01) return ['situacao' => 'clinica', 'formas' => 'PIX', 'ajuste' => $falta, 'texto' => 'A comissão não cobre a tarifa do Pix: ' . money($falta) . ' saem do repasse da clínica, e a cobrança sai só por Pix.'];
        return ['situacao' => 'impedida', 'formas' => null, 'ajuste' => 0.0, 'texto' => 'A comissão (' . money($comissao) . ') é menor que a tarifa do Pix (' . money($t['pix']) . '): a venda pelo site fica impedida. Aumente o preço ou a comissão, ou permita descontar a tarifa do repasse da clínica.'];
    }

    /** Ajusta os valores do pedido. Só o Asaas cobra a tarifa da conta da plataforma. */
    public static function aplicar(array $q, string $gateway): array
    {
        if ($gateway !== 'asaas') return $q + ['tarifa_clinica' => 0.0, 'formas' => null];
        $a = self::avaliar($q['total'], $q['commission_value']);
        if ($a['situacao'] === 'impedida') {
            log_app('Venda impedida: comissão menor que a tarifa', ['total' => $q['total'], 'comissao' => $q['commission_value']]);
            throw new RuntimeException('Este valor é baixo demais para o pagamento pelo site. Junte outro procedimento da mesma clínica ou fale com a equipe Facilit Saúde.');
        }
        $q['clinic_value'] = round($q['clinic_value'] - $a['ajuste'], 2);
        return ['tarifa_clinica' => $a['ajuste'], 'formas' => $a['formas']] + $q;
    }
}
