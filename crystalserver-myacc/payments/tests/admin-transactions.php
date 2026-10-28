<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$config = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($config['db_dsn'], '/tmp/crystal-payments-test/') || !str_contains($config['db_dsn'], 'dbname=payments_test')) {
    throw new RuntimeException('synthetic_database_required');
}

class AdminReportTestDatabase extends PDO
{
    public bool $available = true;
    public function hasTable(string $table): bool { return $this->available; }
}
$db = new AdminReportTestDatabase($config['db_dsn'], $config['db_user'], $config['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// Temporary fixtures shadow persistent tables for this connection only.
$db->exec('CREATE TEMPORARY TABLE accounts (id INT PRIMARY KEY, name VARCHAR(255))');
$db->exec('CREATE TEMPORARY TABLE myaac_payment_orders (
    id INT PRIMARY KEY, public_id CHAR(32), account_id INT, environment VARCHAR(16),
    product_type VARCHAR(8), quantity INT, amount_cents INT, currency CHAR(3),
    financial_status VARCHAR(24), delivery_status VARCHAR(24), checkout_state VARCHAR(24), created_at BIGINT
)');
$insert = $db->prepare('INSERT INTO accounts VALUES (?, ?)');
$insert->execute([1, '<script>alert("account")</script>']);
$insert = $db->prepare('INSERT INTO myaac_payment_orders VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
for ($i = 1; $i <= 102; ++$i) {
    $insert->execute([$i, str_pad((string)$i, 32, '0', STR_PAD_LEFT), 1, $i === 102 ? 'test' : 'production',
        $i === 101 ? 'vip' : 'coins', $i === 101 ? 30 : 100, $i === 101 ? 3600 : 1000, 'BRL',
        $i === 101 ? 'approved' : 'pending', $i === 101 ? 'delivered' : 'not_ready', 'ready', 1700000000]);
}

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Twig\\')) {
        $file = dirname(__DIR__, 2) . '/system/libs/' . str_replace('\\', '/', $class) . '.php';
        if (is_file($file)) require $file;
    }
});
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(dirname(__DIR__, 2) . '/system/templates'), ['strict_variables' => true]);
define('MYAAC', true);
$render = static function (array $input): string {
    global $db, $twig;
    $_GET = $input;
    ob_start();
    try {
        include dirname(__DIR__, 2) . '/admin/pages/pag_transactions.php';
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
};
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
};
$html = $render([]);
$check(str_contains($html, '101 pedido(s). Página 1 de 3.'), 'production is the default');
$check(substr_count($html, '?p=accounts&amp;id=') === 50, 'bounded page size');
$check(str_contains($html, '30 dias de VIP') && str_contains($html, 'R$ 36,00'), 'VIP quantity and price');
$check(str_contains($html, 'approved') && str_contains($html, 'delivered') && str_contains($html, 'not_ready'), 'payment and delivery remain distinct');
$check(!str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;'), 'account names are escaped');
$check(str_contains($html, 'environment=production&amp;page=2'), 'pagination preserves environment');
$html = $render(['environment' => 'test']);
$check(str_contains($html, '1 pedido(s). Página 1 de 1.') && substr_count($html, '?p=accounts&amp;id=') === 1, 'test orders isolated');
$html = $render(['environment' => 'all']);
$check(str_contains($html, '102 pedido(s).'), 'all environments');
$html = $render(['page' => '999999']);
$check(str_contains($html, 'Página 3 de 3.') && substr_count($html, '?p=accounts&amp;id=') === 1, 'large page clamped');
$html = $render(['page' => ['invalid'], 'environment' => ['invalid']]);
$check(str_contains($html, '101 pedido(s). Página 1 de 3.'), 'malformed arrays fall back safely');
$html = $render(['environment' => "production' OR 1=1 --", 'page' => '-1']);
$check(str_contains($html, '101 pedido(s). Página 1 de 3.'), 'invalid filters cannot alter query');
$db->exec("DELETE FROM myaac_payment_orders WHERE environment='test'");
$html = $render(['environment' => 'test']);
$check(str_contains($html, 'Nenhum pedido encontrado neste ambiente.'), 'empty result');
$db->available = false;
$html = $render([]);
$check(str_contains($html, 'O sistema de pagamentos ainda não está instalado.'), 'missing schema does not terminate page');
$check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_orders')->fetchColumn() === 101, 'report did not mutate orders');
echo "Admin transactions checks: $checks passed.\n";
