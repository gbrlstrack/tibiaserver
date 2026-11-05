<?php
declare(strict_types=1);

// Deliberately CLI-only: ordinary page visits must never migrate payments.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (($argv[1] ?? '') !== '--apply') {
    fwrite(STDERR, "Usage: PAYMENT_CONFIG_FILE=/private/payments.php php payments/bin/migrate.php --apply\n");
    exit(2);
}
$path = getenv('PAYMENT_CONFIG_FILE');
if (!$path || !is_file($path)) {
    fwrite(STDERR, "Missing external configuration.\n");
    exit(2);
}
try {
    $config = require $path;
    if (!is_array($config) || empty($config['db_dsn'])) {
        throw new RuntimeException('invalid_configuration');
    }
    $db = new PDO($config['db_dsn'], $config['db_user'] ?? '', $config['db_password'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $engine = $db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='accounts'")->fetchColumn();
    if ($engine !== 'InnoDB') {
        throw new RuntimeException('accounts_require_innodb');
    }
    $history = $db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='coins_transactions'")->fetchColumn();
    if ($history !== 'InnoDB') {
        throw new RuntimeException('history_requires_innodb');
    }
    foreach (['id', 'lastday', 'premdays', 'premdays_purchased', 'coins', 'coins_transferable', 'tournament_coins'] as $column) {
        $db->query('SELECT `' . $column . '` FROM accounts LIMIT 0');
    }
    // DDL auto-commits in MariaDB/MySQL. Statements are restartable; version is
    // inserted only after the last table. No destructive down migration.
    $sql = file_get_contents(dirname(__DIR__) . '/schema/001.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') {
            $db->exec($statement);
        }
    }
    // Resume schema v2 statement by statement: partial DDL must be recoverable.
    $hasColumn = static function (string $name) use ($db): bool {
        $query = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='myaac_payment_orders' AND COLUMN_NAME=?");
        $query->execute([$name]);
        return (int)$query->fetchColumn() === 1;
    };
    if (!$hasColumn('environment')) {
        $db->exec("ALTER TABLE myaac_payment_orders ADD COLUMN environment VARCHAR(16) NOT NULL DEFAULT 'test' AFTER account_id");
    }
    $columns = $db->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='myaac_payment_orders' AND INDEX_NAME='order_idempotency' ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);
    if ($columns !== ['account_id', 'environment', 'idempotency_key']) {
        $drop = $columns ? 'DROP INDEX order_idempotency, ' : '';
        $db->exec('ALTER TABLE myaac_payment_orders ' . $drop . 'ADD UNIQUE KEY order_idempotency(account_id,environment,idempotency_key)');
    }
    if (!$hasColumn('reconcile_offset')) {
        $db->exec('ALTER TABLE myaac_payment_orders ADD COLUMN reconcile_offset INT UNSIGNED NOT NULL DEFAULT 0');
    }
    $db->exec('INSERT IGNORE INTO myaac_payment_schema(version,applied_at) VALUES(2,UNIX_TIMESTAMP())');
    require_once dirname(__DIR__) . '/src/CampaignSchema.php';
    \Crystal\Payments\CampaignSchema::apply($db);
    fwrite(STDOUT, "Payments schema v3 applied. Sales remain configured separately.\n");
} catch (Throwable $error) {
    // Connection exceptions can contain infrastructure information.
    fwrite(STDERR, "Payments migration failed; verify configuration, engines and schema locally.\n");
    exit(1);
}
