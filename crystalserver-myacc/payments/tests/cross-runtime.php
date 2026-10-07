<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../bootstrap.php';
use Crystal\Payments\AccountWriter;
$config = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
$binary = $argv[2] ?? '';
if (!str_contains($config['db_dsn'], '/tmp/crystal-payments-test/') || !str_contains($config['db_dsn'], 'dbname=payments_test') ||
    getenv('CRYSTAL_PAYMENTS_TEST_SOCKET') !== '/tmp/crystal-payments-test/mysql.sock' || !is_executable($binary)) {
    throw new RuntimeException('isolated_cpp_fixture_required');
}
$db = new PDO($config['db_dsn'], $config['db_user'], $config['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$expiry = time() + 1000;
$seed = $db->prepare("INSERT INTO accounts(id,name,password,email,lastday,premdays_purchased,coins_transferable) VALUES(99103,'cross-runtime','','',?,0,0) ON DUPLICATE KEY UPDATE lastday=VALUES(lastday),premdays=0,premdays_purchased=0,coins_transferable=0");
$seed->execute([$expiry]);
$process = proc_open([$binary, '--cross-runtime'], [0 => ['pipe','r'], 1 => ['file','/tmp/crystal-payments-test/cpp-cross.log','w'], 2 => ['file','/tmp/crystal-payments-test/cpp-cross-error.log','w']], $pipes);
if (!is_resource($process)) throw new RuntimeException('cpp_start_failed');
fclose($pipes[0]);
for ($i = 0; $i < 50; ++$i) {
    AccountWriter::changeCoins($db, 99103, 'coins_transferable', 1, 'PHP concurrent fixture');
    AccountWriter::addPremiumDays($db, 99103, 1);
}
$status = proc_close($process);
if ($status !== 0) throw new RuntimeException('cpp_fixture_failed');
$result = $db->query('SELECT coins_transferable,lastday,premdays_purchased FROM accounts WHERE id=99103')->fetch(PDO::FETCH_ASSOC);
if ((int)$result['coins_transferable'] !== 100 || (int)$result['lastday'] !== $expiry + 100*86400 || (int)$result['premdays_purchased'] !== 100) {
    throw new RuntimeException('cross_runtime_update_lost');
}
echo "PHP/C++ concurrent coins and VIP: 100 grants preserved.\n";
