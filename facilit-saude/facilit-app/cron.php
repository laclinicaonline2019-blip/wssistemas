<?php
declare(strict_types=1);

/**
 * Rotina diária opcional. No cPanel → Tarefas Cron, uma vez por dia:
 *   php /home/SEU_USUARIO/facilit-app/cron.php
 */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/app/bootstrap.php';

try {
    Upgrade::run();
    Orders::expireStale();
    Commission::applyDue();
    Promos::aplicar();
    Fechamento::daily();
    if (Conciliacao::ready()) {
        $r = Conciliacao::run(date('Y-m-d', strtotime('-60 days')), date('Y-m-d'));
        echo $r['pedidos'] . ' pedidos conferidos, ' . Conciliacao::abertas() . " divergências em aberto.\n";
    }
} catch (Throwable $e) {
    log_app('Cron falhou', ['erro' => $e->getMessage()]);
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
