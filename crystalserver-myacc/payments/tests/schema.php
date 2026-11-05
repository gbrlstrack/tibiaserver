<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$config = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($config['db_dsn'],'/tmp/crystal-payments-test/') || !str_contains($config['db_dsn'],'dbname=payments_test')) throw new RuntimeException('synthetic_database_required');
$db = new PDO($config['db_dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$suffix = bin2hex(random_bytes(4));
$base = "CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;";
$apply = static function(string $database) use ($config): int {
    $isolated = $config;
    $isolated['db_dsn'] = str_replace('dbname=payments_test', 'dbname='.$database, $config['db_dsn']);
    $path = '/tmp/crystal-payments-test/'.$database.'.php';
    file_put_contents($path, '<?php return '.var_export($isolated,true).';');
    chmod($path,0600);
    $env = getenv(); $env['PAYMENT_CONFIG_FILE']=$path;
    $process = proc_open([PHP_BINARY,__DIR__.'/../bin/migrate.php','--apply'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    fclose($pipes[0]); stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    return proc_close($process);
};
foreach(['empty','representative','partial','bad_engine'] as $scenario) {
    $name='payments_migration_'.$scenario.'_'.$suffix;
    $db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`; '.$base);
    if($scenario==='representative') $db->exec('INSERT INTO accounts(id,name,coins_transferable,premdays,lastday,premdays_purchased) VALUES(1,\'active\',100,30,2000000001,90),(2,\'unlimited\',999,65535,0,0)');
    if($scenario==='partial') {
        // Simulate a crash after v1 and the first v2 statement, before index replacement.
        $sql=preg_replace('/^--.*$/m','',file_get_contents(__DIR__.'/../schema/001.sql'));
        $db->exec($sql);
        $db->exec("ALTER TABLE myaac_payment_orders ADD COLUMN environment VARCHAR(16) NOT NULL DEFAULT 'test' AFTER account_id");
    }
    if($scenario==='bad_engine') {
        $db->exec('ALTER TABLE coins_transactions DROP FOREIGN KEY coins_transactions_ibfk_1; ALTER TABLE coins_transactions ENGINE=MyISAM');
        if($apply($name)===0) throw new RuntimeException('unsafe_engine_accepted');
        $db->exec('USE `'.$name.'`');
        if((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='myaac_payment_schema'")->fetchColumn()!==0) throw new RuntimeException('unsafe_engine_migrated');
        continue;
    }
    if($apply($name)!==0 || $apply($name)!==0) throw new RuntimeException('migration_failed_'.$scenario);
    $db->exec('USE `'.$name.'`');
    if((int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn()!==3) throw new RuntimeException('schema_version');
    if($scenario==='representative') {
        $rows=$db->query('SELECT coins_transferable,premdays,lastday,premdays_purchased FROM accounts ORDER BY id')->fetchAll(PDO::FETCH_NUM);
        if(array_map('intval',$rows[0])!==[100,30,2000000001,90] || array_map('intval',$rows[1])!==[999,65535,0,0]) throw new RuntimeException('existing_accounts_changed');
    }
}
echo "Migration checks passed: empty core schema, representative synthetic accounts, partial DDL recovery, replay and unsafe engine rejection.\n";
