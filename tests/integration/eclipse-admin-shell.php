<?php

$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';
define('MYAAC', true);
define('USE_ACCOUNT_NAME', true);
define('MYAAC_VERSION', 'test');
define('TABLE_PREFIX', 'myaac_');

$siteUrl = 'file:///' . str_replace('\\', '/', $eclipseSiteRoot) . '/';
define('BASE_URL', $siteUrl);
$scenario = $argv[1] ?? 'dashboard';
$legacy = in_array('--legacy', $argv, true);
$logged = $scenario !== 'login';
$config = [
    'template' => in_array('--other-theme', $argv, true) ? 'kathrine' : 'tibiacom',
    'title_separator' => ' — ',
    'lua' => ['serverName' => 'StrackOT'],
    'pace_load' => false,
];
if ($legacy) {
    $config['eclipse_admin_enabled'] = false;
}
$eclipseFixtureConfig['admin_panel_modules'] = 'coins,coinstransferable,donates,lastlogin';
$twig_loader = $loader;
$status = [1 => ['online' => true]];
$page = $logged ? 'dashboard' : 'login';
$action = '';
function admin(): bool { global $logged; return $logged; }
function hasFlag($flag): bool { return true; }
function template_header($admin): string
{
    return '<meta charset="utf-8"><script src="' . BASE_URL . 'admin/bootstrap/jquery-3.6.0.min.js"></script>';
}
function getAccountLoginByLabel(): string { return 'Email'; }
function getDatabaseConfig($key) { return '0'; }
function fetchDatabaseConfig($key, &$value): bool { return false; }
function getPlayerByAccountId($id): string { return '<a href="?subtopic=characters&amp;name=Fixture">Fixture Player</a>'; }
class AdminShellStatement implements IteratorAggregate
{
    private $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function rowCount(): int { return count($this->rows); }
    public function fetchAll(): array { return $this->rows; }
    public function fetch() { return $this->rows[0] ?? false; }
    public function getIterator(): Traversable { return new ArrayIterator($this->rows); }
}
class AdminShellDatabase
{
    public function hasTable($table): bool { return true; }
    public function hasColumn($table, $column): bool { return true; }
    public function query(string $sql): AdminShellStatement
    {
        if (strpos($sql, 'SELECT') !== 0) {
            throw new RuntimeException('Dashboard fixture attempted a write');
        }
        if (strpos($sql, 'admin_menu') !== false) {
            return new AdminShellStatement([]);
        }
        if (strpos($sql, 'GROUP BY account_id') !== false) {
            return new AdminShellStatement([['account_id' => 7, 'total' => 75, 'payment_status' => 'AVAILABLE']]);
        }
        return new AdminShellStatement([[
            'id' => 7, 'name' => 'Fixture', 'email' => 'fixture@example.test', 'level' => 20,
            'coins' => 500, 'coins_transferable' => 250, 'lastlogin' => 1794265200,
        ]]);
    }
}
$db = new AdminShellDatabase();
$account_logged = new class {
    public function getName(): string { return 'Fixture'; }
    public function getId(): int { return 7; }
};
$twig->addGlobal('config', $config);
$twig->addGlobal('status', $status);
ob_start();
require $eclipseSiteRoot . '/admin/pages/' . $page . '.php';
$content = ob_get_clean();
$template_path = $siteUrl . 'admin/template/';
ob_start();
require $eclipseSiteRoot . '/admin/template/template.php';
$html = ob_get_clean();

$enabled = !empty($config['eclipse_admin_enabled']);
if ($enabled) {
    $expected = ['eclipse-admin', 'template/eclipse.css', 'StrackOT'];
    $expected = array_merge($expected, $logged
        ? ['name="status"', 'name="message"', 'maxlength="255"', '?p=dashboard&amp;maintenance', '?p=dashboard&amp;clear_cache', 'Top 10', 'Coins transferíveis', '500', '250', 'Fixture Player']
        : ['name="account_login"', 'name="password_login"', 'name="admin" value="1"', 'autocomplete="current-password"', 'name="remember_me"']);
    foreach ($expected as $text) {
        if (strpos($html, $text) === false) {
            throw new RuntimeException('Missing admin shell contract: ' . $text);
        }
    }
    if (strpos($html, 'css/eclipse.css') !== false || strpos($html, 'css/eclipse-components.css') !== false) {
        throw new RuntimeException('Public skin stylesheet leaked into admin');
    }
} elseif (strpos($html, 'eclipse-admin') !== false || strpos($html, 'template/eclipse.css') !== false) {
    throw new RuntimeException('Disabled admin Eclipse was rendered');
}
if (in_array('--html', $argv, true)) {
    echo $html;
} else {
    echo $page . ' ' . ($enabled ? 'Eclipse' : 'legacy') . " shell passed\n";
}
