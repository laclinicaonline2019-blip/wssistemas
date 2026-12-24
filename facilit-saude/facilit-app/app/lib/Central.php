<?php
declare(strict_types=1);

/**
 * Central de Orçamentos: do pedido do cliente (WhatsApp, site ou telefone) até a compra.
 *
 *   novo → em_atendimento → em_cotacao → enviado → aguardando_resposta → aprovado → aguardando_pagamento → pago
 *   e, a qualquer momento antes do pagamento, cancelado ou expirado.
 *
 * Cada item pode vir do catálogo de uma clínica ou de uma proposta pedida a ela, e itens de clínicas diferentes cabem no mesmo orçamento:
 * na aprovação, cada clínica vira um pedido com cobrança, comissão, repasse e voucher próprios.
 */
final class Central
{
    public const STATUS = ['novo' => ['Novo', 'warn'], 'em_atendimento' => ['Em atendimento', 'info'], 'em_cotacao' => ['Em cotação', 'info'], 'enviado' => ['Enviado', 'info'], 'aguardando_resposta' => ['Aguardando resposta', 'warn'],
        'aprovado' => ['Aprovado', 'ok'], 'aguardando_pagamento' => ['Aguardando pagamento', 'warn'], 'pago' => ['Pago', 'ok'], 'cancelado' => ['Cancelado', 'bad'], 'expirado' => ['Expirado', 'muted']];
    public const ABERTOS = ['novo', 'em_atendimento', 'em_cotacao', 'enviado', 'aguardando_resposta', 'aprovado', 'aguardando_pagamento'];
    public const EDITAVEIS = ['novo', 'em_atendimento', 'em_cotacao', 'enviado', 'aguardando_resposta', 'expirado'];
    public const ORIGENS = ['whatsapp' => 'WhatsApp', 'site' => 'Site', 'telefone' => 'Telefone', 'balcao' => 'Presencial'];

    public const SELECT = 'SELECT q.*, ct.nome AS cliente, ct.telefone, ct.codigo AS contato_codigo, a.nome AS atendente FROM quotes q JOIN contacts ct ON ct.id = q.contact_id LEFT JOIN users a ON a.id = q.atendente_id';

    public static function find(int $id): ?array
    {
        return DB::one(self::SELECT . ' WHERE q.id = ?', [$id]);
    }

    public static function porToken(string $t): ?array
    {
        return preg_match('/^[a-f0-9]{40}$/', $t) ? DB::one(self::SELECT . ' WHERE q.token = ?', [$t]) : null;
    }

    public static function itens(int $id): array
    {
        return DB::all('SELECT i.*, p.nome AS procedimento, p.aviso, cl.nome AS clinica, cl.bairro, cl.cidade, cl.slug AS clinica_slug, ca.nome AS categoria, o.sessoes, o.preparo, o.titulo AS oferta
            FROM quote_items i LEFT JOIN procedures p ON p.id = i.procedure_id LEFT JOIN clinics cl ON cl.id = i.clinic_id LEFT JOIN categories ca ON ca.id = i.category_id LEFT JOIN offers o ON o.id = i.offer_id WHERE i.quote_id = ? ORDER BY i.ordem, i.id', [$id]);
    }

    public static function arquivos(int $id): array
    {
        return DB::all('SELECT f.*, u.nome AS quem FROM quote_files f LEFT JOIN users u ON u.id = f.enviado_por WHERE f.quote_id = ? ORDER BY f.id', [$id]);
    }

    public static function pedidos(int $id): array
    {
        return DB::all('SELECT o.*, c.nome AS clinica FROM orders o JOIN clinics c ON c.id = o.clinic_id WHERE o.quote_id = ? ORDER BY o.id', [$id]);
    }

    public static function total(array $itens): float
    {
        return round(array_sum(array_map(fn($i) => (float)$i['preco'] * (int)$i['quantidade'], $itens)), 2);
    }

    public static function historico(int $id, string $acao): void
    {
        DB::insert('quote_history', ['quote_id' => $id, 'user_id' => Auth::id(), 'acao' => mb_substr($acao, 0, 190), 'created_at' => now()]);
    }

    /** @param array $d pedido, uf, cidade, bairro */
    public static function criar(array $contato, string $origem, array $d, ?int $userId, ?int $atendente = null): array
    {
        do { $codigo = 'QT' . random_code(6, '0123456789'); } while (DB::value('SELECT COUNT(*) FROM quotes WHERE codigo = ?', [$codigo]));
        $id = DB::insert('quotes', ['codigo' => $codigo, 'token' => bin2hex(random_bytes(20)), 'user_id' => $userId, 'contact_id' => $contato['id'], 'origem' => isset(self::ORIGENS[$origem]) ? $origem : 'whatsapp', 'status' => $atendente ? 'em_atendimento' : 'novo',
            'pedido' => mb_substr(trim((string)($d['pedido'] ?? '')), 0, 3000) ?: null, 'uf' => mb_strtoupper(mb_substr(trim((string)($d['uf'] ?? '')), 0, 2)) ?: null, 'cidade' => mb_substr(trim((string)($d['cidade'] ?? '')), 0, 100) ?: null, 'bairro' => mb_substr(trim((string)($d['bairro'] ?? '')), 0, 100) ?: null,
            'atendente_id' => $atendente, 'created_at' => now()]);
        self::historico($id, 'Orçamento criado (' . self::ORIGENS[$origem] . ')');
        if (!$atendente) Auth::avisarAdmins('Novo pedido de orçamento ' . $codigo . ' de ' . mb_substr($contato['nome'], 0, 80), 'admin/orcamentos/' . $id, 'orcamento');
        return self::find($id);
    }

    public static function addItem(array $q, string $descricao, ?int $procedureId, ?int $categoryId, int $qtd = 1): int
    {
        $p = $procedureId ? DB::one("SELECT * FROM procedures WHERE id = ? AND status = 'aprovado'", [$procedureId]) : (trim($descricao) !== '' ? Procedimentos::achar($descricao, $categoryId) : null);
        $desc = $p['nome'] ?? mb_substr(trim($descricao), 0, 190);
        if (mb_strlen($desc) < 3) throw new RuntimeException('Escolha ou digite o procedimento.');
        if ((int)DB::value('SELECT COUNT(*) FROM quote_items WHERE quote_id = ?', [$q['id']]) >= 30) throw new RuntimeException('Limite de 30 itens por orçamento.');
        $cat = $p['category_id'] ?? ($categoryId && DB::value('SELECT COUNT(*) FROM categories WHERE id = ?', [$categoryId]) ? $categoryId : null);
        return DB::insert('quote_items', ['quote_id' => $q['id'], 'procedure_id' => $p['id'] ?? null, 'category_id' => $cat, 'descricao' => $desc, 'quantidade' => max(1, min(50, $qtd)), 'ordem' => 1 + (int)DB::value('SELECT COALESCE(MAX(ordem), 0) FROM quote_items WHERE quote_id = ?', [$q['id']])]);
    }

    /** Comparação para um item: ofertas publicadas do mesmo procedimento e propostas pedidas às clínicas. */
    public static function opcoes(array $item, array $q): array
    {
        $r = [];
        $w = $item['procedure_id'] ? 'o.procedure_id = ' . (int)$item['procedure_id'] : 'o.titulo LIKE :t';
        $p = $item['procedure_id'] ? [] : ['t' => '%' . $item['descricao'] . '%'];
        foreach (DB::all("SELECT o.id AS offer_id, o.titulo, o.preco, o.preco_cheio, o.preco_normal, o.category_id, o.procedure_id, o.estoque, o.sessoes, cl.id AS clinic_id, cl.nome AS clinica, cl.bairro, cl.cidade, cl.uf, cl.rating_avg, cl.matriz_id, cl.commission_pct
                FROM offers o JOIN clinics cl ON cl.id = o.clinic_id WHERE $w AND " . Catalog::visivelSql() . ' AND ' . Catalog::sellableClinicSql() . " AND (o.estoque IS NULL OR o.estoque > 0)
                ORDER BY CASE WHEN cl.cidade = :c THEN 0 ELSE 1 END, CASE WHEN cl.bairro = :b THEN 0 ELSE 1 END, o.preco LIMIT 25", $p + ['c' => (string)$q['cidade'], 'b' => (string)$q['bairro']]) as $o) {
            $com = Commission::resolver(['id' => $o['clinic_id'], 'matriz_id' => $o['matriz_id'], 'commission_pct' => $o['commission_pct']], (int)$o['category_id'], (int)$o['procedure_id'] ?: null);
            $r[] = ['tipo' => 'oferta', 'valor' => 'o' . $o['offer_id'], 'comissao' => $com['pct']] + $o;
        }
        if ($item['grupo']) foreach (DB::all(Referrals::SELECT . " WHERE r.grupo = ? AND r.clinic_id IS NOT NULL ORDER BY r.valor IS NULL, r.valor", [$item['grupo']]) as $x) {
            $cl = DB::one('SELECT * FROM clinics WHERE id = ?', [$x['clinic_id']]);
            $r[] = ['tipo' => 'proposta', 'valor' => $x['status'] === 'respondido' && !Referrals::expirado($x) ? 'r' . $x['id'] : null, 'titulo' => $x['servico'], 'preco' => $x['valor'], 'clinica' => $x['clinica'], 'clinic_id' => $x['clinic_id'], 'bairro' => $cl['bairro'], 'cidade' => $cl['cidade'], 'uf' => $cl['uf'],
                'rating_avg' => $cl['rating_avg'], 'situacao' => Referrals::statusLabel($x['status']), 'resposta' => $x['resposta'], 'comissao' => Commission::pct($cl, $item['category_id'] ? (int)$item['category_id'] : null, $item['procedure_id'] ? (int)$item['procedure_id'] : null)];
        }
        return $r;
    }

    /** Pede proposta às clínicas para um item. */
    public static function cotar(array $q, array $item, array $clinicas): array
    {
        if (!in_array($q['status'], self::EDITAVEIS, true)) throw new RuntimeException('Este orçamento não pode mais ser alterado.');
        $r = $item['grupo'] ? DB::one(Referrals::SELECT . ' WHERE r.grupo = ? ORDER BY r.id LIMIT 1', [$item['grupo']]) : null;
        if (!$r) {
            // A clínica recebe só o procedimento e a região: documentos e telefone ficam com a equipe
            $r = Referrals::create((int)$q['contact_id'], $item['descricao'] . ((int)$item['quantidade'] > 1 ? ' (' . (int)$item['quantidade'] . 'x, preço por unidade)' : ''), $item['category_id'] ? (int)$item['category_id'] : null,
                trim('Cliente de ' . implode(', ', array_filter([$q['bairro'], $q['cidade']]))) , (int)$q['id']);
            DB::update('quote_items', ['grupo' => $r['grupo']], 'id = :id', ['id' => $item['id']]);
        }
        $x = Referrals::send($r, $clinicas);
        if ($x['enviadas']) { self::mudar($q, 'em_cotacao'); self::historico((int)$q['id'], 'Proposta de "' . $item['descricao'] . '" pedida a ' . $x['enviadas'] . ' clínica(s)'); }
        return $x;
    }

    /** Uma clínica respondeu a proposta. */
    public static function proposta(array $r, float $valor): void
    {
        $q = self::find((int)$r['quote_id']);
        if (!$q) return;
        self::historico((int)$q['id'], $r['clinica'] . ' propôs ' . money($valor) . ' para "' . mb_substr($r['servico'], 0, 80) . '"');
        $txt = 'Proposta recebida no orçamento ' . $q['codigo'] . ': ' . $r['clinica'] . ', ' . money($valor);
        $q['atendente_id'] ? notify((int)$q['atendente_id'], null, mb_substr($txt, 0, 250), 'admin/orcamentos/' . $q['id'], 'orcamento') : Auth::avisarAdmins($txt, 'admin/orcamentos/' . $q['id'], 'orcamento');
    }

    /** Escolhe de onde vem o item: 'o12' (oferta) ou 'r34' (proposta); vazio desfaz. */
    public static function escolher(array $q, array $item, string $valor): void
    {
        if (!in_array($q['status'], self::EDITAVEIS, true)) throw new RuntimeException('Este orçamento não pode mais ser alterado.');
        $d = ['clinic_id' => null, 'offer_id' => null, 'referral_id' => null, 'preco' => null, 'preco_cheio' => null];
        if ($valor !== '') {
            foreach (self::opcoes($item, $q) as $o) if ($o['valor'] === $valor) {
                $d = ['clinic_id' => $o['clinic_id'], 'offer_id' => $o['tipo'] === 'oferta' ? $o['offer_id'] : null, 'referral_id' => $o['tipo'] === 'proposta' ? (int)substr($valor, 1) : null, 'preco' => $o['preco'], 'preco_cheio' => $o['preco_cheio'] ?? $o['preco']];
            }
            if ($d['clinic_id'] === null) throw new RuntimeException('Esta opção não está mais disponível.');
        }
        DB::update('quote_items', $d, 'id = :id AND quote_id = :q', ['id' => $item['id'], 'q' => $q['id']]);
    }

    public static function mudar(array $q, string $status, string $motivo = ''): void
    {
        if ($q['status'] === $status) return;
        if (!isset(self::STATUS[$status])) throw new RuntimeException('Situação inválida.');
        if ($q['status'] === 'pago') throw new RuntimeException('Orçamento pago não muda de situação. Cancelamentos são feitos no pedido.');
        if ($status === 'cancelado') {
            foreach (self::pedidos((int)$q['id']) as $o) if ($o['paid_at'] && !in_array($o['status'], ['estornado', 'cancelado'], true)) throw new RuntimeException('Já existe pedido pago neste orçamento. Cancele o pedido primeiro.');
        }
        DB::update('quotes', ['status' => $status, 'motivo' => $motivo !== '' ? mb_substr($motivo, 0, 250) : null, 'updated_at' => now()], 'id = :id', ['id' => $q['id']]);
        self::historico((int)$q['id'], 'Situação: ' . self::STATUS[$status][0] . ($motivo !== '' ? ' (' . $motivo . ')' : ''));
        if ($status === 'cancelado') {
            foreach (self::pedidos((int)$q['id']) as $o) if ($o['status'] === 'aguardando_pagamento') Orders::cancel($o, 'Orçamento cancelado', 'Facilit Saúde');
            DB::run("UPDATE referrals SET status = 'cancelado' WHERE quote_id = ? AND status IN ('novo','enviado','respondido')", [$q['id']]);
        }
    }

    /** Fecha a proposta e libera o link. */
    public static function enviar(array $q, string $validade, string $mensagem): void
    {
        if (!in_array($q['status'], self::EDITAVEIS, true)) throw new RuntimeException('Este orçamento não pode mais ser enviado.');
        $itens = self::itens((int)$q['id']);
        if (!$itens) throw new RuntimeException('Inclua pelo menos um procedimento.');
        foreach ($itens as $i) if ($i['preco'] === null) throw new RuntimeException('Falta escolher a clínica de "' . $i['descricao'] . '".');
        $t = strtotime($validade);
        if (!$t || date('Y-m-d', $t) < date('Y-m-d') || $t > strtotime('+30 days')) throw new RuntimeException('A validade vai de hoje até 30 dias.');
        // Nenhum item pode prometer mais prazo que a proposta da clínica
        foreach ($itens as $i) if ($i['referral_id'] && ($v = DB::value('SELECT valido_ate FROM referrals WHERE id = ?', [$i['referral_id']])) && $v < date('Y-m-d', $t)) throw new RuntimeException('A proposta de ' . $i['clinica'] . ' vale até ' . date_br($v, false) . '. Diminua a validade.');
        DB::update('quotes', ['status' => 'enviado', 'valido_ate' => date('Y-m-d', $t), 'mensagem' => mb_substr(trim($mensagem), 0, 1000) ?: null, 'enviado_em' => now(), 'updated_at' => now(), 'motivo' => null, 'atendente_id' => $q['atendente_id'] ?: Auth::id()], 'id = :id', ['id' => $q['id']]);
        self::historico((int)$q['id'], 'Orçamento enviado: ' . money(self::total($itens)) . ', válido até ' . date('d/m/Y', $t));
        if ($q['user_id']) notify((int)$q['user_id'], null, 'Seu orçamento ' . $q['codigo'] . ' está pronto.', 'proposta/' . $q['token'], 'orcamento');
    }

    /** Texto do WhatsApp: sem valor nem procedimento, porque o preço só aparece depois do login. */
    public static function texto(array $q): string
    {
        return 'Olá, ' . explode(' ', $q['cliente'])[0] . '! Seu orçamento ' . $q['codigo'] . ' da Facilit Saúde está pronto' . ($q['valido_ate'] ? ' e vale até ' . date_br($q['valido_ate'], false) : '') . '. Abra o link, entre ou cadastre-se gratuitamente e veja os valores: ' . url('proposta/' . $q['token']);
    }

    public static function vencido(array $q): bool
    {
        return $q['valido_ate'] !== null && $q['valido_ate'] < date('Y-m-d');
    }

    /** O cliente aprovou: um pedido por clínica, todos na mesma compra. @return string código da compra */
    public static function aprovar(array $q, array $user): string
    {
        return DB::tx(function () use ($q, $user) {
            $q = DB::one('SELECT * FROM quotes WHERE id = ?' . (DB::driver() === 'sqlite' ? '' : ' FOR UPDATE'), [$q['id']]);
            if ($q['status'] === 'aguardando_pagamento') return (string)$q['compra'];
            if (!in_array($q['status'], ['enviado', 'aguardando_resposta', 'aprovado'], true)) throw new RuntimeException('Este orçamento está "' . self::STATUS[$q['status']][0] . '" e não pode ser aprovado.');
            if (self::vencido($q)) throw new RuntimeException('Este orçamento venceu. Peça um novo valor à nossa equipe.');
            $grupos = [];
            foreach (self::itens((int)$q['id']) as $i) $grupos[$i['clinic_id']][] = $i;
            $compra = bin2hex(random_bytes(12));
            foreach ($grupos as $cid => $itens) {
                $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$cid]);
                $gw = $c && $c['status'] === 'ativa' ? PaymentGateway::resolveForClinic($c) : null;
                if (!$gw) throw new RuntimeException('A clínica ' . ($c['nome'] ?? '') . ' não está recebendo pelo site agora. Fale com a nossa equipe.');
                $linhas = [];
                foreach ($itens as $i) {
                    $o = $i['offer_id'] ? DB::one('SELECT o.*, c.nome AS categoria FROM offers o JOIN categories c ON c.id = o.category_id WHERE o.id = ? AND ' . Catalog::visivelSql(), [$i['offer_id']]) : null;
                    if ($i['offer_id'] && !$o) throw new RuntimeException('"' . $i['descricao'] . '" não está mais disponível. Fale com a nossa equipe para trocar.');
                    if ($i['referral_id'] && !DB::value("SELECT COUNT(*) FROM referrals WHERE id = ? AND status = 'respondido' AND (valido_ate IS NULL OR valido_ate >= ?)", [$i['referral_id'], date('Y-m-d')])) throw new RuntimeException('A proposta de "' . $i['descricao'] . '" não está mais disponível.');
                    // O valor do orçamento é mantido até o fim da validade, mesmo que a clínica mude o preço no site
                    $linhas[] = ['preco' => $i['preco'], 'preco_cheio' => $i['preco_cheio'] ?: $i['preco'], 'quantidade' => (int)$i['quantidade']] + ($o ?? ['id' => 0, 'estoque' => null, 'titulo' => $i['descricao'], 'categoria' => $i['categoria'], 'validade_dias' => 60,
                        'category_id' => $i['category_id'], 'procedure_id' => $i['procedure_id']]);
                }
                $ped = Orders::create($user, $c, $linhas, Orders::quote($c, $linhas, null, (int)$user['id']), $gw, 'Orçamento ' . $q['codigo'], ['compra' => $compra, 'quote_id' => $q['id']]);
                foreach ($itens as $i) if ($i['referral_id']) Referrals::accept(Referrals::find((int)$i['referral_id']), 'site', (int)$ped['id']);
            }
            DB::update('quotes', ['status' => 'aguardando_pagamento', 'compra' => $compra, 'aprovado_em' => now(), 'updated_at' => now()], 'id = :id', ['id' => $q['id']]);
            self::historico((int)$q['id'], 'Aprovado pelo cliente; ' . count($grupos) . ' pedido(s) aguardando pagamento');
            if ($q['atendente_id']) notify((int)$q['atendente_id'], null, 'Orçamento ' . $q['codigo'] . ' aprovado pelo cliente.', 'admin/orcamentos/' . $q['id'], 'orcamento');
            return $compra;
        });
    }

    public static function pedidoPago(array $o): void
    {
        if (empty($o['quote_id'])) return;
        $q = self::find((int)$o['quote_id']);
        self::historico((int)$q['id'], 'Pedido ' . $o['codigo'] . ' pago');
        foreach (self::pedidos((int)$q['id']) as $x) if ($x['compra'] === $q['compra'] && !$x['paid_at']) return; // falta outra clínica
        DB::update('quotes', ['status' => 'pago', 'pago_em' => now(), 'updated_at' => now()], 'id = :id', ['id' => $q['id']]);
        self::historico((int)$q['id'], 'Situação: Pago');
        if ($q['atendente_id']) notify((int)$q['atendente_id'], null, 'Orçamento ' . $q['codigo'] . ' pago. Vouchers emitidos.', 'admin/orcamentos/' . $q['id'], 'orcamento');
    }

    /** Pedido expirado, cancelado ou estornado. Se nada mais está de pé, o cliente pode aprovar de novo enquanto valer. */
    public static function pedidoCancelado(array $o): void
    {
        if (empty($o['quote_id'])) return;
        $q = self::find((int)$o['quote_id']);
        self::historico((int)$q['id'], 'Pedido ' . $o['codigo'] . ' ' . mb_strtolower(order_status_label((string)DB::value('SELECT status FROM orders WHERE id = ?', [$o['id']]))));
        if (in_array($q['status'], ['cancelado', 'expirado'], true)) return;
        $vivos = array_filter(self::pedidos((int)$q['id']), fn($x) => (int)$x['id'] !== (int)$o['id'] && !in_array($x['status'], ['cancelado', 'estornado', 'expirado'], true));
        if ($vivos) {
            if (!array_filter($vivos, fn($x) => !$x['paid_at'])) DB::update('quotes', ['status' => 'pago', 'pago_em' => $q['pago_em'] ?: now(), 'updated_at' => now()], 'id = :id', ['id' => $q['id']]);
            return;
        }
        $st = $o['paid_at'] ? 'cancelado' : (self::vencido($q) ? 'expirado' : 'aguardando_resposta');
        DB::update('quotes', ['status' => $st, 'updated_at' => now(), 'pago_em' => null, 'motivo' => $o['paid_at'] ? 'Pedido cancelado ou estornado' : null], 'id = :id', ['id' => $q['id']]);
        self::historico((int)$q['id'], 'Situação: ' . self::STATUS[$st][0]);
    }

    /** Roda uma vez por dia e também ao abrir a Central. */
    public static function expirar(): void
    {
        foreach (DB::all("SELECT id FROM quotes WHERE status IN ('enviado','aguardando_resposta','aprovado') AND valido_ate < ? LIMIT 200", [date('Y-m-d')]) as $q) {
            DB::update('quotes', ['status' => 'expirado', 'updated_at' => now()], 'id = :id', ['id' => $q['id']]);
            self::historico((int)$q['id'], 'Situação: Expirado');
        }
    }

    public static function diario(): void
    {
        self::expirar();
        Documentos::vencidos();
        Geo::completar();
        DB::run('DELETE FROM search_log WHERE dia < ?', [date('Y-m-d', strtotime('-400 days'))]);
        DB::run('DELETE FROM contact_codes WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-7 days'))]);
        DB::run("DELETE FROM import_batches WHERE status = 'previa' AND created_at < ?", [date('Y-m-d H:i:s', strtotime('-7 days'))]);
    }
}
