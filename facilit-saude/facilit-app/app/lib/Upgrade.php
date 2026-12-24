<?php
declare(strict_types=1);

/**
 * Atualiza o banco de quem já tem o sistema instalado, sem apagar nada.
 * Roda sozinho no primeiro acesso depois de trocar os arquivos (e no instalador).
 */
final class Upgrade
{
    public const VERSAO = 4;

    public static function run(): void
    {
        if ((int)DB::value("SELECT valor FROM settings WHERE chave = 'schema_versao'") >= self::VERSAO) return;
        $mysql = DB::driver() !== 'sqlite';
        if ($mysql) DB::value("SELECT GET_LOCK(CONCAT('facilit_upgrade_', MD5(DATABASE())), 30)"); // um acesso atualiza, os outros esperam
        try {
            if ((int)DB::value("SELECT valor FROM settings WHERE chave = 'schema_versao'") >= self::VERSAO) return;
            self::v2();
            self::file('upgrade-3.sql');
            self::v4();
            foreach (['sorteio_trava', 'rotina_financeira_em'] as $k) {
                if (!DB::value('SELECT COUNT(*) FROM settings WHERE chave = ?', [$k])) set_setting($k, '');
            }
            set_setting('schema_versao', (string)self::VERSAO);
        } finally {
            if ($mysql) DB::value("SELECT RELEASE_LOCK(CONCAT('facilit_upgrade_', MD5(DATABASE())))");
        }
    }

    private static function v2(): void
    {
        foreach ([
            'fechamento_ciclo'    => "VARCHAR(12) NOT NULL DEFAULT 'mensal'",
            'inadimplente'        => 'TINYINT NOT NULL DEFAULT 0',
            'inadimplente_desde'  => 'DATETIME NULL',
            'suspensa_por_debito' => 'TINYINT NOT NULL DEFAULT 0',
        ] as $col => $def) self::addColumn('clinics', $col, $def);

        self::file('upgrade-2.sql');
    }

    /** Campanhas, vouchers por procedimento, moderação, novas notas da avaliação e Clube de Benefícios. */
    private static function v4(): void
    {
        self::file('upgrade-4.sql');
        foreach ([
            ['offers', 'sessoes', 'INT NOT NULL DEFAULT 1'],
            ['order_items', 'sessoes', 'INT NOT NULL DEFAULT 1'],
            ['order_items', 'validade_dias', 'INT NULL'],
            ['order_items', 'campaign_id', 'INT UNSIGNED NULL'],
            ['order_items', 'condicoes', 'TEXT NULL'],
            ['order_items', 'preparo', 'TEXT NULL'],
            ['orders', 'avaliacao_pedida_em', 'DATETIME NULL'],
            ['orders', 'contato_liberado_em', 'DATETIME NULL'],
            ['clinics', 'campanha_limite', 'INT NULL'],
            ['clinics', 'campanha_admin', 'TINYINT NOT NULL DEFAULT 0'],
            ['clinic_photos', 'aprovada', 'TINYINT NOT NULL DEFAULT 1'],
            ['users', 'aceita_whatsapp_em', 'DATETIME NULL'],
            ['reviews', 'nota_organizacao', 'INT NULL'],
            ['reviews', 'nota_limpeza', 'INT NULL'],
            ['reviews', 'nota_cordialidade', 'INT NULL'],
            ['reviews', 'nota_geral', 'INT NULL'],
            ['reviews', 'nota_facilit', 'INT NULL'],
            ['reviews', 'motivo_oculta', 'VARCHAR(255) NULL'],
        ] as [$t, $c, $def]) self::addColumn($t, $c, DB::driver() === 'sqlite' ? str_replace(' UNSIGNED', '', $def) : $def);
        if (DB::driver() !== 'sqlite') {
            // Notas da avaliação antiga continuam guardadas; as avaliações novas não usam estas duas
            DB::pdo()->exec('ALTER TABLE reviews MODIFY nota_estrutura INT NULL, MODIFY nota_explicacao INT NULL');
        }
        try {
            DB::pdo()->exec('CREATE INDEX idx_items_campanha ON order_items (campaign_id)');
        } catch (PDOException $e) {
            if (!preg_match('/duplicate key name|already exists/i', $e->getMessage())) throw $e;
        }
        // Quem já pagou e ainda não foi atendido recebe os vouchers novos; o código antigo continua valendo
        foreach (DB::all("SELECT id FROM orders WHERE paid_at IS NOT NULL AND status IN ('pago','confirmado','agendado')") as $o) Vouchers::issue((int)$o['id']);
    }

    /** MySQL confirma cada CREATE na hora; por isso todo passo pode ser repetido sem erro. */
    private static function file(string $nome): void
    {
        foreach (self::statements((string)file_get_contents(APP_ROOT . '/database/' . $nome)) as $sql) {
            try {
                DB::pdo()->exec($sql);
            } catch (PDOException $e) {
                if (!preg_match('/duplicate key name|already exists/i', $e->getMessage())) throw $e;
            }
        }
    }

    private static function addColumn(string $table, string $col, string $def): void
    {
        try {
            DB::pdo()->exec("ALTER TABLE $table ADD COLUMN $col $def");
        } catch (PDOException $e) {
            if (!preg_match('/duplicate column/i', $e->getMessage())) throw $e;
        }
    }

    /** Separa os comandos de um .sql e adapta para o SQLite dos testes. */
    public static function statements(string $sql): array
    {
        $sql = (string)preg_replace('/^--.*$/m', '', $sql);
        if (DB::driver() === 'sqlite') {
            $sql = str_replace(['INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', ' UNSIGNED', ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'],
                ['INTEGER PRIMARY KEY AUTOINCREMENT', '', ''], $sql);
        }
        return array_values(array_filter(array_map('trim', explode(';', $sql))));
    }
}
