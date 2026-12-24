<?php
declare(strict_types=1);

/**
 * Clube de Benefícios e Premiações. Participar é voluntário e não depende de avaliação, de nota nem de comentário:
 * só contam atendimentos pagos e realizados no período.
 * "beneficio": quem cumpre a regra recebe, até acabar a quantidade. "promocional" (sorteio, concurso, vale-brinde): fica bloqueada até haver autorização e parecer jurídico.
 */
final class Clube
{
    public const MODALIDADES = ['beneficio' => 'Benefício para quem cumpre a regra', 'promocional' => 'Sorteio, concurso ou vale-brinde (exige autorização)'];

    public static function find(int $id): ?array { return DB::one('SELECT * FROM club_campaigns WHERE id = ?', [$id]); }

    /** O que falta para publicar. Vazio = pode. */
    public static function pendencias(array $k): array
    {
        $r = [];
        if (mb_strlen(trim($k['regulamento'])) < 50) $r[] = 'escrever o regulamento';
        if ($k['modalidade'] === 'promocional') {
            if (trim((string)$k['autorizacao']) === '') $r[] = 'informar o número da autorização do Ministério da Fazenda';
            if (!$k['validacao_juridica_em']) $r[] = 'confirmar a validação jurídica';
        }
        return $r;
    }

    public static function publicadas(): array
    {
        return array_filter(DB::all("SELECT * FROM club_campaigns WHERE status IN ('publicada','encerrada') ORDER BY status = 'publicada' DESC, fim DESC LIMIT 60"), fn($k) => !self::pendencias($k));
    }

    private static function sql(array $k): array
    {
        return ["SELECT o.user_id, COUNT(*) AS n, SUM(o.total) AS valor, MAX(o.done_at) AS ultimo FROM orders o
            WHERE o.status = 'realizado' AND o.paid_at IS NOT NULL AND o.done_at BETWEEN ? AND ?" . ($k['clinic_id'] ? ' AND o.clinic_id = ' . (int)$k['clinic_id'] : '')
            . ' GROUP BY o.user_id HAVING COUNT(*) >= ? AND SUM(o.total) >= ?', [$k['inicio'] . ' 00:00:00', $k['fim'] . ' 23:59:59', (int)$k['min_atendimentos'], $k['min_valor']]];
    }

    /** Quem pediu para participar, com a situação da regra. */
    public static function participantes(array $k): array
    {
        [$s, $p] = self::sql($k);
        return DB::all("SELECT p.*, u.nome, u.cidade, e.n, e.valor, e.ultimo, a.id AS premio_id, a.brinde, a.entregue_em FROM club_participants p JOIN users u ON u.id = p.user_id
            LEFT JOIN ($s) e ON e.user_id = p.user_id LEFT JOIN club_awards a ON a.club_id = p.club_id AND a.user_id = p.user_id
            WHERE p.club_id = ? ORDER BY e.n IS NULL, e.ultimo, p.created_at", [...$p, $k['id']]);
    }

    public static function elegivel(array $k, int $userId): bool
    {
        [$s, $p] = self::sql($k);
        return (bool)DB::value("SELECT COUNT(*) FROM ($s) e WHERE e.user_id = ?", [...$p, $userId]);
    }

    public static function participar(array $k, int $userId, bool $divulga): void
    {
        if ($k['status'] !== 'publicada' || self::pendencias($k)) throw new RuntimeException('Esta campanha não está aberta.');
        if ($k['fim'] < date('Y-m-d')) throw new RuntimeException('O período desta campanha terminou.');
        if (DB::value('SELECT COUNT(*) FROM club_participants WHERE club_id = ? AND user_id = ?', [$k['id'], $userId])) {
            DB::run('UPDATE club_participants SET divulga_nome = ? WHERE club_id = ? AND user_id = ?', [(int)$divulga, $k['id'], $userId]);
        } else DB::insert('club_participants', ['club_id' => $k['id'], 'user_id' => $userId, 'divulga_nome' => (int)$divulga, 'created_at' => now()]);
    }

    public static function premiar(array $k, int $userId, string $brinde): void
    {
        if (self::pendencias($k)) throw new RuntimeException('Premiação bloqueada: falta ' . implode(' e ', self::pendencias($k)) . '.');
        if ($k['status'] === 'rascunho') throw new RuntimeException('Publique a campanha antes.');
        if ($k['modalidade'] === 'promocional' && $k['apuracao'] > date('Y-m-d')) throw new RuntimeException('A apuração só acontece a partir de ' . date_br($k['apuracao'], false) . '.');
        if (!DB::value('SELECT COUNT(*) FROM club_participants WHERE club_id = ? AND user_id = ?', [$k['id'], $userId])) throw new RuntimeException('Esta pessoa não pediu para participar.');
        if (!self::elegivel($k, $userId)) throw new RuntimeException('Esta pessoa ainda não cumpre a regra (atendimentos pagos e realizados no período).');
        DB::tx(function () use ($k, $userId, $brinde) {
            if (DB::driver() !== 'sqlite') DB::value('SELECT id FROM club_campaigns WHERE id = ? FOR UPDATE', [$k['id']]);
            if ((int)DB::value('SELECT COUNT(*) FROM club_awards WHERE club_id = ?', [$k['id']]) >= (int)$k['quantidade']) throw new RuntimeException('A quantidade de brindes acabou.');
            if (DB::value('SELECT COUNT(*) FROM club_awards WHERE club_id = ? AND user_id = ?', [$k['id'], $userId])) throw new RuntimeException('Esta pessoa já foi contemplada nesta campanha.');
            DB::insert('club_awards', ['club_id' => $k['id'], 'user_id' => $userId, 'brinde' => mb_substr($brinde !== '' ? $brinde : strtok($k['brindes'], "\n"), 0, 190), 'created_at' => now()]);
            notify($userId, null, 'Você foi contemplado(a) na campanha "' . mb_substr($k['nome'], 0, 120) . '" do Clube Facilit Saúde.', 'clube/' . $k['id'], 'clube');
        });
    }

    /** Contemplados para a página pública. Sem autorização, aparece só o número do participante. */
    public static function contemplados(array $k): array
    {
        if (!(int)$k['divulgar']) return [];
        return array_map(fn($a) => ['nome' => (int)$a['divulga_nome'] ? Reviews::publicName($a['nome']) : 'Participante nº ' . $a['id'], 'brinde' => $a['brinde'], 'data' => $a['created_at']],
            DB::all('SELECT a.*, u.nome, p.divulga_nome FROM club_awards a JOIN users u ON u.id = a.user_id LEFT JOIN club_participants p ON p.club_id = a.club_id AND p.user_id = a.user_id WHERE a.club_id = ? ORDER BY a.id', [$k['id']]));
    }
}
