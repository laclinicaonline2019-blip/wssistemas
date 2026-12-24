<?php

namespace App\Modules\Marketing\Services;

/**
 * Alerta expressões de risco na publicidade de saúde. É um apoio para quem aprova:
 * não substitui a revisão nem garante conformidade com o conselho profissional.
 */
class ComplianceChecker
{
    private const RULES = [
        '/\b(garantid[oa]s?|garantimos|garantia de (resultado|cura))\b/iu' => 'promessa ou garantia de resultado',
        '/\b(100\s?%|cura (definitiva|total|garantida)|sem riscos?|indolor)/iu' => 'promessa absoluta sobre tratamento',
        '/\b(o|a|os|as) (melhor|melhores|maior|maiores|únic[oa]s?)\b|\bnúmero (1|um)\b/iu' => 'comparação ou superioridade',
        '/\bantes e depois\b/iu' => 'imagens de "antes e depois" (têm regras próprias)',
        '/\b(milagros[oa]s?|revolucionári[oa]s?|imperdível|última chance|só hoje)\b/iu' => 'linguagem sensacionalista',
        '/\b(sorteio|brinde|desconto|promoção|cupom)\b/iu' => 'promoção comercial de serviço de saúde',
    ];

    /** @return list<string> */
    public function check(string $text): array
    {
        $found = [];
        foreach (self::RULES as $regex => $label) {
            if (preg_match($regex, $text, $m)) {
                $found[] = '"'.trim($m[0]).'" — '.$label;
            }
        }

        return $found;
    }
}
