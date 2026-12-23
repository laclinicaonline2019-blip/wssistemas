<?php
declare(strict_types=1);

/**
 * Sorteio mensal com cupons. É opcional: vem desligado e o administrador liga em Admin → Sorteio.
 * Desligado, o valor que o cliente informa continua sendo conferido com o da clínica, mas não sai cupom.
 *  - Pago na clínica: o cliente informa quanto pagou (WhatsApp ou página do orçamento). Os cupons só
 *    saem quando o valor bate com o registrado pela clínica; se não bater, vai para o administrador.
 *  - Pago pelo site: o valor já é conhecido, os cupons saem quando o atendimento é confirmado.
 *  - O ganhador sai do número da Loteria Federal, para qualquer pessoa poder conferir.
 */
final class Premiacao
{
    public static function regras(): array
    {
        return ['valor' => max(1, (float)setting('sorteio_valor_cupom', 100)), 'indicacao' => max(0, (int)setting('sorteio_cupons_indicacao', 1)),
            'ganhadores' => max(1, min(10, (int)setting('sorteio_ganhadores', 1))), 'premio' => (string)setting('sorteio_premio', ''),
            'autorizacao' => (string)setting('sorteio_autorizacao', '')];
    }

    public static function ativo(): bool
    {
        return setting('sorteio_ativo', '0') === '1';
    }

    /** Só concorre atendimento registrado com o sorteio ligado; os anteriores não entram depois. */
    private static function participa(array $r): bool
    {
        return self::ativo() && (string)$r['done_at'] >= (string)setting('sorteio_ativado_em', '');
    }

    public static function mes(?string $m): string
    {
        return $m !== null && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) ? $m : date('Y-m');
    }

    /* ---------- Valor informado pelo cliente ---------- */

    /** Atendimento a que o cliente deve estar se referindo, quando só existe um possível. */
    public static function guessReferral(int $contactId): ?array
    {
        foreach (["r.status IN ('aceito','atendido')", "r.status IN ('enviado','respondido')"] as $w) {
            $l = DB::all(Referrals::SELECT . " LEFT JOIN payment_claims pc ON pc.referral_id = r.id
                WHERE r.contact_id = ? AND r.clinic_id IS NOT NULL AND r.order_id IS NULL AND pc.id IS NULL AND $w ORDER BY r.id DESC LIMIT 2", [$contactId]);
            if ($l) return count($l) === 1 ? $l[0] : null;
        }
        return null;
    }

    /** @return string situação da conferência: pendente, divergente ou confirmado */
    public static function claim(array $r, float $valor, string $via): string
    {
        if ($valor <= 0 || $valor > 500000) throw new RuntimeException('Informe o valor que você pagou. Ex.: 150,00.');
        if ($r['order_id']) throw new RuntimeException('Este atendimento foi pago pelo site, então o valor já está registrado.');
        if (!$r['clinic_id'] || !in_array($r['status'], ['enviado', 'respondido', 'aceito', 'atendido'], true)) throw new RuntimeException('Este orçamento não está ativo.');
        DB::tx(function () use ($r, $valor, $via) {
            self::lock();
            $c = DB::one('SELECT * FROM payment_claims WHERE referral_id = ?', [$r['id']]);
            if ($c && $c['status'] === 'confirmado') throw new RuntimeException('Este pagamento já foi confirmado.');
            if ($c) DB::update('payment_claims', ['valor' => $valor, 'via' => $via, 'status' => 'pendente'], 'id = :id', ['id' => $c['id']]);
            else DB::insert('payment_claims', ['contact_id' => $r['contact_id'], 'referral_id' => $r['id'], 'valor' => $valor, 'via' => $via, 'created_at' => now()]);
        });
        if ($r['status'] !== 'atendido') {
            notify(null, (int)$r['clinic_id'], mb_substr($r['cliente'], 0, 80) . ' informou que pagou na clínica (' . $r['codigo'] . '). Registre o atendimento.', 'painel/orcamentos/' . $r['id'], 'orcamento');
        }
        self::check((int)$r['id']);
        return (string)DB::value('SELECT status FROM payment_claims WHERE referral_id = ?', [$r['id']]);
    }

    /** Compara o que o cliente disse com o que a clínica registrou e emite (ou refaz) os cupons. */
    public static function check(int $referralId): void
    {
        $confirmou = false;
        $novos = DB::tx(function () use ($referralId, &$confirmou) {
            self::lock();
            $r = Referrals::find($referralId);
            if (!$r || $r['status'] !== 'atendido') return [];
            if ($r['forma'] === 'clinica') {
                $c = DB::one('SELECT * FROM payment_claims WHERE referral_id = ?', [$referralId]);
                if (!$c) return [];
                $bate = abs((float)$c['valor'] - (float)$r['valor_pago']) < 0.005;
                DB::update('payment_claims', ['status' => $bate ? 'confirmado' : 'divergente', 'conferido_em' => now()], 'id = :id', ['id' => $c['id']]);
                if (!$bate) { self::revoke($referralId); return []; }
                $confirmou = $c['status'] !== 'confirmado';
            }
            return self::issue($r);
        });
        if (!$novos && !$confirmou) return;
        $r = Referrals::find($referralId);
        if (!$novos) {
            $baixo = self::participa($r) && (float)$r['valor_pago'] < self::regras()['valor'];
            WhatsApp::send($r['cliente_telefone'], 'Pagamento de ' . money($r['valor_pago']) . ' confirmado! '
                . ($baixo ? 'Os cupons do sorteio são para atendimentos a partir de ' . money(self::regras()['valor']) . '.' : 'Obrigado por usar a Facilit Saúde.'),
                ['contact_id' => $r['contact_id'], 'referral_id' => $r['id']]);
            return;
        }
        WhatsApp::send($r['cliente_telefone'], 'Pagamento de ' . money($r['valor_pago']) . ' confirmado! Seus cupons do sorteio: ' . self::faixa($novos) . '. Boa sorte!',
            ['contact_id' => $r['contact_id'], 'referral_id' => $r['id']]);
    }

    /** Emite os cupons que faltam. Se o valor foi corrigido para menos, cancela o excedente. */
    private static function issue(array $r): array
    {
        $g = self::regras();
        $qtd = (int)floor(((float)$r['valor_pago'] + 0.0001) / $g['valor']);
        $tem = DB::all("SELECT id FROM raffle_coupons WHERE referral_id = ? AND origem = 'pagamento' AND cancelado_em IS NULL ORDER BY id", [$r['id']]);
        foreach (array_slice($tem, $qtd) as $x) DB::run('UPDATE raffle_coupons SET cancelado_em = ? WHERE id = ?', [now(), $x['id']]);
        if (!self::participa($r)) return [];
        $novos = self::add((int)$r['contact_id'], (int)$r['id'], 'pagamento', $qtd - count($tem));
        // Quem indicou ganha uma vez só, no primeiro atendimento confirmado da pessoa indicada
        $pad = (int)DB::value('SELECT indicado_por FROM contacts WHERE id = ?', [$r['contact_id']]);
        if ($pad && $g['indicacao'] && !DB::value("SELECT COUNT(*) FROM raffle_coupons rc JOIN referrals r ON r.id = rc.referral_id
                WHERE rc.origem = 'indicacao' AND rc.cancelado_em IS NULL AND r.contact_id = ?", [$r['contact_id']])) {
            self::add($pad, (int)$r['id'], 'indicacao', $g['indicacao']);
        }
        return $novos;
    }

    private static function add(int $contactId, int $referralId, string $origem, int $qtd): array
    {
        $mes = date('Y-m');
        $n = (int)DB::value('SELECT COALESCE(MAX(numero),0) FROM raffle_coupons WHERE mes = ?', [$mes]);
        $out = [];
        for ($i = 0; $i < $qtd; $i++) {
            DB::insert('raffle_coupons', ['mes' => $mes, 'numero' => ++$n, 'contact_id' => $contactId, 'referral_id' => $referralId, 'origem' => $origem, 'created_at' => now()]);
            $out[] = $n;
        }
        return $out;
    }

    /** Atendimento cancelado ou estornado: os cupons dele deixam de concorrer. */
    public static function revoke(int $referralId): void
    {
        DB::run('UPDATE raffle_coupons SET cancelado_em = ? WHERE referral_id = ? AND cancelado_em IS NULL', [now(), $referralId]);
    }

    /** Fila única para emitir números em sequência, sem repetir, mesmo com vários acessos juntos. */
    private static function lock(): void
    {
        DB::run("UPDATE settings SET valor = ? WHERE chave = 'sorteio_trava'", [bin2hex(random_bytes(8))]);
    }

    public static function num(int $n): string
    {
        return str_pad((string)$n, 5, '0', STR_PAD_LEFT);
    }

    /** Texto curto com os números: "00001 a 00004". */
    public static function faixa(array $n): string
    {
        return count($n) > 3 ? self::num(min($n)) . ' a ' . self::num(max($n)) : implode(', ', array_map([self::class, 'num'], $n));
    }

    /* ---------- Sorteio ---------- */

    /** Clientes que concorrem no mês, com os cupons válidos. */
    public static function participantes(string $mes): array
    {
        return DB::all("SELECT c.id, c.nome, c.telefone, COUNT(*) AS cupons, SUM(CASE WHEN rc.origem = 'indicacao' THEN 1 ELSE 0 END) AS indicacao, MIN(rc.numero) AS menor
            FROM raffle_coupons rc JOIN contacts c ON c.id = rc.contact_id WHERE rc.mes = ? AND rc.cancelado_em IS NULL GROUP BY c.id, c.nome, c.telefone ORDER BY cupons DESC, menor", [$mes]);
    }

    /**
     * Regra pública: resto da divisão do número da Loteria Federal pela quantidade de cupons válidos
     * dá a posição do cupom ganhador na lista (0 = primeiro). Os demais ganhadores são os próximos
     * cupons da lista, pulando quem já ganhou.
     */
    public static function draw(string $mes, string $loteria): int
    {
        if ($mes >= date('Y-m')) throw new RuntimeException('O sorteio só pode ser feito depois que o mês termina.');
        if (!preg_match('/^\d{5,6}$/', $loteria)) throw new RuntimeException('Informe o número do 1º prêmio da Loteria Federal, com 5 ou 6 dígitos.');
        $g = self::regras();
        if ($g['premio'] === '') throw new RuntimeException('Descreva o prêmio nas regras antes do sorteio.');
        return DB::tx(function () use ($mes, $loteria, $g) {
            self::lock();
            if (DB::value('SELECT COUNT(*) FROM prizes WHERE mes = ?', [$mes])) throw new RuntimeException('O sorteio deste mês já foi feito.');
            $l = DB::all('SELECT numero, contact_id FROM raffle_coupons WHERE mes = ? AND cancelado_em IS NULL ORDER BY numero', [$mes]);
            $n = count($l);
            if (!$n) throw new RuntimeException('Nenhum cupom válido neste mês.');
            $ganhou = [];
            for ($i = 0; $i < $n && count($ganhou) < $g['ganhadores']; $i++) {
                $c = $l[((int)$loteria + $i) % $n];
                if (isset($ganhou[$c['contact_id']])) continue;
                $ganhou[$c['contact_id']] = true;
                DB::insert('prizes', ['mes' => $mes, 'posicao' => count($ganhou), 'contact_id' => $c['contact_id'], 'cupom' => $c['numero'], 'premio' => $g['premio'],
                    'loteria' => $loteria, 'participantes' => $n, 'autorizacao' => $g['autorizacao'] ?: null, 'created_at' => now()]);
            }
            return count($ganhou);
        });
    }
}
