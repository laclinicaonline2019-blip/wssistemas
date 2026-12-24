<?php
declare(strict_types=1);

/**
 * Orçamentos e encaminhamentos: do pedido do cliente até o atendimento na clínica.
 *
 *   novo → enviado → respondido → aceito → atendido
 *                 ↘ recusado (clínica)   ↘ perdido (cliente escolheu outra) / cancelado
 *
 * Pago pelo site ("site"): vira um pedido normal e a comissão sai no split.
 * Pago na clínica ("clinica"): a comissão entra no próximo fechamento da clínica.
 */
final class Referrals
{
    public const ABERTOS = ['novo', 'enviado', 'respondido', 'aceito'];

    public static function statusLabel(string $s): string
    {
        return ['novo' => 'Falta encaminhar', 'enviado' => 'Aguardando a clínica', 'respondido' => 'Orçamento enviado', 'aceito' => 'Aceito pelo cliente',
            'atendido' => 'Atendido', 'recusado' => 'Clínica não atende', 'perdido' => 'Cliente escolheu outra', 'cancelado' => 'Cancelado'][$s] ?? $s;
    }

    public static function statusTone(string $s): string
    {
        return ['novo' => 'warn', 'enviado' => 'info', 'respondido' => 'info', 'aceito' => 'ok', 'atendido' => 'done', 'recusado' => 'bad'][$s] ?? 'muted';
    }

    public static function formaLabel(?string $f): string
    {
        return ['site' => 'Pago pelo site (split)', 'clinica' => 'Pago na clínica'][$f ?? ''] ?? '—';
    }

    public static function find(int $id): ?array
    {
        return DB::one(self::SELECT . ' WHERE r.id = ?', [$id]);
    }

    public const SELECT = 'SELECT r.*, ct.nome AS cliente, ct.telefone AS cliente_telefone, ct.bairro AS cliente_bairro,
            c.nome AS clinica, c.whatsapp AS clinica_whatsapp, c.telefone AS clinica_telefone, ca.nome AS categoria
        FROM referrals r JOIN contacts ct ON ct.id = r.contact_id
        LEFT JOIN clinics c ON c.id = r.clinic_id LEFT JOIN categories ca ON ca.id = r.category_id';

    public static function create(int $contactId, string $servico, ?int $categoryId = null, string $detalhes = ''): array
    {
        $servico = mb_substr(trim($servico), 0, 190);
        if ($servico === '') throw new RuntimeException('Informe qual consulta ou exame o cliente procura.');
        if ($categoryId && !DB::value('SELECT COUNT(*) FROM categories WHERE id = ?', [$categoryId])) $categoryId = null;
        return self::insert(['grupo' => bin2hex(random_bytes(20)), 'contact_id' => $contactId, 'category_id' => $categoryId ?: null,
            'servico' => $servico, 'detalhes' => mb_substr(trim($detalhes), 0, 1000) ?: null]);
    }

    private static function insert(array $d): array
    {
        do { $codigo = 'OR' . random_code(6, '0123456789'); } while (DB::value('SELECT COUNT(*) FROM referrals WHERE codigo = ?', [$codigo]));
        $id = DB::insert('referrals', $d + ['codigo' => $codigo, 'token_clinica' => bin2hex(random_bytes(20)), 'status' => 'novo', 'created_at' => now()]);
        return self::find($id);
    }

    /**
     * Envia o pedido de orçamento para uma ou mais clínicas.
     * @return array{enviadas:int, avisos:string[]}
     */
    public static function send(array $r, array $clinicIds): array
    {
        $enviadas = 0;
        $avisos = [];
        foreach (array_unique(array_map('intval', $clinicIds)) as $cid) {
            $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$cid]);
            if (!$c || $c['status'] !== 'ativa') { $avisos[] = 'Clínica indisponível.'; continue; }
            if ((int)$c['inadimplente']) { $avisos[] = $c['nome'] . ' está inadimplente e não recebe novos clientes.'; continue; }
            if (DB::value('SELECT COUNT(*) FROM referrals WHERE grupo = ? AND clinic_id = ?', [$r['grupo'], $cid])) { $avisos[] = $c['nome'] . ' já recebeu este pedido.'; continue; }
            if (DB::value("SELECT COUNT(*) FROM referrals WHERE grupo = ? AND status IN ('aceito','atendido')", [$r['grupo']])) { $avisos[] = 'O cliente já fechou com uma clínica.'; break; }
            $ok = DB::run("UPDATE referrals SET clinic_id = ?, status = 'enviado', sent_at = ? WHERE id = ? AND status = 'novo' AND clinic_id IS NULL",
                [$cid, now(), $r['id']])->rowCount();
            $alvo = $ok ? self::find((int)$r['id']) : self::insert(['grupo' => $r['grupo'], 'contact_id' => $r['contact_id'], 'category_id' => $r['category_id'],
                'servico' => $r['servico'], 'detalhes' => $r['detalhes'], 'clinic_id' => $cid, 'status' => 'enviado', 'sent_at' => now()]);
            notify(null, $cid, 'Novo pedido de orçamento ' . $alvo['codigo'] . ': ' . mb_substr($alvo['servico'], 0, 120), 'painel/orcamentos/' . $alvo['id'], 'orcamento');
            WhatsApp::quoteRequest($alvo);
            $enviadas++;
        }
        return ['enviadas' => $enviadas, 'avisos' => $avisos];
    }

    public static function answer(array $r, float $valor, string $resposta, ?string $validoAte, string $via): void
    {
        if ($valor <= 0 || $valor > 500000) throw new RuntimeException('Informe o valor do orçamento. Ex.: 150,00.');
        Contatos::exigir(['Mensagem para o cliente' => $resposta]);
        $t = $validoAte ? strtotime($validoAte) : strtotime('+30 days');
        if (!$t || date('Y-m-d', $t) < date('Y-m-d')) throw new RuntimeException('A validade do orçamento precisa ser de hoje em diante.');
        $ok = DB::run("UPDATE referrals SET status = 'respondido', valor = ?, valido_ate = ?, resposta = ?, respondido_via = ?, answered_at = ? WHERE id = ? AND status IN ('enviado','respondido')",
            [$valor, date('Y-m-d', $t), mb_substr(trim($resposta), 0, 1000) ?: null, $via, now(), $r['id']])->rowCount();
        if (!$ok && !in_array(self::find((int)$r['id'])['status'], ['respondido'], true)) throw new RuntimeException('Este orçamento não pode mais ser alterado.');
        self::notifyClient($r, $r['clinica'] . ' respondeu seu orçamento de ' . mb_substr($r['servico'], 0, 100) . ': ' . money($valor));
        WhatsApp::quoteAnswered(self::find((int)$r['id']));
    }

    /** A clínica avisa que não faz o procedimento. */
    public static function refuse(array $r, string $motivo): void
    {
        $ok = DB::run("UPDATE referrals SET status = 'recusado', motivo = ?, answered_at = ? WHERE id = ? AND status IN ('enviado','respondido')",
            [mb_substr(trim($motivo), 0, 250) ?: null, now(), $r['id']])->rowCount();
        if (!$ok) throw new RuntimeException('Este orçamento não pode mais ser recusado.');
    }

    public static function expirado(array $r): bool
    {
        return $r['valido_ate'] !== null && $r['valido_ate'] < date('Y-m-d');
    }

    /** O cliente escolheu a clínica. Congela a comissão do dia e encerra os orçamentos das outras. */
    public static function accept(array $r, string $forma, ?int $orderId = null): void
    {
        if (self::expirado($r)) throw new RuntimeException('Este orçamento venceu. Peça um novo valor à clínica.');
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$r['clinic_id']]);
        if (DB::value("SELECT COUNT(*) FROM referrals WHERE grupo = ? AND id <> ? AND status IN ('aceito','atendido')", [$r['grupo'], $r['id']])) {
            throw new RuntimeException('Você já escolheu outra clínica para este pedido.');
        }
        $ok = DB::run("UPDATE referrals SET status = 'aceito', forma = ?, order_id = ?, commission_pct = ?, accepted_at = ? WHERE id = ? AND status = 'respondido'",
            [$forma, $orderId, self::pct($r, $c), now(), $r['id']])->rowCount();
        if (!$ok) throw new RuntimeException('Este orçamento não está mais disponível.');
        DB::run("UPDATE referrals SET status = 'perdido' WHERE grupo = ? AND id <> ? AND status IN ('novo','enviado','respondido')", [$r['grupo'], $r['id']]);
        notify(null, (int)$r['clinic_id'], 'Orçamento ' . $r['codigo'] . ' aceito por ' . mb_substr($r['cliente'], 0, 100) . ' (' . mb_strtolower(self::formaLabel($forma)) . ')',
            'painel/orcamentos/' . $r['id'], 'orcamento');
        // Pago no balcão: quem combina o horário é a equipe Facilit, porque os contatos só são liberados depois do pagamento
        if ($forma === 'clinica') foreach (DB::all("SELECT id FROM users WHERE role = 'admin' AND ativo = 1") as $a) {
            notify((int)$a['id'], null, 'Combinar horário: ' . mb_substr($r['cliente'], 0, 60) . ' aceitou ' . $r['codigo'] . ' em ' . mb_substr($r['clinica'], 0, 80) . ' (paga na clínica)', 'admin/encaminhamentos/' . $r['id'], 'orcamento');
        }
    }

    private static function pct(array $r, array $clinic): float
    {
        $cat = $r['category_id'] ? DB::value('SELECT commission_pct FROM categories WHERE id = ?', [$r['category_id']]) : null;
        return Orders::commissionPct($clinic, $cat !== null ? (float)$cat : null);
    }

    /** Pagamento pelo site: gera um pedido normal da plataforma (cobrança com split). */
    public static function payOnline(array $r, array $user): array
    {
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$r['clinic_id']]);
        $gw = $c && $c['status'] === 'ativa' ? PaymentGateway::resolveForClinic($c) : null;
        if (!$gw) throw new RuntimeException('Esta clínica não está recebendo pelo site. Escolha pagar na clínica.');
        $linha = ['id' => 0, 'estoque' => null, 'quantidade' => 1, 'titulo' => $r['servico'], 'categoria' => $r['categoria'], 'preco' => $r['valor'],
            'preco_cheio' => $r['valor'], 'validade_dias' => 60, 'cat_commission' => $r['category_id'] ? DB::value('SELECT commission_pct FROM categories WHERE id = ?', [$r['category_id']]) : null];
        $q = Orders::quote($c, [$linha], null, (int)$user['id']);
        // Reserva o orçamento antes de criar o pedido: dois cliques não geram duas cobranças
        self::accept($r, 'site');
        try {
            $o = Orders::create($user, $c, [$linha], $q, $gw, 'Orçamento ' . $r['codigo']);
        } catch (Throwable $e) {
            self::reopen((int)$r['id']);
            throw $e;
        }
        DB::update('referrals', ['order_id' => $o['id']], 'id = :id', ['id' => $r['id']]);
        DB::run('UPDATE contacts SET user_id = ? WHERE id = ? AND user_id IS NULL', [$user['id'], $r['contact_id']]);
        return $o;
    }

    /** Atendimento realizado e pago na clínica: calcula a comissão que a clínica deve à Facilit. */
    public static function attend(array $r, float $valorPago): void
    {
        if ($valorPago <= 0 || $valorPago > 500000) throw new RuntimeException('Informe o valor que o cliente pagou na clínica.');
        if ($r['order_id']) throw new RuntimeException('Este cliente pagou pelo site. Confirme o atendimento pelo voucher, em Pedidos.');
        if (!$r['clinic_id']) throw new RuntimeException('Encaminhe o cliente para uma clínica antes.');
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$r['clinic_id']]);
        $pct = $r['commission_pct'] !== null ? (float)$r['commission_pct'] : self::pct($r, $c);
        $ok = DB::run("UPDATE referrals SET status = 'atendido', forma = 'clinica', valor_pago = ?, commission_pct = ?, commission_value = ?, done_at = ?
                       WHERE id = ? AND order_id IS NULL AND (forma IS NULL OR forma = 'clinica') AND status IN ('enviado','respondido','aceito')",
            [$valorPago, $pct, round($valorPago * $pct / 100, 2), now(), $r['id']])->rowCount();
        if (!$ok) throw new RuntimeException('Este atendimento já foi registrado ou encerrado.');
        DB::run("UPDATE referrals SET status = 'perdido' WHERE grupo = ? AND id <> ? AND status IN ('novo','enviado','respondido')", [$r['grupo'], $r['id']]);
        Premiacao::check((int)$r['id']);
    }

    /** Correção do valor pelo administrador, enquanto a comissão não entrou em um fechamento. */
    public static function fixValue(array $r, float $valorPago): void
    {
        if ($valorPago <= 0 || $valorPago > 500000) throw new RuntimeException('Valor inválido.');
        $ok = DB::run("UPDATE referrals SET valor_pago = ?, commission_value = ? WHERE id = ? AND status = 'atendido' AND forma = 'clinica' AND closing_id IS NULL",
            [$valorPago, round($valorPago * (float)$r['commission_pct'] / 100, 2), $r['id']])->rowCount();
        if (!$ok && $valorPago !== (float)$r['valor_pago']) throw new RuntimeException('A comissão já entrou em um fechamento. Lance um desconto na baixa, se precisar.');
        Premiacao::check((int)$r['id']);
    }

    public static function cancel(array $r, string $motivo): void
    {
        if ($r['order_id']) throw new RuntimeException('Este cliente está pagando pelo site. Cancele o pedido primeiro.');
        $ok = DB::run("UPDATE referrals SET status = 'cancelado', motivo = ? WHERE id = ? AND order_id IS NULL AND closing_id IS NULL AND status <> 'cancelado'",
            [mb_substr(trim($motivo), 0, 250) ?: null, $r['id']])->rowCount();
        if (!$ok) throw new RuntimeException('Não dá para cancelar: a comissão já entrou em um fechamento.');
        Premiacao::revoke((int)$r['id']);
    }

    /* ---------- Ligação com os pedidos pagos pelo site ---------- */

    /** Pagou depois que o pedido expirou: liga o orçamento de novo ao pedido. */
    public static function onOrderPaid(array $o): void
    {
        if ($o['status'] !== 'expirado' || !preg_match('/^Orçamento (OR\d{6})$/u', (string)$o['observacao'], $m)) return;
        $r = DB::one('SELECT * FROM referrals WHERE codigo = ? AND clinic_id = ?', [$m[1], $o['clinic_id']]);
        if (!$r) return;
        $ok = DB::run("UPDATE referrals SET status = 'aceito', forma = 'site', order_id = ?, accepted_at = ? WHERE id = ? AND status = 'respondido'", [$o['id'], now(), $r['id']])->rowCount();
        if ($ok) DB::run("UPDATE referrals SET status = 'perdido' WHERE grupo = ? AND id <> ? AND status IN ('novo','enviado','respondido')", [$r['grupo'], $r['id']]);
    }

    public static function onOrderDone(int $orderId): void
    {
        $o = DB::one('SELECT total, commission_pct, commission_value FROM orders WHERE id = ?', [$orderId]);
        DB::run("UPDATE referrals SET status = 'atendido', valor_pago = ?, commission_pct = ?, commission_value = ?, done_at = ? WHERE order_id = ? AND status = 'aceito'",
            [$o['total'], $o['commission_pct'], $o['commission_value'], now(), $orderId]);
        if ($rid = DB::value('SELECT id FROM referrals WHERE order_id = ?', [$orderId])) Premiacao::check((int)$rid);
    }

    /** Pedido expirado, cancelado ou estornado: o orçamento volta a ficar disponível para o cliente. */
    public static function onOrderCanceled(int $orderId): void
    {
        foreach (DB::all('SELECT id, status FROM referrals WHERE order_id = ?', [$orderId]) as $r) {
            if ($r['status'] === 'atendido') {
                DB::run("UPDATE referrals SET status = 'cancelado', motivo = 'Pedido estornado' WHERE id = ?", [$r['id']]);
                Premiacao::revoke((int)$r['id']);
            } else self::reopen((int)$r['id']);
        }
    }

    private static function reopen(int $id): void
    {
        $r = self::find($id);
        if (!DB::run("UPDATE referrals SET status = 'respondido', forma = NULL, order_id = NULL, accepted_at = NULL WHERE id = ? AND status = 'aceito'", [$id])->rowCount()) return;
        DB::run("UPDATE referrals SET status = CASE WHEN valor IS NULL THEN 'enviado' ELSE 'respondido' END WHERE grupo = ? AND status = 'perdido' AND clinic_id IS NOT NULL", [$r['grupo']]);
    }

    private static function notifyClient(array $r, string $texto): void
    {
        $uid = DB::value('SELECT user_id FROM contacts WHERE id = ?', [$r['contact_id']]);
        if ($uid) notify((int)$uid, null, mb_substr($texto, 0, 250), 'orcamento/' . $r['grupo'], 'orcamento');
    }
}
