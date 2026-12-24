<?php
declare(strict_types=1);

/** Administração: conciliação dos pedidos com o Asaas. */
final class ReconciliationController
{
    public function __construct()
    {
        Auth::requireRole('admin');
    }

    private const FILTROS = ['atencao' => "(r.situacao = 'divergente' AND r.visto_em IS NULL OR r.situacao = 'pendente' AND r.status_asaas NOT IN ('PENDING','OVERDUE'))",
        'divergente' => "r.situacao = 'divergente'", 'ok' => "r.situacao = 'ok'", 'todos' => '1=1'];

    public function index(): void
    {
        $mes = Premiacao::mes(is_string($_GET['mes'] ?? null) ? $_GET['mes'] : null);
        $f = is_string($_GET['ver'] ?? null) && isset(self::FILTROS[$_GET['ver']]) ? $_GET['ver'] : 'todos';
        $per = [$mes . '-01', date('Y-m-t', strtotime($mes . '-01'))];
        $amb = in_array($_GET['ambiente'] ?? '', ['sandbox', 'producao'], true) ? $_GET['ambiente'] : Conciliacao::ambiente();
        $ambSql = "COALESCE(ambiente, '" . Conciliacao::ambiente() . "') = '$amb'";
        $sql = 'SELECT r.*, c.nome AS clinica, o.status AS ostatus, o.total, o.clinic_value, o.commission_value FROM reconciliations r LEFT JOIN orders o ON o.id = r.order_id
            LEFT JOIN clinics c ON c.id = o.clinic_id WHERE r.data BETWEEN ? AND ? AND ' . str_replace('ambiente', 'r.ambiente', $ambSql) . ' AND ' . self::FILTROS[$f] . " ORDER BY CASE WHEN r.situacao = 'divergente' AND r.visto_em IS NULL THEN 0 ELSE 1 END, r.data DESC, r.id DESC";
        if (($_GET['exportar'] ?? '') === 'csv') {
            Security::audit('conciliacao.exportar', null, null, ['mes' => $mes]);
            $n = fn($v) => $v === null ? '' : number_format((float)$v, 2, ',', '');
            csv_out('conciliacao-' . $mes, ['Data', 'Pedido', 'Clínica', 'Cobrança Asaas', 'Forma', 'Situação no Asaas', 'Valor do pedido', 'Valor pago', 'Repasse da clínica', 'Tarifa', 'Líquido Facilit', 'Resultado', 'Explicação'],
                array_map(fn($r) => [date_br($r['data'], false), $r['codigo'], $r['clinica'], $r['payment_id'], $r['forma'], $r['status_asaas'], $n($r['total']), $n($r['valor']), $n($r['repasse']), $n($r['tarifa']), $n($r['liquido']),
                    ['ok' => 'Confere', 'pendente' => 'Em andamento', 'divergente' => 'Divergente'][$r['situacao']], $r['detalhe']], DB::all($sql, $per)));
        }
        view('admin/reconciliation', ['amb' => $amb, 'atual' => Conciliacao::ambiente(), 'outro' => (int)DB::value("SELECT COUNT(*) FROM reconciliations WHERE NOT ($ambSql)"), 'mes' => $mes, 'ver' => $f, 'list' => DB::all($sql . ' LIMIT 500', $per),
            'tot' => DB::one("SELECT COALESCE(SUM(CASE WHEN order_id IS NOT NULL THEN valor ELSE 0 END),0) AS valor, COALESCE(SUM(CASE WHEN order_id IS NOT NULL THEN repasse ELSE 0 END),0) AS repasse, COALESCE(SUM(CASE WHEN order_id IS NOT NULL THEN tarifa ELSE 0 END),0) AS tarifa, COALESCE(SUM(CASE WHEN order_id IS NOT NULL THEN liquido ELSE 0 END),0) AS liquido,
                COALESCE(SUM(CASE WHEN situacao = 'divergente' AND visto_em IS NULL THEN 1 ELSE 0 END),0) AS div_n, COUNT(*) AS n,
                COALESCE(SUM(CASE WHEN order_id IS NULL THEN valor ELSE 0 END),0) AS fora, COALESCE(SUM(CASE WHEN order_id IS NULL AND situacao = 'divergente' AND visto_em IS NULL THEN 1 ELSE 0 END),0) AS sem_pedido FROM reconciliations WHERE $ambSql AND data BETWEEN ? AND ?", $per),
            'ultima' => setting('conciliacao_em'), 'pronto' => Conciliacao::ready(), 'title' => 'Conciliação'], 'panel');
    }

    public function run(): void
    {
        $mes = Premiacao::mes((string)input('mes'));
        try {
            if (input('acao') === 'sem_pedido') {
                $n = Conciliacao::marcarSemPedido($mes, (string)input('motivo'));
                Security::audit('conciliacao.sem_pedido', null, null, ['mes' => $mes, 'n' => $n, 'motivo' => input('motivo')]);
                flash('ok', $n . ' registro(s) marcados com o motivo. Nada foi apagado.');
                redirect('admin/conciliacao?mes=' . $mes);
            }
            $r = Conciliacao::run($mes . '-01', date('Y-m-t', strtotime($mes . '-01')));
            Security::audit('conciliacao.executar', null, null, ['mes' => $mes] + $r);
            flash($r['faltam'] ? 'warn' : 'ok', $r['pedidos'] . ' pedido(s) conferido(s) com o Asaas.' . ($r['faltam'] ? ' Faltam ' . $r['faltam'] . ': clique em Conferir de novo.' : ''));
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('admin/conciliacao?mes=' . $mes);
    }

    public function save(string $id): void
    {
        $x = DB::one('SELECT * FROM reconciliations WHERE id = ?', [(int)$id]);
        if (!$x) abort(404);
        try {
            if (input('acao') === 'corrigir') {
                flash('ok', $x['codigo'] . ': ' . Conciliacao::fix((int)$id));
            } elseif (input('acao') === 'ciente') {
                DB::run('UPDATE reconciliations SET visto_em = ? WHERE id = ?', [now(), (int)$id]);
                flash('ok', $x['codigo'] . ' marcado como resolvido. Se algo mudar, ele volta para a lista.');
            } else {
                Conciliacao::recheck((int)$id);
                flash('ok', $x['codigo'] . ' conferido de novo.');
            }
            Security::audit('conciliacao.' . mb_substr((string)input('acao'), 0, 20), 'order', $x['order_id'] ? (int)$x['order_id'] : null, ['codigo' => $x['codigo'], 'antes' => $x['detalhe']]);
        } catch (RuntimeException $e) {
            flash('erro', $e->getMessage());
        }
        redirect('admin/conciliacao?mes=' . substr($x['data'], 0, 7));
    }
}
