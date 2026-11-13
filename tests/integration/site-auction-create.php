<?php
/** Real step-5 controller and transactions; disposable database only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$settings = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($settings['db_dsn'], '/tmp/crystal-payments-test/') || !str_contains($settings['db_dsn'], 'dbname=payments_test')) throw new RuntimeException('synthetic_database_required');
$root = dirname(__DIR__, 2);
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $root . '/crystalserver-myacc/common.php';
require BASE . 'config.php';
require SYSTEM . 'functions.php';
define('BASE_URL', 'http://synthetic.test/');
define('USE_ACCOUNT_NAME', true);
$config['eclipse_enabled'] = true;
$config['bazaar_create'] = 50;
$config['bazaar_accountid'] = 1;
$database = 'site_functional_test_' . bin2hex(random_bytes(4));
$admin = new PDO($settings['db_dsn'], $settings['db_user'], $settings['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin->exec('CREATE DATABASE `' . $database . '`');
$db = new PDO(str_replace('dbname=payments_test', 'dbname=' . $database, $settings['db_dsn']), $settings['db_user'], $settings['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$template_name = 'tibiacom'; $template_path = 'templates/tibiacom';
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader([TEMPLATES . 'tibiacom', SYSTEM . 'templates']));
$twig->addFunction(new Twig\TwigFunction('getLink', 'getLink'));
$twig->addGlobal('config', $config);
$account_logged = new class { public function getId() { return 10; } };
$logged = true; $errors = [];
function verify($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function renderAuction(array $post): string {
    global $db,$twig,$config,$account_logged,$logged,$template_name,$template_path,$errors;
    $_GET = ['step' => '5']; $_POST = $post;
    ob_start();
    try { require SYSTEM . 'pages/createcharacterauction.php'; return ob_get_contents(); }
    finally { ob_end_clean(); }
}
function balance(): int { global $db; return (int)$db->query('SELECT coins_transferable FROM accounts WHERE id=10')->fetchColumn(); }
function auctionCount(): int { global $db; return (int)$db->query('SELECT COUNT(*) FROM myaac_charbazaar')->fetchColumn(); }
try {
    $schema = preg_replace('/DELIMITER \/\/\s*(.*?)DELIMITER ;/s', '$1', file_get_contents($root . '/schema.sql'));
    $db->exec(str_replace('//', ';', $schema));
    $db->exec('CREATE TABLE myaac_charbazaar(id INT AUTO_INCREMENT PRIMARY KEY,account_old INT NOT NULL,account_new INT NOT NULL,player_id INT NOT NULL,price INT NOT NULL,date_end DATETIME NOT NULL,date_start DATETIME NOT NULL,bid_account INT NOT NULL,bid_price INT NOT NULL,status INT NOT NULL) ENGINE=InnoDB');
    $db->exec("INSERT INTO accounts(id,name,password,email,coins_transferable) VALUES(10,'seller','','',50),(20,'other','','',0)");
    $db->exec('UPDATE players SET account_id=10 WHERE id=2; UPDATE players SET account_id=20 WHERE id=3');
    $post = ['auction_confirm' => 'Confirm', 'auction_price' => '100', 'auction_days' => '7', 'auction_character' => '2'];
    $html = renderAuction([]);
    verify(str_contains($html,'Revise os dados') && balance() === 50 && auctionCount() === 0, 'GET has no auction side effects');
    file_put_contents('/tmp/strack-auction-step5-direct.fragment.html',$html);
    foreach (['auction_price' => '1.5', 'auction_days' => '29', 'auction_character' => 'invalid'] as $key => $value) {
        $html = renderAuction(array_replace($post, [$key => $value]));
        verify(str_contains($html,'válidos') && balance() === 50 && auctionCount() === 0,'invalid input rejected');
    }
    foreach ([3, 999999] as $player) {
        $html = renderAuction(array_replace($post, ['auction_character' => (string)$player]));
        verify(str_contains($html,'seus personagens') && balance() === 50 && auctionCount() === 0,'foreign/missing character rejected');
    }
    $config['bazaar_accountid'] = 999999;
    $html = renderAuction($post);
    verify(str_contains($html,'Nenhuma taxa') && balance() === 50 && auctionCount() === 0 && !$db->inTransaction(),'missing escrow handled without charge');
    $config['bazaar_accountid'] = 1;
    $db->exec("CREATE TRIGGER fail_transfer BEFORE UPDATE ON players FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic transfer failure'");
    $html = renderAuction($post);
    verify(str_contains($html,'Nenhuma taxa') && balance() === 50 && auctionCount() === 0 && (int)$db->query('SELECT account_id FROM players WHERE id=2')->fetchColumn() === 10,'failed transfer rolls back fee and auction');
    verify((int)$db->query('SELECT COUNT(*) FROM coins_transactions')->fetchColumn() === 0,'failed transfer leaves no ledger entry');
    file_put_contents('/tmp/strack-auction-step5-failure.fragment.html',$html);
    $db->exec('DROP TRIGGER fail_transfer');
    $db->exec('UPDATE accounts SET coins_transferable=49 WHERE id=10');
    $html = renderAuction($post);
    verify(str_contains($html,'insuficiente') && balance() === 49 && auctionCount() === 0,'insufficient balance');
    file_put_contents('/tmp/strack-auction-step5-insufficient.fragment.html',$html);
    $db->exec('UPDATE accounts SET coins_transferable=50 WHERE id=10');
    $html = renderAuction($post);
    verify(str_contains($html,'Leilão criado') && balance() === 0 && auctionCount() === 1,'exact fee accepted');
    verify((int)$db->query('SELECT account_id FROM players WHERE id=2')->fetchColumn() === 1,'player held by configured escrow');
    verify((int)$db->query('SELECT COUNT(*) FROM coins_transactions')->fetchColumn() === 1,'fee charged once');
    verify(str_contains($html,'currentcharactertrades&amp;details='),'success links to created auction');
    verify(!str_contains($html,'TableContainer') && !str_contains($html,'<style>'),'no legacy markup or global form override');
    file_put_contents('/tmp/strack-auction-step5-success.fragment.html',$html);
    $html = renderAuction($post);
    verify(auctionCount() === 1 && balance() === 0,'repeated POST does not create/charge again');
    echo "PASS: real step 5, missing escrow, rollback of fee/ledger/auction/transfer, exact fee, invalid/foreign/missing input, repeated POST and Eclipse result\n";
} finally { $admin->exec('DROP DATABASE `' . $database . '`'); }
