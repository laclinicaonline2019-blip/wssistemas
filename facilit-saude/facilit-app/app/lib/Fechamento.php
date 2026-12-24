<?php
declare(strict_types=1);

/**
 * Comissões a receber das clínicas (atendimentos pagos no balcão).
 * Cada clínica tem um ciclo (semanal, quinzenal ou mensal). Quando o período termina, o sistema
 * junta as comissões em aberto em um fechamento com vencimento. O administrador dá a baixa
 * (total ou parcial); se vencer sem quitar, a clínica fica inadimplente.
 */
final class Fechamento
{
    public const FORMAS = ['pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'transferencia' => 'Transferência', 'boleto' => 'Boleto', 'cartao' => 'Cartão', 'desconto' => 'Desconto concedido'];

    /** Rotina diária, disparada pelo primeiro acesso do dia (não precisa de cron). */
    public static function daily(): void
    {
        $hoje = date('Y-m-d');
        if (DB::value("SELECT valor FROM settings WHERE chave = 'rotina_financeira_em'") === $hoje) return;
        set_setting('rotina_financeira_em', $hoje);
        try {
            foreach (DB::all("SELECT DISTINCT c.id, c.fechamento_ciclo FROM clinics c JOIN referrals r ON r.clinic_id = c.id
                              WHERE r.status = 'atendido' AND r.forma = 'clinica' AND r.closing_id IS NULL") as $c) {
                self::close((int)$c['id'], Periodo::limites(Periodo::tipo($c['fechamento_ciclo']), $hoje)[0]);
            }
            Central::diario();
            foreach (DB::all("SELECT DISTINCT clinic_id FROM closings WHERE status IN ('aberto','parcial') AND vencimento < ?", [$hoje]) as $r) self::syncDebt((int)$r['clinic_id']);
        } catch (Throwable $e) {
            set_setting('rotina_financeira_em', ''); // tenta de novo no próximo acesso
            log_app('Rotina financeira falhou', ['erro' => $e->getMessage()]);
        }
    }

    /** Fecha tudo o que foi atendido antes de $antesDe (AAAA-MM-DD). Devolve o id do fechamento, ou null se não havia nada. */
    public static function close(int $clinicId, string $antesDe): ?int
    {
        $id = DB::tx(function () use ($clinicId, $antesDe) {
            $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$clinicId]);
            $ciclo = Periodo::tipo($c['fechamento_ciclo'] ?? null);
            $ate = date('Y-m-d', strtotime('-1 day', strtotime($antesDe)));
            $id = DB::insert('closings', ['clinic_id' => $clinicId, 'ciclo' => $ciclo, 'de' => $ate, 'ate' => $ate,
                'vencimento' => date('Y-m-d', strtotime('+' . self::prazo() . ' days')), 'created_at' => now()]);
            // Cada atendimento só entra em um fechamento, mesmo com dois acessos ao mesmo tempo
            $n = DB::run("UPDATE referrals SET closing_id = ? WHERE clinic_id = ? AND status = 'atendido' AND forma = 'clinica' AND closing_id IS NULL AND done_at < ?",
                [$id, $clinicId, $antesDe . ' 00:00:00'])->rowCount();
            if (!$n) { DB::run('DELETE FROM closings WHERE id = ?', [$id]); return null; }
            $t = DB::one('SELECT COUNT(*) AS n, SUM(valor_pago) AS v, SUM(commission_value) AS com, MIN(done_at) AS ini FROM referrals WHERE closing_id = ?', [$id]);
            $zero = (float)$t['com'] <= 0;
            DB::update('closings', ['de' => Periodo::limites($ciclo, substr($t['ini'], 0, 10))[0], 'qtd' => $t['n'], 'total_vendas' => $t['v'], 'total_comissao' => $t['com'],
                'status' => $zero ? 'pago' : 'aberto', 'quitado_em' => $zero ? now() : null], 'id = :id', ['id' => $id]);
            return $id;
        });
        if ($id) {
            $f = DB::one('SELECT f.*, c.nome, c.email, u.email AS gestor FROM closings f JOIN clinics c ON c.id = f.clinic_id JOIN users u ON u.id = c.user_id WHERE f.id = ?', [$id]);
            if ($f['status'] === 'aberto') {
                notify(null, $clinicId, 'Comissão a pagar: ' . money($f['total_comissao']) . ', vence em ' . date_br($f['vencimento'], false), 'painel/fechamentos/' . $id, 'cobranca');
                Mailer::send($f['email'] ?: $f['gestor'], 'Comissão a pagar — Facilit Saúde', "O fechamento de " . date_br($f['de'], false) . ' a ' . date_br($f['ate'], false)
                    . ' está pronto.' . "\n\nAtendimentos: " . $f['qtd'] . "\nComissão: " . money($f['total_comissao']) . "\nVencimento: " . date_br($f['vencimento'], false)
                    . "\n\nDetalhes: " . url('painel/fechamentos/' . $id));
            }
        }
        return $id;
    }

    public static function prazo(): int
    {
        return max(0, min(60, (int)setting('cobranca_prazo_dias', 5)));
    }

    public static function saldo(array $f): float
    {
        return round((float)$f['total_comissao'] - (float)$f['recebido'], 2);
    }

    public static function situacao(array $f): string
    {
        if ($f['status'] === 'pago') return 'pago';
        return $f['vencimento'] < date('Y-m-d') ? 'vencido' : $f['status'];
    }

    public static function label(string $s): string
    {
        return ['aberto' => 'Em aberto', 'parcial' => 'Pago em parte', 'pago' => 'Quitado', 'vencido' => 'Vencido'][$s] ?? $s;
    }

    public static function tone(string $s): string
    {
        return ['aberto' => 'warn', 'parcial' => 'info', 'pago' => 'ok', 'vencido' => 'bad'][$s] ?? 'muted';
    }

    /** Baixa total ou parcial. */
    public static function pay(int $id, float $valor, string $forma, string $data, string $obs, ?int $userId): void
    {
        if (!isset(self::FORMAS[$forma])) throw new RuntimeException('Escolha a forma de pagamento.');
        $d = DateTime::createFromFormat('!Y-m-d', $data);
        if (!$d || $d->format('Y-m-d') > date('Y-m-d')) throw new RuntimeException('A data do recebimento não pode ser no futuro.');
        $clinicId = DB::tx(function () use ($id, $valor, $forma, $d, $obs, $userId) {
            $f = self::lock($id);
            $saldo = self::saldo($f);
            if ($f['status'] === 'pago') throw new RuntimeException('Este fechamento já está quitado.');
            if ($valor <= 0 || $valor > $saldo) throw new RuntimeException('Informe um valor entre R$ 0,01 e ' . money($saldo) . '.');
            DB::insert('closing_payments', ['closing_id' => $id, 'valor' => $valor, 'forma' => $forma, 'pago_em' => $d->format('Y-m-d'),
                'observacao' => mb_substr(trim($obs), 0, 250) ?: null, 'user_id' => $userId, 'created_at' => now()]);
            self::recalc($id);
            return (int)$f['clinic_id'];
        });
        self::syncDebt($clinicId);
        notify(null, $clinicId, 'Recebemos ' . money($valor) . ' da sua comissão (fechamento nº ' . $id . ').', 'painel/fechamentos/' . $id, 'cobranca');
    }

    /** Desfaz uma baixa lançada por engano (o registro continua no histórico). */
    public static function undo(int $paymentId): int
    {
        $p = DB::one('SELECT * FROM closing_payments WHERE id = ?', [$paymentId]);
        if (!$p) throw new RuntimeException('Baixa não encontrada.');
        $clinicId = DB::tx(function () use ($p) {
            $f = self::lock((int)$p['closing_id']);
            DB::run('UPDATE closing_payments SET desfeita_em = ? WHERE id = ? AND desfeita_em IS NULL', [now(), $p['id']]);
            self::recalc((int)$f['id']);
            return (int)$f['clinic_id'];
        });
        self::syncDebt($clinicId);
        return (int)$p['closing_id'];
    }

    public static function postpone(int $id, string $data): void
    {
        $d = DateTime::createFromFormat('!Y-m-d', $data);
        if (!$d || $d->format('Y-m-d') < date('Y-m-d')) throw new RuntimeException('O novo vencimento precisa ser de hoje em diante.');
        $f = DB::one('SELECT * FROM closings WHERE id = ?', [$id]);
        if (!$f || $f['status'] === 'pago') throw new RuntimeException('Este fechamento já está quitado.');
        DB::update('closings', ['vencimento' => $d->format('Y-m-d')], 'id = :id', ['id' => $id]);
        self::syncDebt((int)$f['clinic_id']);
        notify(null, (int)$f['clinic_id'], 'Novo vencimento da comissão: ' . $d->format('d/m/Y'), 'painel/fechamentos/' . $id, 'cobranca');
    }

    private static function lock(int $id): array
    {
        $f = DB::one('SELECT * FROM closings WHERE id = ?' . (DB::driver() === 'mysql' ? ' FOR UPDATE' : ''), [$id]);
        if (!$f) throw new RuntimeException('Fechamento não encontrado.');
        return $f;
    }

    private static function recalc(int $id): void
    {
        $f = DB::one('SELECT * FROM closings WHERE id = ?', [$id]);
        $rec = round((float)DB::value('SELECT COALESCE(SUM(valor),0) FROM closing_payments WHERE closing_id = ? AND desfeita_em IS NULL', [$id]), 2);
        $pago = $rec >= round((float)$f['total_comissao'], 2);
        DB::update('closings', ['recebido' => $rec, 'status' => $pago ? 'pago' : ($rec > 0 ? 'parcial' : 'aberto'), 'quitado_em' => $pago ? now() : null], 'id = :id', ['id' => $id]);
    }

    /* ---------- Inadimplência ---------- */

    /** clinics.inadimplente: 0 = em dia, 1 = automático (venceu), 2 = marcada pelo administrador. */
    public static function syncDebt(int $clinicId): void
    {
        $c = DB::one('SELECT * FROM clinics WHERE id = ?', [$clinicId]);
        $venc = DB::value("SELECT MIN(vencimento) FROM closings WHERE clinic_id = ? AND status IN ('aberto','parcial') AND vencimento < ?", [$clinicId, date('Y-m-d')]);
        if ($venc) {
            if (!(int)$c['inadimplente']) {
                DB::update('clinics', ['inadimplente' => 1, 'inadimplente_desde' => now()], 'id = :id', ['id' => $clinicId]);
                Security::audit('clinica.inadimplente', 'clinic', $clinicId, ['origem' => 'automatico']);
                notify(null, $clinicId, 'Sua clínica está inadimplente: há comissão vencida. Regularize para voltar a receber clientes.', 'painel/fechamentos', 'cobranca');
            }
            $dias = (int)setting('cobranca_suspende_dias', 0);
            if ($dias > 0 && $c['status'] === 'ativa' && $venc <= date('Y-m-d', strtotime("-$dias days"))) {
                DB::update('clinics', ['status' => 'suspensa', 'suspensa_por_debito' => 1, 'motivo_status' => 'Comissão vencida em ' . date_br($venc, false)], 'id = :id', ['id' => $clinicId]);
                Security::audit('clinica.suspender', 'clinic', $clinicId, ['motivo' => 'comissão vencida']);
                notify(null, $clinicId, 'Sua clínica foi suspensa por comissão vencida.', 'painel/fechamentos', 'conta');
            }
            return;
        }
        if ((int)$c['inadimplente'] === 1) self::release($clinicId);
    }

    public static function markDebtor(int $clinicId): void
    {
        DB::update('clinics', ['inadimplente' => 2, 'inadimplente_desde' => now()], 'id = :id', ['id' => $clinicId]);
        notify(null, $clinicId, 'Sua clínica foi marcada como inadimplente. Fale com a Facilit Saúde para regularizar.', 'painel/fechamentos', 'cobranca');
    }

    public static function release(int $clinicId): void
    {
        DB::update('clinics', ['inadimplente' => 0, 'inadimplente_desde' => null], 'id = :id', ['id' => $clinicId]);
        // Só reativa quem foi suspenso por dívida; suspensão feita pelo administrador continua valendo
        DB::run("UPDATE clinics SET status = 'ativa', suspensa_por_debito = 0, motivo_status = NULL WHERE id = ? AND status = 'suspensa' AND suspensa_por_debito = 1", [$clinicId]);
        notify(null, $clinicId, 'Situação regularizada: sua clínica voltou a receber clientes.', 'painel', 'cobranca');
    }

    /* ---------- Relatório por período ---------- */

    /** Comissão por clínica: retida no split (pedidos do site) e a receber (pagos na clínica). */
    public static function report(array $faixa): array
    {
        $out = [];
        $zero = ['site_n' => 0, 'site_v' => 0.0, 'site_c' => 0.0, 'cli_n' => 0, 'cli_v' => 0.0, 'cli_c' => 0.0, 'saldo' => 0.0, 'inadimplente' => 0];
        $add = function (string $pre, array $rows) use (&$out, $zero) {
            foreach ($rows as $r) {
                $out[$r['id']] ??= $zero + ['id' => (int)$r['id'], 'nome' => $r['nome'], 'inadimplente' => (int)$r['inadimplente']];
                $out[$r['id']]['inadimplente'] = (int)$r['inadimplente'];
                $out[$r['id']][$pre . '_n'] = (int)$r['n'];
                $out[$r['id']][$pre . '_v'] = (float)$r['v'];
                $out[$r['id']][$pre . '_c'] = (float)$r['com'];
            }
        };
        $add('site', DB::all("SELECT c.id, c.nome, c.inadimplente, COUNT(*) AS n, SUM(o.total) AS v, SUM(o.commission_value) AS com FROM orders o JOIN clinics c ON c.id = o.clinic_id
            WHERE o.paid_at BETWEEN ? AND ? AND o.status NOT IN ('cancelado','estornado') GROUP BY c.id, c.nome, c.inadimplente", $faixa));
        $add('cli', DB::all("SELECT c.id, c.nome, c.inadimplente, COUNT(*) AS n, SUM(r.valor_pago) AS v, SUM(r.commission_value) AS com FROM referrals r JOIN clinics c ON c.id = r.clinic_id
            WHERE r.done_at BETWEEN ? AND ? AND r.status = 'atendido' AND r.forma = 'clinica' GROUP BY c.id, c.nome, c.inadimplente", $faixa));
        foreach (DB::all("SELECT clinic_id, SUM(total_comissao - recebido) AS s FROM closings WHERE status IN ('aberto','parcial') GROUP BY clinic_id") as $r) {
            if (isset($out[$r['clinic_id']])) $out[$r['clinic_id']]['saldo'] = (float)$r['s'];
        }
        usort($out, fn($a, $b) => ($b['site_c'] + $b['cli_c'] <=> $a['site_c'] + $a['cli_c']) ?: strcmp($a['nome'], $b['nome']));
        return $out;
    }

    /** Lançamentos de uma clínica no período (site + balcão), do mais novo para o mais antigo. */
    public static function entries(int $clinicId, array $faixa): array
    {
        $p = [$clinicId, ...$faixa];
        $l = DB::all("SELECT o.codigo, o.paid_at AS data, u.nome AS cliente, 'site' AS forma, o.total AS valor, o.commission_pct AS pct, o.commission_value AS comissao, NULL AS closing_id
            FROM orders o JOIN users u ON u.id = o.user_id WHERE o.clinic_id = ? AND o.paid_at BETWEEN ? AND ? AND o.status NOT IN ('cancelado','estornado')", $p);
        $l = array_merge($l, DB::all("SELECT r.codigo, r.done_at AS data, ct.nome AS cliente, 'clinica' AS forma, r.valor_pago AS valor, r.commission_pct AS pct, r.commission_value AS comissao, r.closing_id
            FROM referrals r JOIN contacts ct ON ct.id = r.contact_id WHERE r.clinic_id = ? AND r.done_at BETWEEN ? AND ? AND r.status = 'atendido' AND r.forma = 'clinica'", $p));
        usort($l, fn($a, $b) => strcmp($b['data'], $a['data']));
        return $l;
    }
}
