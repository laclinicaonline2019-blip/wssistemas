<?php
declare(strict_types=1);

/**
 * WhatsApp oficial (Meta Cloud API). Opcional: sem as chaves, o painel mostra botões que abrem
 * a conversa com a mensagem pronta. Com as chaves, o sistema envia e recebe sozinho.
 * Docs: https://developers.facebook.com/docs/whatsapp/cloud-api
 */
final class WhatsApp
{
    public static function ready(): bool
    {
        return setting('wa_phone_id') && setting('wa_token') && setting('wa_app_secret') && setting('wa_verify_token');
    }

    /* ---------- Textos (também usados nos botões manuais) ---------- */

    public static function requestText(array $r): string
    {
        return 'Facilit Saúde: novo pedido de orçamento ' . $r['codigo'] . "\n\nCliente: " . explode(' ', $r['cliente'])[0] . "\nProcedimento: " . $r['servico']
            . ($r['detalhes'] ? "\nDetalhes: " . Contatos::limpar($r['detalhes']) : '') . "\n\nResponda pelo link:\n" . url('responder-orcamento/' . $r['token_clinica'])
            . (self::ready() ? "\n\nOu responda aqui com o código e o valor. Ex.: " . $r['codigo'] . ' 150,00' : '');
    }

    public static function answerText(array $r): string
    {
        return 'Olá, ' . explode(' ', $r['cliente'])[0] . '! ' . $r['clinica'] . ' respondeu seu orçamento de ' . $r['servico'] . ': ' . money($r['valor'])
            . ($r['resposta'] ? "\n" . Contatos::limpar($r['resposta']) : '') . "\n\nVeja e escolha como pagar:\n" . url('orcamento/' . $r['grupo']);
    }

    public static function clinicPhone(array $r): string
    {
        return (string)($r['clinica_whatsapp'] ?: $r['clinica_telefone']);
    }

    public static function quoteRequest(array $r): bool
    {
        $refs = ['clinic_id' => $r['clinic_id'], 'referral_id' => $r['id']];
        $tpl = (string)setting('wa_modelo_orcamento', '');
        if ($tpl === '') return self::send(self::clinicPhone($r), self::requestText($r), $refs);
        return self::send(self::clinicPhone($r), self::requestText($r), $refs,
            [$tpl, [$r['codigo'], explode(' ', $r['cliente'])[0], $r['servico'], url('responder-orcamento/' . $r['token_clinica'])]]);
    }

    public static function quoteAnswered(array $r): bool
    {
        $refs = ['contact_id' => $r['contact_id'], 'referral_id' => $r['id']];
        $tpl = (string)setting('wa_modelo_resposta', '');
        return self::send($r['cliente_telefone'], self::answerText($r), $refs,
            $tpl === '' ? null : [$tpl, [explode(' ', $r['cliente'])[0], $r['clinica'], $r['servico'], money($r['valor']), url('orcamento/' . $r['grupo'])]]);
    }

    /** Mensagem para um cliente cadastrado que autorizou avisos pelo WhatsApp. */
    public static function paraCliente(array $user, string $texto, string $modelo, array $dados): bool
    {
        if (empty($user['aceita_whatsapp_em']) || !self::ready()) return false;
        $tpl = (string)setting($modelo, '');
        return self::send((string)$user['telefone'], $texto, [], $tpl === '' ? null : [$tpl, $dados]);
    }

    /** Envia texto (janela de 24 h) ou modelo aprovado. Nunca derruba a tela: em falha registra e devolve false. */
    public static function send(string $phone, string $text, array $refs = [], ?array $template = null): bool
    {
        if (!self::ready()) return false;
        $to = only_digits($phone);
        if (strlen($to) < 10) return false;
        if (strlen($to) <= 11) $to = '55' . $to;
        $body = ['messaging_product' => 'whatsapp', 'to' => $to];
        if ($template) {
            // Parâmetros de modelo não aceitam quebra de linha
            $body += ['type' => 'template', 'template' => ['name' => $template[0], 'language' => ['code' => 'pt_BR'], 'components' => [['type' => 'body',
                'parameters' => array_map(fn($p) => ['type' => 'text', 'text' => trim((string)preg_replace('/\s+/u', ' ', (string)$p))], $template[1])]]]];
        } else {
            $body += ['type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4000), 'preview_url' => false]];
        }
        $id = null;
        try {
            $api = rtrim((string)config('wa_api_url', 'https://graph.facebook.com'), '/') . '/' . setting('wa_versao', 'v23.0');
            $r = Http::request('POST', $api . '/' . setting('wa_phone_id') . '/messages', ['Authorization' => 'Bearer ' . decrypt_secret(setting('wa_token'))], $body);
            $id = is_array($r['body']) ? ($r['body']['messages'][0]['id'] ?? null) : null;
        } catch (Throwable $e) {
            log_app('WhatsApp: envio falhou', ['erro' => $e->getMessage()]);
        }
        DB::insert('wa_messages', ['wa_id' => $id, 'direcao' => 'out', 'contact_id' => $refs['contact_id'] ?? null, 'clinic_id' => $refs['clinic_id'] ?? null,
            'referral_id' => $refs['referral_id'] ?? null, 'texto' => $text, 'status' => $id ? 'enviada' : 'falhou', 'lida_em' => now(), 'created_at' => now()]);
        return $id !== null;
    }

    /* ---------- Recebimento ---------- */

    /** Conferência do endereço feita pela Meta ao cadastrar o webhook. */
    public static function verifyWebhook(): never
    {
        $t = (string)setting('wa_verify_token', '');
        $dado = $_GET['hub_verify_token'] ?? '';
        if ($t === '' || !is_string($dado) || ($_GET['hub_mode'] ?? '') !== 'subscribe' || !hash_equals($t, $dado)) { http_response_code(403); exit; }
        header('Content-Type: text/plain');
        echo preg_replace('/[^\w-]/', '', (string)($_GET['hub_challenge'] ?? ''));
        exit;
    }

    public static function handleWebhook(): never
    {
        $raw = (string)file_get_contents('php://input');
        $secret = (string)decrypt_secret(setting('wa_app_secret'));
        $sig = (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
        if ($secret === '' || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sig)) json_out(['erro' => 'assinatura inválida'], 401);
        $d = json_decode($raw, true);
        foreach ((array)($d['entry'] ?? []) as $en) foreach ((array)($en['changes'] ?? []) as $ch) {
            $v = $ch['value'] ?? [];
            if (isset($v['metadata']['phone_number_id']) && (string)$v['metadata']['phone_number_id'] !== (string)setting('wa_phone_id')) continue;
            foreach ((array)($v['statuses'] ?? []) as $s) {
                $st = ['sent' => 'enviada', 'delivered' => 'entregue', 'read' => 'lida', 'failed' => 'falhou'][$s['status'] ?? ''] ?? null;
                if ($st && !empty($s['id'])) DB::run("UPDATE wa_messages SET status = ? WHERE wa_id = ? AND direcao = 'out'", [$st, $s['id']]);
            }
            $nomes = [];
            foreach ((array)($v['contacts'] ?? []) as $c) $nomes[$c['wa_id'] ?? ''] = (string)($c['profile']['name'] ?? '');
            foreach ((array)($v['messages'] ?? []) as $m) self::receive($m, $nomes[$m['from'] ?? ''] ?? '');
        }
        json_out(['ok' => true]);
    }

    private static function receive(array $m, string $nome): void
    {
        $id = (string)($m['id'] ?? '');
        $from = (string)($m['from'] ?? '');
        $chave = Contacts::phoneKey($from);
        if ($id === '' || $chave === '') return;
        $texto = trim((string)($m['text']['body'] ?? $m['button']['text'] ?? $m['interactive']['button_reply']['title'] ?? $m['image']['caption'] ?? ''));
        if ($texto === '') $texto = '[' . (['image' => 'imagem', 'audio' => 'áudio', 'video' => 'vídeo', 'document' => 'documento', 'location' => 'localização'][$m['type'] ?? ''] ?? 'mensagem') . ' recebida: veja no aplicativo do WhatsApp]';
        $texto = mb_substr($texto, 0, 4000);

        // Tudo em uma transação: se algo falhar, a Meta reenvia e nada fica pela metade
        $resposta = DB::tx(function () use ($id, $from, $chave, $texto, $nome, $m) {
            if (DB::value('SELECT COUNT(*) FROM wa_messages WHERE wa_id = ?', [$id])) return null; // aviso repetido
            $base = ['wa_id' => $id, 'direcao' => 'in', 'texto' => $texto, 'created_at' => now()];
            $clinicas = array_filter(DB::all('SELECT id, whatsapp, telefone FROM clinics'),
                fn($c) => Contacts::phoneKey($c['whatsapp'] ?: $c['telefone']) === $chave);
            if ($clinicas) {
                $ids = array_map('intval', array_column($clinicas, 'id'));
                $r = self::findReferral($texto, (string)($m['context']['id'] ?? ''), $ids);
                DB::insert('wa_messages', $base + ['clinic_id' => $r['clinic_id'] ?? $ids[0], 'referral_id' => $r['id'] ?? null]);
                return ['clinica', $r];
            }
            preg_match('/\bAM[A-HJ-NP-Z2-9]{5}\b/i', $texto, $ind);
            $c = Contacts::upsert(mb_substr($nome, 0, 150), $from, 'whatsapp', ['indicacao' => $ind[0] ?? '']);
            DB::insert('wa_messages', $base + ['contact_id' => $c['id']]);
            return ['cliente', $c];
        });
        if (!$resposta) return;
        if ($resposta[0] === 'clinica') self::clinicReply($resposta[1], $texto, $from);
        elseif (($valor = self::parsePaid($texto)) !== null) self::clientPaid($resposta[1], $texto, $valor, $from);
        elseif (!empty($resposta[1]['novo']) && ($bv = (string)setting('wa_boas_vindas', '')) !== '') {
            self::send($from, $bv . "\n" . url('pedir-orcamento'), ['contact_id' => $resposta[1]['id']]);
        }
    }

    /** Descobre a qual orçamento a clínica está respondendo: código, mensagem citada ou o único pendente. */
    private static function findReferral(string $texto, string $contextId, array $clinicIds): ?array
    {
        $in = implode(',', array_fill(0, count($clinicIds), '?'));
        if (preg_match('/\bOR\s?-?(\d{6})\b/i', $texto, $m)) return DB::one(Referrals::SELECT . " WHERE r.codigo = ? AND r.clinic_id IN ($in)", ['OR' . $m[1], ...$clinicIds]);
        if ($contextId !== '' && ($rid = DB::value('SELECT referral_id FROM wa_messages WHERE wa_id = ?', [$contextId]))) {
            return DB::one(Referrals::SELECT . " WHERE r.id = ? AND r.clinic_id IN ($in)", [$rid, ...$clinicIds]);
        }
        $p = DB::all(Referrals::SELECT . " WHERE r.status = 'enviado' AND r.clinic_id IN ($in) LIMIT 2", $clinicIds);
        return count($p) === 1 ? $p[0] : null;
    }

    private static function clinicReply(?array $r, string $texto, string $from): void
    {
        if (!$r) {
            self::send($from, 'Não identifiquei o orçamento. Responda com o código e o valor. Ex.: OR123456 150,00');
            return;
        }
        $refs = ['clinic_id' => $r['clinic_id'], 'referral_id' => $r['id']];
        [$acao, $valor, $obs] = self::parseReply($texto);
        try {
            if ($acao === 'recusar') {
                Referrals::refuse($r, 'Respondido pelo WhatsApp');
                self::send($from, 'Certo, registramos que a clínica não atende o orçamento ' . $r['codigo'] . '.', $refs);
            } elseif ($acao === 'valor') {
                Referrals::answer($r, $valor, (string)Contatos::limpar($obs), null, 'whatsapp');
                self::send($from, 'Orçamento ' . $r['codigo'] . ' registrado: ' . money($valor) . ', válido por 30 dias. Avisaremos quando o cliente aceitar.', $refs);
            } else {
                self::send($from, 'Não entendi o valor do orçamento ' . $r['codigo'] . '. Responda assim: ' . $r['codigo'] . ' 150,00 (ou "' . $r['codigo'] . ' não atende").', $refs);
            }
        } catch (RuntimeException $e) {
            self::send($from, $r['codigo'] . ': ' . $e->getMessage(), $refs);
        }
    }

    /** O cliente contou quanto pagou ("paguei 150,00 na clínica"): registra e confere com a clínica. */
    private static function clientPaid(array $c, string $texto, float $valor, string $from): void
    {
        $refs = ['contact_id' => $c['id']];
        $r = preg_match('/\bOR\s?-?(\d{6})\b/i', $texto, $m)
            ? DB::one(Referrals::SELECT . ' WHERE r.codigo = ? AND r.contact_id = ?', ['OR' . $m[1], $c['id']]) : Premiacao::guessReferral((int)$c['id']);
        if (!$r) {
            self::send($from, 'Recebemos o valor de ' . money($valor) . ', mas não sabemos de qual atendimento é. Responda com o código do orçamento. Ex.: OR123456 paguei ' . number_format($valor, 2, ',', '.'), $refs);
            return;
        }
        try {
            $st = Premiacao::claim($r, $valor, 'whatsapp');
            if ($st !== 'confirmado') self::send($from, 'Anotado: ' . money($valor) . ' em ' . $r['clinica'] . '. Vamos conferir com a clínica' . (Premiacao::ativo() ? ' e enviar seus cupons do sorteio.' : '. Obrigado por avisar!'), $refs + ['referral_id' => $r['id']]);
        } catch (RuntimeException $e) {
            self::send($from, $r['codigo'] . ': ' . $e->getMessage(), $refs);
        }
    }

    /** Valor pago informado pelo cliente. Só vale com "paguei/pago" e um único valor na mensagem. */
    public static function parsePaid(string $texto): ?float
    {
        $t = (string)preg_replace('/\bOR\s?-?\d{6}\b/iu', '', $texto);
        if (!preg_match('/\b(paguei|pagamos|pago|foi pago)\b/iu', $t) || preg_match('/\b(n[aã]o|quanto|quando|vou|posso)\b|\?/iu', $t)) return null;
        $num = '(\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?)(?![\w:\/%]|[.,]\d)';
        if (preg_match_all('/R\$\s*' . $num . '/iu', $t, $m) === 1 || preg_match_all('/(?<![\d.,\/:])' . $num . '/u', $t, $m) === 1) {
            $v = parse_money($m[1][0]);
            return $v > 0 ? $v : null;
        }
        return null;
    }

    /**
     * Interpreta a resposta da clínica. Só aceita o valor quando não há dúvida:
     * com "R$" (um único valor) ou no começo da mensagem ("150,00 com laudo").
     * @return array{0:string,1:float,2:string}
     */
    public static function parseReply(string $texto): array
    {
        $t = trim((string)preg_replace('/\bOR\s?-?\d{6}\b[\s:;,-]*/iu', '', $texto));
        if (preg_match('/^(n[aã]o|n[aã]o\s+(atende|atendemos|fazemos|realizamos|temos)\b.*|recusar?|recusado)[\s.!]*$/iu', $t)) return ['recusar', 0.0, ''];
        $num = '(\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?)(?![\w:\/%]|[.,]\d)';
        $n = preg_match_all('/R\$\s*' . $num . '/iu', $t, $m);
        if ($n === 1) return ['valor', parse_money($m[1][0]), trim(str_replace($m[0][0], '', $t), " \n\t.,;:-")];
        if ($n === 0 && preg_match('/^' . $num . '\s*(?:reais)?/iu', $t, $m) && !preg_match('/^\s*(dias?|horas?|h|vagas?|x|vezes)\b/iu', mb_substr($t, mb_strlen($m[0])))) {
            return ['valor', parse_money($m[1]), trim(mb_substr($t, mb_strlen($m[0])), " \n\t.,;:-")];
        }
        return ['duvida', 0.0, ''];
    }
}
