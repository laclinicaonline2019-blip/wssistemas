<?php
declare(strict_types=1);

/**
 * Avaliações públicas: só quem teve o atendimento realizado pode avaliar (uma vez por pedido).
 * A nota geral é a média de quatro critérios de qualidade; a clínica pode responder em público.
 */
final class Reviews
{
    public const CRITERIOS = [
        'nota_atendimento'  => 'Atendimento e educação da equipe',
        'nota_pontualidade' => 'Pontualidade / tempo de espera',
        'nota_estrutura'    => 'Estrutura e limpeza do local',
        'nota_explicacao'   => 'Explicações e clareza',
    ];

    public static function recalc(int $clinicId): void
    {
        $agg = DB::one('SELECT AVG(nota) AS m, COUNT(*) AS n FROM reviews WHERE clinic_id = ? AND oculta = 0', [$clinicId]);
        DB::update('clinics', ['rating_avg' => round((float)$agg['m'], 2), 'rating_count' => (int)$agg['n']], 'id = :id', ['id' => $clinicId]);
    }

    /** Médias por critério, distribuição de estrelas e % que recomendam. */
    public static function summary(int $clinicId): array
    {
        $s = DB::one('SELECT COUNT(*) AS n, AVG(nota) AS geral, AVG(nota_atendimento) AS nota_atendimento, AVG(nota_pontualidade) AS nota_pontualidade,
                             AVG(nota_estrutura) AS nota_estrutura, AVG(nota_explicacao) AS nota_explicacao, AVG(recomenda) AS recomenda,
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
