<?php
declare(strict_types=1);

/**
 * Atualiza o banco de quem já tem o sistema instalado, sem apagar nada.
 * Roda sozinho no primeiro acesso depois de trocar os arquivos (e no instalador).
 */
final class Upgrade
{
    public const VERSAO = 5;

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
            self::v5();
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

    /** Requisitos 1 a 33: catálogo mestre, filiais, equipe, regras de comissão, Central de Orçamentos e ambientes separados. */
    private static function v5(): void
    {
        self::file('upgrade-5.sql');
        foreach ([
            ['categories', 'parent_id', 'INT UNSIGNED NULL'], ['categories', 'imagem', 'VARCHAR(190) NULL'], ['categories', 'sinonimos', 'TEXT NULL'],
            ['categories', 'destaque', 'TINYINT NOT NULL DEFAULT 0'], ['categories', 'situacao', "VARCHAR(12) NOT NULL DEFAULT 'aprovada'"],
            ['categories', 'requer_avaliacao', 'TINYINT NOT NULL DEFAULT 0'], ['categories', 'exige_habilitacao', 'TINYINT NOT NULL DEFAULT 0'],
            ['categories', 'permite_campanha', 'TINYINT NOT NULL DEFAULT 1'], ['categories', 'aviso', 'VARCHAR(500) NULL'],
            ['offers', 'procedure_id', 'INT UNSIGNED NULL'], ['offers', 'tipo', "VARCHAR(15) NOT NULL DEFAULT 'procedimento'"],
            ['offers', 'preco_normal', 'DECIMAL(10,2) NULL'], ['offers', 'promo_preco', 'DECIMAL(10,2) NULL'], ['offers', 'promo_inicio', 'DATETIME NULL'], ['offers', 'promo_fim', 'DATETIME NULL'],
            ['offers', 'disponibilidade', 'VARCHAR(255) NULL'], ['offers', 'habilitacao', "VARCHAR(12) NOT NULL DEFAULT 'ok'"],
            ['clinics', 'matriz_id', 'INT UNSIGNED NULL'], ['clinics', 'lat', 'DECIMAL(9,6) NULL'], ['clinics', 'lng', 'DECIMAL(9,6) NULL'], ['clinics', 'destaque_ate', 'DATETIME NULL'],
            ['clinics', 'horarios', 'TEXT NULL'], ['clinics', 'autoriza_admin', 'TINYINT NOT NULL DEFAULT 0'], ['clinics', 'autoriza_obs', 'VARCHAR(255) NULL'], ['clinics', 'cadastrada_por', 'INT UNSIGNED NULL'],
            ['users', 'admin_permissoes', 'VARCHAR(255) NULL'], ['users', 'email_verificado_em', 'DATETIME NULL'], ['users', 'totp_reserva', 'TEXT NULL'], ['users', 'anonimizado_em', 'DATETIME NULL'],
            ['orders', 'compra', 'VARCHAR(40) NULL'], ['orders', 'ambiente', 'VARCHAR(10) NULL'], ['orders', 'quote_id', 'INT UNSIGNED NULL'], ['orders', 'tarifa_clinica', 'DECIMAL(10,2) NOT NULL DEFAULT 0'], ['orders', 'formas', 'VARCHAR(30) NULL'],
            ['order_items', 'commission_pct', 'DECIMAL(5,2) NULL'], ['order_items', 'commission_value', 'DECIMAL(10,2) NULL'], ['order_items', 'comissao_origem', 'VARCHAR(60) NULL'], ['order_items', 'procedure_id', 'INT UNSIGNED NULL'], ['order_items', 'category_id', 'INT UNSIGNED NULL'],
            ['commission_changes', 'clinic_id', 'INT UNSIGNED NULL'], ['commission_changes', 'motivo', 'VARCHAR(255) NULL'],
            ['payment_events', 'evento_id', 'VARCHAR(80) NULL'], ['payment_events', 'ambiente', 'VARCHAR(10) NULL'], ['payment_events', 'processado', 'TINYINT NOT NULL DEFAULT 1'],
            ['referrals', 'quote_id', 'INT UNSIGNED NULL'],
            ['reconciliations', 'ambiente', 'VARCHAR(10) NULL'], ['reconciliations', 'motivo_visto', 'VARCHAR(190) NULL'],
        ] as [$t, $c, $def]) self::addColumn($t, $c, DB::driver() === 'sqlite' ? str_replace(' UNSIGNED', '', $def) : $def);
        foreach (['CREATE INDEX idx_offers_proc ON offers (procedure_id, ativo)', 'CREATE INDEX idx_offers_promo ON offers (promo_fim)', 'CREATE INDEX idx_orders_compra ON orders (compra)', 'CREATE INDEX idx_orders_paid ON orders (paid_at)', 'CREATE INDEX idx_clinics_matriz ON clinics (matriz_id)',
            'CREATE INDEX idx_clinics_uf ON clinics (uf, cidade)', 'CREATE UNIQUE INDEX uq_evento ON payment_events (gateway, evento_id)', 'CREATE INDEX idx_cat_parent ON categories (parent_id)', 'CREATE INDEX idx_items_cat ON order_items (category_id)'] as $sql) {
            try { DB::pdo()->exec($sql); } catch (PDOException $e) { if (!preg_match('/duplicate key name|already exists/i', $e->getMessage())) throw $e; }
        }
        // Quem já administrava uma clínica continua como responsável dela
        DB::pdo()->exec("INSERT INTO clinic_users (clinic_id, user_id, papel, ativo, created_at) SELECT c.id, c.user_id, 'responsavel', 1, c.created_at FROM clinics c JOIN users u ON u.id = c.user_id WHERE u.role = 'clinica' AND NOT EXISTS (SELECT 1 FROM clinic_users x WHERE x.clinic_id = c.id AND x.user_id = c.user_id)");
        // Demonstração, teste e produção ficam separados: o endereço da cobrança mostra de onde ela veio
        $amb = PaymentGateway::sandbox() ? 'sandbox' : 'producao';
        DB::pdo()->exec("UPDATE orders SET ambiente = CASE WHEN gateway = 'demo' THEN 'demo' WHEN payment_url LIKE '%sandbox%' THEN 'sandbox' WHEN payment_url LIKE 'http%' THEN 'producao' ELSE '$amb' END WHERE ambiente IS NULL");
        DB::pdo()->exec("UPDATE reconciliations SET ambiente = COALESCE((SELECT o.ambiente FROM orders o WHERE o.id = reconciliations.order_id), '$amb') WHERE ambiente IS NULL");
        DB::pdo()->exec("UPDATE payment_events SET ambiente = CASE WHEN payload LIKE '%sandbox%' THEN 'sandbox' ELSE '$amb' END WHERE ambiente IS NULL");
        DB::pdo()->exec('INSERT INTO price_history (offer_id, preco, preco_cheio, created_at) SELECT o.id, o.preco, o.preco_cheio, COALESCE(o.updated_at, o.created_at) FROM offers o WHERE NOT EXISTS (SELECT 1 FROM price_history h WHERE h.offer_id = o.id)');
        self::catalogo();
        // Os campos antigos da comissão por item, para os relatórios por categoria
        DB::pdo()->exec('UPDATE order_items SET category_id = (SELECT o.category_id FROM offers o WHERE o.id = order_items.offer_id), procedure_id = (SELECT o.procedure_id FROM offers o WHERE o.id = order_items.offer_id) WHERE category_id IS NULL AND offer_id > 0');
    }

    /** Catálogo mestre. Também é chamado pelo instalador, depois das categorias. */
    public static function catalogo(): void
    {
        if (DB::value('SELECT COUNT(*) FROM categories') || DB::value("SELECT COUNT(*) FROM users WHERE role = 'admin'")) {
            require_once APP_ROOT . '/database/CatalogoInicial.php';
            CatalogoInicial::instalar();
            Procedimentos::ligarOfertas();
        }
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
