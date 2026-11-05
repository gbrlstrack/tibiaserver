<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use Crystal\Payments\CampaignSchema;

$configPath = $argv[1] ?? '/tmp/crystal-payments-test/config.php';
if (!str_starts_with(realpath($configPath) ?: '', '/tmp/crystal-payments-test/')) throw new RuntimeException('synthetic_configuration_required');
$config = require $configPath;
$dsn = $config['db_dsn'] ?? '';
// Check every DSN segment; a substring check could accept a second host/socket.
$parts = explode(';', substr($dsn, 6));
$expected = ['unix_socket' => '/tmp/crystal-payments-test/mysql.sock', 'dbname' => 'payments_test'];
if (!str_starts_with($dsn, 'mysql:')) throw new RuntimeException('synthetic_database_required');
$seen=[];
foreach ($parts as $part) {
    if ($part === '') continue;
    $pair=explode('=', $part, 2);
    if (count($pair)!==2 || isset($seen[$pair[0]]) || !in_array($pair[0], ['unix_socket','dbname','charset'], true)) throw new RuntimeException('synthetic_database_required');
    $seen[$pair[0]]=$pair[1];
}
if (($seen['unix_socket']??'')!==$expected['unix_socket'] || ($seen['dbname']??'')!==$expected['dbname'] || !is_file('/tmp/crystal-payments-test/mysql.pid')) throw new RuntimeException('synthetic_database_required');
$db = new PDO($dsn, $config['db_user'], $config['db_password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
$checks=0;
$check=static function(bool $ok,string $reason) use (&$checks): void { if (!$ok) throw new RuntimeException($reason); ++$checks; };
$reject=static function(callable $fn,string $reason) use ($check): void { try {$fn();} catch(PDOException $e) {$check($e->getCode()==='23000',$reason);return;} throw new RuntimeException($reason); };
$base="CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;";
$run=static function(string $schema) use ($db): void {
    $sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$schema.'.sql'));
    foreach(explode(';',$sql) as $statement) if(trim($statement)!=='') $db->exec($statement);
};
$cli=static function(string $name) use ($config): int {
    $isolated=$config;
    $isolated['db_dsn']='mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname='.$name;
    $path='/tmp/crystal-payments-test/'.$name.'.php';
    file_put_contents($path,'<?php return '.var_export($isolated,true).';'); chmod($path,0600);
    $env=getenv();$env['PAYMENT_CONFIG_FILE']=$path;
    $process=proc_open([PHP_BINARY,dirname(__DIR__).'/bin/migrate.php','--apply'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if(!is_resource($process)) throw new RuntimeException('migration_start_failed');
    fclose($pipes[0]);stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    $result=proc_close($process);unlink($path);return $result;
};
$names=[];
try {
    foreach (['new','existing','partial','partial_v4'] as $scenario) {
        $name='payments_campaign_schema_'.$scenario.'_'.bin2hex(random_bytes(5));$names[]=$name;
        $db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`; '.$base);
        $db->exec("INSERT INTO accounts(id,name,coins_transferable,premdays,lastday,premdays_purchased) VALUES(1,'strack-synthetic',150,30,2000000000,60),(2,'buyer-synthetic',0,65535,0,0)");
        if($scenario!=='new') {
            $run('001');$run('002');
            $db->exec("INSERT INTO myaac_payment_orders(id,public_id,account_id,environment,product_id,product_type,quantity,amount_cents,idempotency_key,created_at,expires_at,updated_at) VALUES(1,REPEAT('a',32),1,'test','coins_100','coins',100,1000,'synthetic-order-key',1900000000,1900086400,1900000000)");
            $db->exec("INSERT INTO myaac_provider_payments(id,provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,created_at,updated_at) VALUES(1,'mercadopago','test','111',1,'synthetic',1000,'BRL','approved',1900000000000,1900000000,1900000000)");
            $db->exec("INSERT INTO myaac_payment_deliveries(order_id,payment_id,product_type,quantity,balance_before,balance_after,delivered_at) VALUES(1,1,'coins',100,50,150,1900000000)");
            $db->exec('INSERT INTO myaac_payment_outbox(account_id,order_id,created_at) VALUES(1,1,1900000000)');
        }
        if($scenario==='partial') {
            $sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/003.sql'));
            // Interrupted before version marker, after seven statements (tables/seeds).
            foreach(array_slice(explode(';',$sql),0,7) as $statement) if(trim($statement)!=='') $db->exec($statement);
            $db->exec('ALTER TABLE myaac_provider_payments ADD COLUMN provider_approved_at BIGINT UNSIGNED NULL');
        }
        if($scenario==='partial_v4') {
            $run('003');
            $db->exec('ALTER TABLE myaac_provider_payments ADD COLUMN provider_approved_at BIGINT UNSIGNED NULL');
            $sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/004.sql'));
            foreach(array_slice(explode(';',$sql),0,2)as $statement)if(trim($statement)!=='')$db->exec($statement);
            $db->exec("INSERT INTO myaac_payment_recovery_cursors(environment,stream,cursor_id,updated_at)VALUES('test','original',1,1900000000)");
            $db->exec("INSERT INTO myaac_payment_recovery_queue(environment,stream,item_id,attempts,created_at,updated_at)VALUES('test','original',1,3,1900000000,1900000000)");
        }
        $check($cli($name)===0,'migration_'.$scenario);
        $check($cli($name)===0,'replay_'.$scenario);
        $check((int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn()===4,'version_'.$scenario);
        $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaigns')->fetchColumn()===0,'no_activated_campaign_'.$scenario);
        $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaign_order_snapshots')->fetchColumn()===0,'no_retroactive_snapshot_'.$scenario);
        $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaign_environments')->fetchColumn()===2,'environments_'.$scenario);
        $check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=1')->fetchColumn()===150,'balance_preserved_'.$scenario);
        $check((int)$db->query('SELECT premdays FROM accounts WHERE id=2')->fetchColumn()===65535,'unlimited_preserved_'.$scenario);
        if($scenario==='partial_v4') {
            $check((int)$db->query("SELECT attempts FROM myaac_payment_recovery_queue WHERE environment='test' AND stream='original' AND item_id=1")->fetchColumn()===3,'v4_partial_preserves_retries');
            $check((int)$db->query("SELECT cursor_id FROM myaac_payment_recovery_cursors WHERE environment='test' AND stream='original'")->fetchColumn()===1,'v4_partial_preserves_cursor');
        }
        if($scenario!=='new') {
            $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_deliveries')->fetchColumn()===1,'delivery_preserved_'.$scenario);
            $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_outbox')->fetchColumn()===1,'outbox_preserved_'.$scenario);
            $check($db->query('SELECT provider_approved_at FROM myaac_provider_payments WHERE id=1')->fetchColumn()===null,'approval_not_invented_'.$scenario);
            $reject(fn()=>$db->exec('INSERT INTO myaac_payment_outbox(account_id,order_id,created_at) VALUES(1,1,1900000001)'),'original_outbox_unique');
            $reject(fn()=>$db->exec("INSERT INTO myaac_payment_deliveries(order_id,payment_id,product_type,quantity,balance_before,balance_after,delivered_at) VALUES(1,1,'coins',100,150,250,1900000001)"),'original_delivery_unique');
        }
    }
    // A new synthetic contracted purchase; the legacy order remains untouched.
    $db->exec("INSERT INTO myaac_payment_orders(id,public_id,account_id,environment,product_id,product_type,quantity,amount_cents,idempotency_key,created_at,expires_at,updated_at) VALUES(2,REPEAT('b',32),1,'test','coins_100','coins',150,1000,'synthetic-campaign-order',1900000000,1900086400,1900000000)");
    $db->exec("INSERT INTO myaac_provider_payments(id,provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,provider_approved_at,created_at,updated_at) VALUES(2,'mercadopago','test','222',2,'synthetic',1000,'BRL','approved',1900000000456,1900000000123,1900000000,1900000000)");
    $db->exec("INSERT INTO myaac_payment_launches(id,public_id,name,environment,created_at,updated_at) VALUES(1,'official-synthetic','Synthetic launch','test',1900000000,1900000000)");
    $db->exec("INSERT INTO myaac_payment_campaigns(id,public_id,name,environment,created_by,created_at,updated_at) VALUES(1,'beta-synthetic','Synthetic beta','test',1,1900000000,1900000000)");
    $db->exec("INSERT INTO myaac_payment_campaign_revisions(campaign_id,revision,starts_at,timezone,multiplier,restitution_enabled,launch_id,created_by,reason,created_at) VALUES(1,1,1899999999,'UTC',150,1,1,1,'synthetic fixture',1900000000)");
    $db->exec("INSERT INTO myaac_payment_campaign_products VALUES(1,1,'coins_100')");
    $db->exec("INSERT INTO myaac_payment_campaign_order_snapshots(order_id,campaign_id,campaign_revision,campaign_name,offer_revision,original_quantity,multiplier,bonus_quantity,total_quantity,restitution_enabled,launch_id,approval_deadline,created_at) VALUES(2,1,1,'Synthetic beta','test:1:1:coins_100',100,150,50,150,1,1,1900086400,1900000000)");
    $db->exec("INSERT INTO myaac_payment_rights(id,order_id,payment_id,account_id,launch_id,product_type,quantity,provider_approved_at,financial_version,created_at,updated_at) VALUES(1,2,2,1,1,'coins',150,1900000000123,1900000000456,1900000000,1900000000)");
    $reject(fn()=>$db->exec("INSERT INTO myaac_payment_rights(order_id,payment_id,account_id,launch_id,product_type,quantity,provider_approved_at,financial_version,created_at,updated_at) VALUES(2,2,1,1,'coins',150,1900000000123,1900000000456,1900000000,1900000000)"),'right_unique');
    $db->exec("INSERT INTO myaac_payment_restitutions(id,right_id,account_id,product_type,quantity,balance_before,balance_after,actor_type,delivered_at) VALUES(1,1,1,'coins',150,0,150,'service',1900000000)");
    $reject(fn()=>$db->exec("INSERT INTO myaac_payment_restitutions(right_id,account_id,product_type,quantity,balance_before,balance_after,actor_type,delivered_at) VALUES(1,1,'coins',150,150,300,'service',1900000000)"),'restitution_unique');
    $db->exec("INSERT INTO myaac_payment_restitution_outbox(restitution_id,account_id,created_at) VALUES(1,1,1900000000)");
    $db->exec("INSERT INTO myaac_payment_review_cases(id,environment,order_id,payment_id,reason,evidence_json,case_key,created_at,updated_at) VALUES(1,'test',2,2,'financial_review','{}','payment:2:financial_review',1900000000,1900000000)");
    $reject(fn()=>$db->exec("INSERT INTO myaac_payment_review_cases(environment,order_id,payment_id,reason,evidence_json,case_key,created_at,updated_at) VALUES('test',2,2,'financial_review','{}','another-key',1900000000,1900000000)"),'case_payment_reason_unique');
    $db->exec("INSERT INTO myaac_payment_compensations(id,case_id,account_id,product_type,quantity,balance_before,balance_after,actor_id,reason,evidence_json,created_at) VALUES(1,1,1,'coins',10,150,160,1,'Strack synthetic exception','{}',1900000000)");
    $reject(fn()=>$db->exec("INSERT INTO myaac_payment_compensations(case_id,account_id,product_type,quantity,balance_before,balance_after,actor_id,reason,evidence_json,created_at) VALUES(1,1,'coins',10,160,170,1,'repeat','{}',1900000000)"),'compensation_unique');
    $db->exec("INSERT INTO myaac_payment_compensation_outbox(compensation_id,account_id,created_at) VALUES(1,1,1900000000)");
    $reject(fn()=>$db->exec('DELETE FROM accounts WHERE id=1'),'financial_account_restrict');
    $reject(fn()=>$db->exec('DELETE FROM myaac_payment_campaigns WHERE id=1'),'campaign_history_restrict');
    CampaignSchema::apply($db);
    $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_rights')->fetchColumn()===1,'replay_preserves_right');
    $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_restitutions')->fetchColumn()===1,'replay_preserves_restitution');
    $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_compensations')->fetchColumn()===1,'replay_preserves_compensation');
    echo "PASS: $checks campaign schema checks: fresh/existing/partial/replay, immutable legacy, identities, FK preservation and synthetic financial fixtures.\n";
} finally {
    $db->exec('USE payments_test');
    foreach($names as $name) $db->exec('DROP DATABASE `'.$name.'`');
}
