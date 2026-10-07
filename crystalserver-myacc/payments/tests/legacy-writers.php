<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../src/AccountWriter.php';
require __DIR__ . '/../../system/libs/pot/OTS.php';
use Crystal\Payments\AccountWriter;
$settings=require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($settings['db_dsn'],'/tmp/crystal-payments-test/') || !str_contains($settings['db_dsn'],'dbname=payments_test')) throw new RuntimeException('synthetic_database_required');
define('USE_ACCOUNT_NAME',true);
define('USE_ACCOUNT_NUMBER',false);
define('LIBS',__DIR__ . '/../../system/libs/');
$config=['database_name'=>'payments_test','database_host'=>'localhost'];
POT::getInstance()->connect(['host'=>'localhost','socket'=>'/tmp/crystal-payments-test/mysql.sock','database'=>'payments_test','user'=>$settings['db_user'],'password'=>$settings['db_password']]);
$db=POT::getInstance()->getDBHandle();
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
foreach(['rlname'=>'VARCHAR(255)','phone'=>'VARCHAR(255)','location'=>'VARCHAR(255)','country'=>'VARCHAR(255)','web_flags'=>'INT','created'=>'INT'] as $column=>$type) {
    $default=$type==='INT'?'0':"''";
    if (!$db->hasColumn('accounts',$column)) $db->exec("ALTER TABLE accounts ADD `$column` $type NOT NULL DEFAULT $default");
}
$db->revalidateCache();
$db->exec("INSERT INTO accounts(id,name,password,email) VALUES(99100,'legacy-writer','','') ON DUPLICATE KEY UPDATE premdays=5,lastday=2000000000,coins=50,coins_transferable=50,premdays_purchased=0");
$db->exec('UPDATE accounts SET premdays=5,lastday=2000000000,coins=50,coins_transferable=50,premdays_purchased=0 WHERE id=99100');
$account=new OTS_Account(99100);
$account->getCustomField('coins_transferable');
AccountWriter::changeCoins($db,99100,'coins_transferable',100,'Synthetic payment');
try {$account->setCustomField('coins_transferable',40);throw new RuntimeException('stale setter accepted');} catch(DomainException $error) {if($error->getMessage()!=='account_changed_retry') throw $error;}
AccountWriter::addPremiumDays($db,99100,30,1999999900);
$expiry=(int)$db->query('SELECT lastday FROM accounts WHERE id=99100')->fetchColumn();
$account->setEmail('synthetic@example.invalid');
$account->save();
if((int)$db->query('SELECT lastday FROM accounts WHERE id=99100')->fetchColumn()!==$expiry) throw new RuntimeException('save erased VIP');
try {$account->setPremDays(1);throw new RuntimeException('stale premium setter accepted');}catch(DomainException $error){if($error->getMessage()!=='account_changed_retry')throw $error;}
$snapshot=$db->query('SELECT coins,coins_transferable,premdays,lastday FROM accounts WHERE id=99100')->fetch(PDO::FETCH_ASSOC);
$snapshot['premium_days']=35;
AccountWriter::changeCoins($db,99100,'coins_transferable',100,'Synthetic payment after form GET');
AccountWriter::addPremiumDays($db,99100,30,1999999900);
$expiry=(int)$db->query('SELECT lastday FROM accounts WHERE id=99100')->fetchColumn();
AccountWriter::editFinancialSnapshot($db,99100,$snapshot,['coins'=>(int)$snapshot['coins'],'coins_transferable'=>(int)$snapshot['coins_transferable'],'premium_days'=>35]);
if((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99100')->fetchColumn()!==250 || (int)$db->query('SELECT lastday FROM accounts WHERE id=99100')->fetchColumn()!==$expiry) throw new RuntimeException('unchanged stale form erased payment');
try {AccountWriter::editFinancialSnapshot($db,99100,$snapshot,['coins_transferable'=>0]);throw new RuntimeException('stale form balance edit accepted');}catch(DomainException $error){if($error->getMessage()!=='account_changed_retry')throw $error;}
try {AccountWriter::editFinancialSnapshot($db,99100,$snapshot,['premium_days'=>1]);throw new RuntimeException('stale form VIP edit accepted');}catch(DomainException $error){if($error->getMessage()!=='account_changed_retry')throw $error;}
echo "PASS: actual OTS_Account stale setters reject, profile save preserves payment VIP, unchanged stale admin form preserves purchase, changed stale admin balance/VIP rejects\n";
