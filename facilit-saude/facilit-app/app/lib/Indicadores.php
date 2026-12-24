<?php
declare(strict_types=1);

/** Números do painel do administrador. */
final class Indicadores
{
    private const VALE = "status NOT IN ('cancelado','estornado')";

    /** Quadro da página inicial da administração. */
    public static function visaoGeral(string $de, string $ate): array
    {
        $p = [$de . ' 00:00:00', $ate . ' 23:59:59'];
        $n = fn(string $sql, array $a = []) => (int)DB::value($sql, $a);
        $v = DB::one('SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS total, COALESCE(SUM(commission_value),0) AS comissao FROM orders WHERE paid_at BETWEEN ? AND ? AND ' . self::VALE, $p);
        $dir = DB::one("SELECT COALESCE(SUM(p.valor),0) AS v FROM closing_payments p WHERE p.desfeita_em IS NULL AND p.pago_em BETWEEN ? AND ?", [$de, $ate]);
        return [
            'Clínicas' => [['Clínicas ativas', $n("SELECT COUNT(*) FROM clinics WHERE status = 'ativa'"), 'admin/clinicas?status=ativa'], ['Aguardando aprovação', $n("SELECT COUNT(*) FROM clinics WHERE status = 'pendente'"), 'admin/clinicas?status=pendente'], ['Filiais', $n('SELECT COUNT(*) FROM clinics WHERE matriz_id IS NOT NULL'), 'admin/clinicas']],
            'Clientes' => [['Clientes cadastrados', $n("SELECT COUNT(*) FROM users WHERE role = 'cliente' AND anonimizado_em IS NULL"), 'admin/usuarios?role=cliente'], ['Novos no período', $n("SELECT COUNT(*) FROM users WHERE role = 'cliente' AND created_at BETWEEN ? AND ?", $p), 'admin/usuarios?role=cliente'], ['Avaliações no período', $n('SELECT COUNT(*) FROM reviews WHERE created_at BETWEEN ? AND ?', $p), 'admin/avaliacoes']],
            'Vitrine' => [['Procedimentos à venda', $n('SELECT COUNT(*) FROM offers o JOIN clinics cl ON cl.id = o.clinic_id WHERE ' . Catalog::visivelSql() . ' AND ' . Catalog::sellableClinicSql()), 'admin/procedimentos'], ['Promoções no ar', $n('SELECT COUNT(*) FROM offers WHERE ativo = 1 AND preco_normal IS NOT NULL'), 'buscar?promocao=1'],
                ['Campanhas de hoje', $n("SELECT COUNT(*) FROM campaigns WHERE status = 'aprovada' AND inicio <= ? AND fim >= ?", [now(), now()]), 'admin/campanhas'], ['Pacotes', $n("SELECT COUNT(*) FROM offers WHERE ativo = 1 AND tipo <> 'procedimento'"), 'buscar?tipo=pacote']],
            'Vendas no período' => [['Pedidos pagos', (int)$v['n'], 'admin/pedidos'], ['Valor vendido', money($v['total']), 'admin/pedidos'], ['Comissão do site', money($v['comissao']), 'admin/pedidos'], ['Recebido das clínicas', money($dir['v']), 'admin/recebimentos'],
                ['Estornos', $n("SELECT COUNT(*) FROM orders WHERE status = 'estornado' AND updated_at BETWEEN ? AND ?", $p) . ' (' . money(DB::value("SELECT COALESCE(SUM(total),0) FROM orders WHERE status = 'estornado' AND updated_at BETWEEN ? AND ?", $p)) . ')', 'admin/pedidos?status=estornado']],
            'Orçamentos e vouchers' => [['Orçamentos abertos', $n("SELECT COUNT(*) FROM quotes WHERE status IN ('" . implode("','", Central::ABERTOS) . "')"), 'admin/orcamentos'], ['Orçamentos novos', $n("SELECT COUNT(*) FROM quotes WHERE status = 'novo'"), 'admin/orcamentos?status=novo'], ['Vouchers ativos', $n("SELECT COUNT(*) FROM vouchers WHERE status = 'ativo' AND valido_ate >= ?", [now()]), 'admin/indicadores'], ['Vouchers usados no período', $n("SELECT COUNT(DISTINCT voucher_id) FROM voucher_uses WHERE created_at BETWEEN ? AND ?", $p), 'admin/indicadores']],
        ];
    }

    public static function procura(string $de, string $ate): array
    {
        $p = [$de, $ate];
        return [
            'procedimentos' => DB::all('SELECT COALESCE(p.nome, s.termo) AS nome, COUNT(*) AS n, SUM(CASE WHEN s.resultados = 0 THEN 1 ELSE 0 END) AS vazias FROM search_log s LEFT JOIN procedures p ON p.id = s.procedure_id WHERE s.dia BETWEEN ? AND ? AND (s.procedure_id IS NOT NULL OR s.termo IS NOT NULL) GROUP BY COALESCE(p.nome, s.termo) ORDER BY n DESC LIMIT 15', $p),
            'categorias' => DB::all('SELECT c.nome, COUNT(*) AS n FROM search_log s JOIN categories c ON c.id = s.category_id WHERE s.dia BETWEEN ? AND ? GROUP BY c.id, c.nome ORDER BY n DESC LIMIT 10', $p),
            'cidades' => DB::all('SELECT s.cidade AS nome, MAX(s.uf) AS uf, COUNT(*) AS n FROM search_log s WHERE s.dia BETWEEN ? AND ? AND s.cidade IS NOT NULL GROUP BY s.cidade ORDER BY n DESC LIMIT 15', $p),
            'sem' => DB::all('SELECT COALESCE(p.nome, s.termo) AS nome, s.cidade, COUNT(*) AS n FROM search_log s LEFT JOIN procedures p ON p.id = s.procedure_id WHERE s.dia BETWEEN ? AND ? AND s.resultados = 0 AND (p.nome IS NOT NULL OR s.termo IS NOT NULL) GROUP BY COALESCE(p.nome, s.termo), s.cidade ORDER BY n DESC LIMIT 15', $p),
        ];
    }

    public static function clientesPorCidade(string $de, string $ate): array
    {
        return DB::all("SELECT COALESCE(NULLIF(cidade, ''), 'Não informada') AS nome, MAX(uf) AS uf, COUNT(*) AS n FROM users WHERE role = 'cliente' AND created_at BETWEEN ? AND ? GROUP BY COALESCE(NULLIF(cidade, ''), 'Não informada') ORDER BY n DESC LIMIT 15", [$de . ' 00:00:00', $ate . ' 23:59:59']);
    }

    public static function atendentes(string $de, string $ate): array
    {
        return DB::all("SELECT a.nome, COUNT(*) AS n, SUM(CASE WHEN q.enviado_em IS NOT NULL THEN 1 ELSE 0 END) AS enviados, SUM(CASE WHEN q.status = 'pago' THEN 1 ELSE 0 END) AS pagos,
            AVG(CASE WHEN q.enviado_em IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, q.created_at, q.enviado_em) END) AS minutos,
            COALESCE(SUM((SELECT SUM(o.total) FROM orders o WHERE o.quote_id = q.id AND o.paid_at IS NOT NULL AND o." . self::VALE . ")),0) AS valor, COALESCE(SUM((SELECT SUM(o.commission_value) FROM orders o WHERE o.quote_id = q.id AND o.paid_at IS NOT NULL AND o." . self::VALE . ")),0) AS comissao
            FROM quotes q JOIN users a ON a.id = q.atendente_id WHERE q.created_at BETWEEN ? AND ? GROUP BY a.id, a.nome ORDER BY pagos DESC, n DESC", [$de . ' 00:00:00', $ate . ' 23:59:59']);
    }
}
