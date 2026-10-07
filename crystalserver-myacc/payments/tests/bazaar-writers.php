<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$settings=require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($settings['db_dsn'],'/tmp/crystal-payments-test/') || !str_contains($settings['db_dsn'],'dbname=payments_test')) throw new RuntimeException('synthetic_database_required');
$db=new PDO($settings['db_dsn'],$settings['db_user'],$settings['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE IF NOT EXISTS players(id INT UNSIGNED PRIMARY KEY,account_id INT UNSIGNED NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE IF NOT EXISTS myaac_charbazaar(id INT UNSIGNED PRIMARY KEY,account_old INT UNSIGNED NOT NULL,account_new INT UNSIGNED NOT NULL DEFAULT 0,player_id INT UNSIGNED NOT NULL,bid_account INT UNSIGNED NOT NULL DEFAULT 0,bid_price INT UNSIGNED NOT NULL DEFAULT 0,status INT NOT NULL DEFAULT 0,date_end DATETIME NOT NULL) ENGINE=InnoDB');
define('MYAAC',true);
$config=['bazaar_tax'=>10,'bazaar_create'=>50];
require __DIR__.'/../../system/pages/char_bazaar/semifinishauction.php';
$db->exec("INSERT INTO accounts(id,name,password,email) VALUES(99200,'bazaar-writer','','') ON DUPLICATE KEY UPDATE coins_transferable=0");
$db->exec('UPDATE accounts SET coins_transferable=0 WHERE id=99200');
$db->exec('INSERT INTO players(id,account_id) VALUES(99200,99200),(99201,99200) ON DUPLICATE KEY UPDATE account_id=99200');
$db->exec("INSERT INTO myaac_charbazaar(id,account_old,player_id,bid_account,bid_price,status,date_end) VALUES(99200,99200,99200,0,0,0,'2000-01-01'),(99201,99200,99201,99001,100,0,'2000-01-01') ON DUPLICATE KEY UPDATE status=0");
$children=[];
for($i=0;$i<2;$i++) {
    $pid=pcntl_fork();
    if($pid===0){$child=new PDO($settings['db_dsn'],$settings['db_user'],$settings['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);exit(processExpiredAuctions($child,10,50)?0:1);}
    $children[]=$pid;
}
foreach($children as $pid){pcntl_waitpid($pid,$status);if(pcntl_wexitstatus($status)!==0)throw new RuntimeException('settlement child failed');}
$db=new PDO($settings['db_dsn'],$settings['db_user'],$settings['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99200')->fetchColumn()!==140)throw new RuntimeException('bazaar duplicate or lost refund');
if((int)$db->query('SELECT account_id FROM players WHERE id=99201')->fetchColumn()!==99001)throw new RuntimeException('winner transfer');
echo "PASS: two actual concurrent bazaar workers settle sale/refund exactly once and transfer winner\n";
