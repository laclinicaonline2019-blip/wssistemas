<?php

namespace App\Services\Ai;

/** Minimização de dados (LGPD): antes de sair para um fornecedor de IA, o texto livre perde documentos, e-mails e telefones. */
final class AiPrivacy
{
    public static function mask(string $text): string
    {
        $text = preg_replace('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '[e-mail]', $text) ?? $text;
        $text = preg_replace('/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/', '[CNPJ]', $text) ?? $text;
        $text = preg_replace('/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/', '[CPF]', $text) ?? $text;
        // telefones: (82) 98788-2398, +55 82 98788 2398, 82987882398…
        $text = preg_replace('/(\+?55[\s-]?)?\(?\b\d{2}\)?[\s-]?9?\d{4}[\s-]?\d{4}\b/', '[telefone]', $text) ?? $text;

        return $text;
    }
}
