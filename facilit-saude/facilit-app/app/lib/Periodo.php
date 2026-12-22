<?php
declare(strict_types=1);

/** Períodos de cobrança e de relatório: semanal (seg–dom), quinzenal (1–15 e 16–fim) e mensal. */
final class Periodo
{
    public const TIPOS = ['semanal' => 'Semanal', 'quinzenal' => 'Quinzenal', 'mensal' => 'Mensal'];

    public static function tipo(?string $t): string
    {
        return isset(self::TIPOS[$t ?? '']) ? $t : 'mensal';
    }

    /** @return array{0:string,1:string} primeiro e último dia do período que contém a data */
    public static function limites(string $tipo, string $data): array
    {
        $t = strtotime($data);
        if ($tipo === 'semanal') {
            $seg = strtotime('-' . ((int)date('N', $t) - 1) . ' days', $t);
            return [date('Y-m-d', $seg), date('Y-m-d', strtotime('+6 days', $seg))];
        }
        if ($tipo === 'quinzenal') {
            return (int)date('j', $t) <= 15 ? [date('Y-m-01', $t), date('Y-m-15', $t)] : [date('Y-m-16', $t), date('Y-m-t', $t)];
        }
        return [date('Y-m-01', $t), date('Y-m-t', $t)];
    }

    /** Lê o período escolhido na tela (?tipo=semanal&data=2026-12-22). */
    public static function daTela(string $padrao = 'mensal'): array
    {
        $tipo = self::tipo(is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : $padrao);
        $d = is_string($_GET['data'] ?? null) ? DateTime::createFromFormat('!Y-m-d', $_GET['data']) : false;
        $data = $d ? $d->format('Y-m-d') : date('Y-m-d');
        [$de, $ate] = self::limites($tipo, $data);
        return ['tipo' => $tipo, 'de' => $de, 'ate' => $ate,
            'anterior' => date('Y-m-d', strtotime('-1 day', strtotime($de))), 'proximo' => date('Y-m-d', strtotime('+1 day', strtotime($ate))),
            'data' => $data, 'faixa' => [$de . ' 00:00:00', $ate . ' 23:59:59']];
    }
}
