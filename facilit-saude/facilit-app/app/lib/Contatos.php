<?php
declare(strict_types=1);

/**
 * Contatos das clínicas: só aparecem para o cliente que pagou, no pedido que ele pagou.
 * Tudo o que é público passa por publica(), que retira telefone, e-mail e chaves antes de chegar às telas.
 */
final class Contatos
{
    private const PRIVADOS = ['telefone', 'whatsapp', 'email', 'user_id', 'razao_social', 'asaas_wallet_id', 'asaas_account_id', 'mp_user_id', 'mp_access_token', 'mp_refresh_token',
        'mp_token_expires', 'cielo_subordinate_id', 'commission_pct', 'motivo_status', 'inadimplente', 'inadimplente_desde', 'suspensa_por_debito', 'fechamento_ciclo', 'campanha_limite', 'campanha_admin'];
    private const NUM = '(?:zero|um|dois|duas|tr[eê]s|quatro|cinco|seis|meia|sete|oito|nove)';
    private const DUROS = [
        'e-mail'   => '/[\p{L}\d._%+-]+\s*(?:@|\(at\)|\[at\]|\barroba\b)\s*[\p{L}\d-]+(?:\s*(?:\.|\bponto\b)\s*[\p{L}\d-]+)+/iu',
        'link'     => '~(?:https?://|www\.)\S+|\b[a-z\d-]{2,}(?:\.[a-z\d-]+)*\.(?:com|net|org|br|app|me|ly|link|site|online|store|shop|bio|page|gl|ee)\b(?:/\S*)?~iu',
        'telefone' => '/(?<![\d.,\/])(?:\+?55[\s.\-]*)?\(?0?[1-9]\d\)?[\s.\-]*9?[\s.\-]?\d{4}[\s.\-]?\d{4}(?![\d\/])|(?<![\d.\/-])(?!(?:19|20)\d\d-(?:19|20)\d\d)9?\d{4}-\d{4}(?![\d\/-])|(?<!\d)9\d{4}[\s.]\d{4}(?!\d)|\b0800[\s.\-]?\d{3}[\s.\-]?\d{3,4}\b|(?<!\d)(?:\d[\s.\-_*]{1,3}){7,}\d(?!\d)/u',
        'telefone por extenso' => '/\b' . self::NUM . '(?:[\s,.\-]+(?:e\s+)?' . self::NUM . '){6,}\b/iu',
        'rede social' => '/(?<![\w.])@[\w.]{3,}/u',
    ];
    private const PALAVRAS = '/\b(?:whats\s?app|whats|wh?atss?ap|wpp|zap(?:zap)?|instagram|insta|facebook|telegram|tik\s?tok|linktree|direct|site pr[oó]prio)\b/iu';

    /** Dados da clínica que qualquer visitante pode ver. */
    public static function publica(array $c): array
    {
        $c = array_diff_key($c, array_flip(self::PRIVADOS));
        foreach (['nome', 'descricao', 'horario', 'complemento'] as $k) if (isset($c[$k])) $c[$k] = self::limpar($c[$k]);
        return $c;
    }

    /** O pagamento deste pedido libera os contatos da clínica para o cliente? */
    public static function liberado(array $pedido): bool
    {
        return ($pedido['paid_at'] && in_array($pedido['status'], ['pago', 'confirmado', 'agendado', 'realizado'], true)) || !empty($pedido['contato_liberado_em']);
    }

    /** Clínica do pedido, com contatos apenas se já estiver liberado. */
    public static function doPedido(array $pedido): array
    {
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$pedido['clinic_id']]);
        $p = self::publica($c);
        if (self::liberado($pedido)) $p += ['telefone' => $c['telefone'], 'whatsapp' => $c['whatsapp'], 'email' => $c['email']];
        return $p + ['telefone' => null, 'whatsapp' => null, 'email' => null];
    }

    /** Tipos de contato encontrados no texto. Vazio = pode publicar. */
    public static function achar(?string $t): array
    {
        $t = (string)$t;
        $r = [];
        foreach (self::DUROS as $tipo => $re) if (preg_match($re, $t)) $r[] = $tipo;
        if (preg_match(self::PALAVRAS, $t, $m)) $r[] = 'menção a "' . $m[0] . '"';
        return $r;
    }

    /** Impede salvar texto público com contato comercial. $campos: rótulo => texto. */
    public static function exigir(array $campos): void
    {
        foreach ($campos as $rotulo => $t) {
            if ($a = self::achar($t)) throw new RuntimeException($rotulo . ': retire contatos e links (' . implode(', ', $a) . '). Antes da compra, o cliente fala com a equipe Facilit Saúde; seus contatos aparecem sozinhos depois do pagamento.');
        }
    }

    /** Última barreira: esconde o contato na hora de mostrar (textos antigos ou recebidos por outros caminhos). */
    public static function limpar(?string $t): ?string
    {
        if ($t === null || $t === '') return $t;
        foreach (self::DUROS as $re) $t = (string)preg_replace($re, '[contato após o pagamento]', $t);
        return $t;
    }

    /** Preço escrito dentro de um texto também só aparece para quem entrou na conta. */
    public static function semPreco(?string $t): ?string
    {
        if ($t === null || Auth::check()) return $t;
        return preg_replace('/R\$\s*\d[\d.,]*|\b\d[\d.,]*\s*reais\b|\b\d{1,3}\s*%/iu', '[entre para ver]', $t);
    }

    public static function publico(?string $t): ?string
    {
        return self::semPreco(self::limpar($t));
    }

    /** Botão "Falar com o Facilit Saúde": WhatsApp da plataforma ou, sem ele, a página de atendimento. */
    public static function facilit(string $texto = ''): string
    {
        return wa_link(setting('contato_whatsapp'), $texto) ?: url('ajuda');
    }
}
