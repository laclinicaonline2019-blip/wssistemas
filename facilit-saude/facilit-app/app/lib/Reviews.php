<?php
declare(strict_types=1);

/**
 * Avaliações públicas: só quem pagou e teve o atendimento validado pelo voucher pode avaliar (uma vez por pedido).
 * A nota da clínica é a média dos critérios dela; a satisfação com o Facilit Saúde é guardada à parte.
 */
final class Reviews
{
    public const CRITERIOS = [
        'nota_atendimento'  => 'Qualidade do atendimento',
        'nota_pontualidade' => 'Pontualidade',
        'nota_organizacao'  => 'Organização',
        'nota_limpeza'      => 'Limpeza',
        'nota_cordialidade' => 'Cordialidade',
        'nota_geral'        => 'Experiência geral',
    ];
    public const PLATAFORMA = ['nota_facilit' => 'Satisfação com o Facilit Saúde'];
    public const SELO = 'Cliente verificado — atendimento realizado.';
    private const MOTIVOS = ['ofensa' => 'Ofensa ou discriminação', 'dados' => 'Expõe dados pessoais ou de saúde', 'propaganda' => 'Propaganda ou contato comercial', 'falsa' => 'Fraude comprovada', 'legal' => 'Ordem judicial ou legal'];

    /** Motivos aceitos para esconder uma avaliação. Nota baixa ou crítica não é motivo. */
    public static function motivos(): array { return self::MOTIVOS; }

    public static function podeAvaliar(array $o): bool
    {
        return $o['paid_at'] && in_array($o['status'], ['pago', 'confirmado', 'agendado', 'realizado'], true) && ($o['status'] === 'realizado' || Vouchers::usou((int)$o['id']))
            && !DB::value('SELECT COUNT(*) FROM reviews WHERE order_id = ?', [$o['id']]);
    }

    /** A conta do cliente é da própria clínica (mesmo e-mail, telefone ou CPF)? */
    public static function propria(array $user, int $clinicId): bool
    {
        $c = DB::one('SELECT c.telefone, c.whatsapp, c.email, u.telefone AS gt, u.email AS ge, u.cpf AS gcpf, u.id AS gid FROM clinics c JOIN users u ON u.id = c.user_id WHERE c.id = ?', [$clinicId]);
        $fim = fn($t) => substr(only_digits((string)$t), -8);
        $tel = $fim($user['telefone']);
        foreach (DB::all('SELECT u.id, u.email, u.telefone, u.cpf FROM clinic_users v JOIN users u ON u.id = v.user_id WHERE v.clinic_id = ?', [$clinicId]) as $m) {
            if ((int)$m['id'] === (int)$user['id'] || mb_strtolower($m['email']) === mb_strtolower($user['email']) || (strlen($tel) === 8 && $tel === $fim($m['telefone'])) || (only_digits((string)$user['cpf']) !== '' && only_digits((string)$user['cpf']) === only_digits((string)$m['cpf']))) return true;
        }
        return (int)$c['gid'] === (int)$user['id'] || in_array(mb_strtolower($user['email']), array_map('mb_strtolower', array_filter([$c['email'], $c['ge']])), true)
            || (strlen($tel) === 8 && in_array($tel, array_map($fim, [$c['telefone'], $c['whatsapp'], $c['gt']]), true))
            || (only_digits((string)$user['cpf']) !== '' && only_digits((string)$user['cpf']) === only_digits((string)$c['gcpf']));
    }

    /** Pedido automático de avaliação, uma vez, quando o voucher é usado. */
    public static function pedir(int $orderId): void
    {
        if (!DB::run('UPDATE orders SET avaliacao_pedida_em = ? WHERE id = ? AND avaliacao_pedida_em IS NULL', [now(), $orderId])->rowCount()) return;
        $o = Orders::find($orderId);
        $u = DB::one('SELECT * FROM users WHERE id = ?', [$o['user_id']]);
        $c = (string)DB::value('SELECT nome FROM clinics WHERE id = ?', [$o['clinic_id']]);
        $link = url('pedido/' . $o['codigo']) . '#avaliar';
        notify((int)$o['user_id'], null, 'Como foi seu atendimento? Avalie a clínica e o Facilit Saúde.', 'pedido/' . $o['codigo'], 'avaliacao');
        $t = 'Olá, ' . explode(' ', $u['nome'])[0] . '! Seu atendimento em ' . $c . " foi registrado.\n\nSua opinião é muito importante! Avalie seu atendimento e conheça nossas campanhas mensais de brindes e benefícios.\n\nAvaliar: " . $link
            . "\nClube de Benefícios: " . url('clube') . "\n\nA avaliação é voluntária. Nenhum benefício depende da nota ou do comentário.";
        Mailer::send($u['email'], 'Como foi seu atendimento? — Facilit Saúde', $t);
        WhatsApp::paraCliente($u, $t, 'wa_modelo_avaliacao', [explode(' ', $u['nome'])[0], $c, $link]);
    }

    public static function recalc(int $clinicId): void
    {
        $agg = DB::one('SELECT AVG(nota) AS m, COUNT(*) AS n FROM reviews WHERE clinic_id = ? AND oculta = 0', [$clinicId]);
        DB::update('clinics', ['rating_avg' => round((float)$agg['m'], 2), 'rating_count' => (int)$agg['n']], 'id = :id', ['id' => $clinicId]);
    }

    /** Médias por critério, distribuição de estrelas e % que recomendam. */
    public static function summary(int $clinicId): array
    {
        $s = DB::one('SELECT COUNT(*) AS n, AVG(nota) AS geral, ' . implode(', ', array_map(fn($k) => "AVG($k) AS $k", array_keys(self::CRITERIOS + self::PLATAFORMA))) . ', AVG(recomenda) AS recomenda,
                             SUM(CASE WHEN resposta IS NOT NULL THEN 1 ELSE 0 END) AS respondidas
                      FROM reviews WHERE clinic_id = ? AND oculta = 0', [$clinicId]);
        $dist = array_fill(1, 5, 0);
        foreach (DB::all('SELECT nota FROM reviews WHERE clinic_id = ? AND oculta = 0', [$clinicId]) as $r) {
            $dist[max(1, min(5, (int)round((float)$r['nota'])))]++;
        }
        $s['dist'] = $dist;
        return $s;
    }

    public static function list(int $clinicId, int $limit = 20, string $ordem = 'recentes'): array
    {
        $order = match ($ordem) { 'melhores' => 'r.nota DESC, r.id DESC', 'piores' => 'r.nota ASC, r.id DESC', default => 'r.id DESC' };
        return DB::all("SELECT r.*, u.nome, (SELECT " . DB::groupConcat('titulo') . " FROM order_items WHERE order_id = r.order_id) AS servico
                        FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.clinic_id = ? AND r.oculta = 0 ORDER BY $order LIMIT $limit", [$clinicId]);
    }

    /** Nome curto para exibição pública (privacidade): "Francisca L." */
    public static function publicName(string $nome): string
    {
        $p = preg_split('/\s+/', trim($nome));
        return $p[0] . (count($p) > 1 ? ' ' . mb_substr(end($p), 0, 1) . '.' : '');
    }
}
