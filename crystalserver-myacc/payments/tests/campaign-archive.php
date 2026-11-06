<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignArchive,CampaignSchema};
$checks=0;
$check=static function(bool $ok,string $message) use (&$checks):void {if(!$ok)throw new RuntimeException($message);++$checks;};
$reject=static function(callable $work,string $code) use($check):void {
    try{$work();}catch(DomainException|LogicException $e){$check($e->getMessage()===$code,$code);return;}throw new RuntimeException('expected_'.$code);
};
$fake=new class extends PDO {public function __construct(){} public function inTransaction():bool{return false;}};
$root='/tmp/crystal-campaign-archive-'.bin2hex(random_bytes(6));
mkdir($root,0700);
$cleanup=static function(string $directory) use (&$cleanup):void {
    foreach(scandir($directory)?:[] as $entry){if($entry==='.'||$entry==='..')continue;$path=$directory.'/'.$entry;if(is_dir($path)&&!is_link($path))$cleanup($path);else unlink($path);}rmdir($directory);
};
$options=['environment'=>'test','archive_root'=>$root];
try {
    foreach(['relative','/tmp','/tmp/../archive',dirname(__DIR__,2).'/public-archive'] as $path) {
        $expected=str_starts_with($path,dirname(__DIR__,2))?'archive_inside_webroot':'archive_path_unsafe';
        $reject(fn()=>new CampaignArchive($fake,array_replace($options,['archive_root'=>$path])),$expected);
    }
    symlink($root,$root.'-link');
    $reject(fn()=>new CampaignArchive($fake,array_replace($options,['archive_root'=>$root.'-link'])),'archive_path_unsafe');unlink($root.'-link');
    $archive=new CampaignArchive($fake,$options);
    foreach(['mysql:dbname=payments_test','mysql:host=127.0.0.1;dbname=payments_test'] as $dsn) {
        $ambiguous=new CampaignArchive($fake,$options+['db_dsn'=>$dsn,'db_user'=>'synthetic','db_password'=>'']);
        $reject(fn()=>$ambiguous->backup(),'archive_database_invalid');
    }
    $check($archive->status()['root']===$root && $archive->status()['restore_status']==='not_verified','private root and honest status');
    chmod($root,0755);$reject(fn()=>$archive->status(),'archive_permissions_unsafe');chmod($root,0700);
    foreach(['backups','backups/daily','backups/monthly','audit'] as $part)mkdir($root.'/'.$part,0700);
    $bundle=static function(string $collection,int $age,bool $corrupt=false) use($root):string {
        $timestamp=time()-$age;$id=gmdate('Ymd\THis\Z',$timestamp).'-'.bin2hex(random_bytes(8));$dir=$root.'/'.$collection.'/'.$id;mkdir($dir,0700);
        $file=$collection==='audit'?'audit.jsonl':'database.sql';$contents=$collection==='audit'?"{}\n":"-- synthetic backup\n";
        file_put_contents($dir.'/'.$file,$contents);chmod($dir.'/'.$file,0600);
        $manifest=['format'=>1,'id'=>$id,'kind'=>$collection==='audit'?'audit_export':'database_backup','environment'=>'test','created_at_unix'=>$timestamp,
            'files'=>[['path'=>$file,'bytes'=>strlen($contents),'sha256'=>$corrupt?str_repeat('0',64):hash('sha256',$contents)]],'restore_status'=>'not_verified'];
        file_put_contents($dir.'/manifest.json',json_encode($manifest));chmod($dir.'/manifest.json',0600);return $dir;
    };
    $old=$bundle('backups/daily',50*86400);$latest=$bundle('backups/daily',40*86400);$corrupt=$bundle('backups/daily',60*86400,true);
    $unknown=$bundle('backups/daily',70*86400);file_put_contents($unknown.'/unrelated.txt','keep');
    $audit=$bundle('audit',800*86400);$monthOld=$bundle('backups/monthly',800*86400);$monthLatest=$bundle('backups/monthly',700*86400);
    $result=$archive->prune();
    $check(!is_dir($old)&&!is_dir($monthOld),'expired valid own backups removed');
    $check(is_dir($latest)&&is_dir($monthLatest),'latest verified backup retained even when old');
    $check(is_dir($corrupt)&&is_dir($audit)&&$result['audit_deleted']===false,'corrupt backup and all audit never deleted');
    $check(is_file($unknown.'/unrelated.txt'),'extra files prevent retention deleting bundle');
    $check($archive->status()['daily'][0]['integrity']==='not_checked','status does not claim content hash verification');
    $active=new class extends PDO {public function __construct(){}public function inTransaction():bool{return true;}};
    $a=new CampaignArchive($active,$options);$reject(fn()=>$a->backup(),'archive_transaction_active');$reject(fn()=>$a->exportAudit(),'archive_transaction_active');
    $process=proc_open([PHP_BINARY,dirname(__DIR__).'/bin/archive.php','backup'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/bin:/bin']);
    if(!is_resource($process))throw new RuntimeException('cli_test_process_failed');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    $check(proc_close($process)===2&&$output===''&&str_contains($error,'--run'),'CLI refuses backup without explicit run before config/SQL');
} finally {$cleanup($root);}
if(($argv[1]??'')==='--pure'){echo "PASS: $checks pure local archive checks; no database access.\n";exit;}

$configPath=$argv[1]??'/tmp/crystal-payments-test/config.php';
if(!str_starts_with(realpath($configPath)?:'','/tmp/crystal-payments-test/'))throw new RuntimeException('synthetic_configuration_required');
$config=require $configPath;$dsn=$config['db_dsn']??'';$parts=[];
if(!str_starts_with($dsn,'mysql:'))throw new RuntimeException('synthetic_database_required');
foreach(explode(';',substr($dsn,6)) as $part){if($part==='')continue;$pair=explode('=',$part,2);if(count($pair)!==2||isset($parts[$pair[0]])||!in_array($pair[0],['unix_socket','dbname','charset'],true))throw new RuntimeException('synthetic_database_required');$parts[$pair[0]]=$pair[1];}
if(($parts['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock'||($parts['dbname']??'')!=='payments_test')throw new RuntimeException('synthetic_database_required');
$db=new PDO($dsn,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$source='payments_archive_source_'.bin2hex(random_bytes(5));$restored='payments_archive_restored_'.bin2hex(random_bytes(5));
$root='/tmp/crystal-campaign-archive-'.bin2hex(random_bytes(6));mkdir($root,0700);
$db->exec('CREATE DATABASE `'.$source.'`; CREATE DATABASE `'.$restored.'`; USE `'.$source.'`');
try {
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name,coins_transferable) VALUES(1,'synthetic-strack',150);
INSERT INTO coins_transactions(account_id,type,coin_type,amount,description) VALUES(1,1,3,150,'Synthetic paid delivery');");
    foreach(['001','002'] as $version){$sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$version.'.sql'));foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$db->exec($statement);}
    $bootstrapConfig=array_replace($config,['environment'=>'test','archive_root'=>$root.'/bootstrap',
        'db_dsn'=>str_replace('dbname=payments_test','dbname='.$source,$dsn),'archive_bootstrap_without_audit'=>true]);
    $bootstrap=new CampaignArchive($db,$bootstrapConfig);
    $beforeSchemaBackup=$bootstrap->backup();
    $bootstrapFile=$beforeSchemaBackup['daily']['path'].'/database.sql';
    $check($beforeSchemaBackup['audit_pending']===true && is_file($bootstrapFile),'explicit bootstrap backup publishes before audit schema');
    $check(hash_file('sha256',$bootstrapFile)===$beforeSchemaBackup['daily']['files'][0]['sha256'],'bootstrap backup SHA256 matches');
    $check((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='myaac_payment_audit'")->fetchColumn()===0 && (int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn()===2,'bootstrap backup creates no audit table or migration');
    $reject(fn()=>$bootstrap->exportAudit(),'archive_audit_missing');
    // Exercise the operator workflow against this disposable v2 database.
    $installConfig=array_replace($config,['environment'=>'test','archive_root'=>$root.'/installer',
        'db_dsn'=>str_replace('dbname=payments_test','dbname='.$source,$dsn),'campaign_admin_account_id'=>1,'campaigns_enabled'=>false]);
    $installConfigPath=$root.'/installer-config.php';
    file_put_contents($installConfigPath,'<?php return '.var_export($installConfig,true).';');chmod($installConfigPath,0600);
    $installHash=hash_file('sha256',$installConfigPath);
    $runInstall=static function(string $mode)use($installConfigPath):array{
        $env=getenv();$env['PAYMENT_CONFIG_FILE']=$installConfigPath;
        $process=proc_open([PHP_BINARY,dirname(__DIR__).'/bin/install-campaign-panel.php',$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
        if(!is_resource($process))throw new RuntimeException('installer_test_start_failed');
        fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        return [proc_close($process),$stdout,$stderr];
    };
    [$code,$stdout]=$runInstall('--prepare');
    $check($code===0,'panel preparation CLI succeeds');
    $prepared=json_decode($stdout,true,32,JSON_THROW_ON_ERROR);
    $check($code===0&&$prepared['prepared']&&$prepared['migration_applied']===false,'panel preparation creates backup without migration');
    $check((int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn()===2,'panel preparation keeps schema v2');
    $receipt=json_decode(file_get_contents($prepared['plan']),true,32,JSON_THROW_ON_ERROR);
    $dumpBytes=file_get_contents($receipt['backup_file']);file_put_contents($receipt['backup_file'],'synthetic corruption');
    [$code]=$runInstall('--apply');
    $check($code===1&&(int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn()===2,'panel installer refuses corrupt backup before DDL');
    file_put_contents($receipt['backup_file'],$dumpBytes);
    [$code,$stdout]=$runInstall('--apply');
    $check($code===0&&str_contains($stdout,'"installed": true')&&(int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn()===4,'panel installer applies tested schema after verified backup');
    $check(hash_file('sha256',$installConfigPath)===$installHash&&(int)$db->query('SELECT coins_transferable FROM accounts WHERE id=1')->fetchColumn()===150,'panel installer preserves flags config and account balance');
    $check((int)$db->query("SELECT COUNT(*) FROM myaac_payment_audit WHERE event_type='archive_backup_created'")->fetchColumn()===1,'pre-migration backup gets deferred audit after installation');
    $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaigns')->fetchColumn()===0,'panel installation never activates a campaign');
    $check(glob($root.'/installer/panel-install/.migration-config-*')===[],'temporary migration credentials removed');
    // Keep the independent archive/export fixture IDs and expected counts stable. Synthetic database only.
    $db->exec('DELETE FROM myaac_payment_audit; ALTER TABLE myaac_payment_audit AUTO_INCREMENT=1');
    CampaignSchema::apply($db);
    if(is_file(dirname(__DIR__).'/schema/004.sql')) {
        $sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/004.sql'));
        foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$db->exec($statement);
    }
    $now=time();
    $db->exec("INSERT INTO myaac_payment_orders(id,public_id,account_id,environment,product_id,product_type,quantity,amount_cents,idempotency_key,financial_status,delivery_status,created_at,expires_at,updated_at) VALUES(1,'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',1,'test','coins_100','coins',150,1000,'synthetic-archive-order','approved','delivered',$now,$now+86400,$now);
INSERT INTO myaac_provider_payments(id,provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,created_at,updated_at) VALUES(1,'mercadopago','test','123',1,'synthetic',1000,'BRL','approved',1000,$now,$now);
INSERT INTO myaac_payment_deliveries(order_id,payment_id,product_type,quantity,balance_before,balance_after,delivered_at) VALUES(1,1,'coins',150,0,150,$now);
INSERT INTO myaac_payment_outbox(account_id,order_id,created_at) VALUES(1,1,$now);");
    $hash=str_repeat('a',64);
    $db->exec("INSERT INTO myaac_payment_launches(id,public_id,name,environment,opened_at,reset_status,reset_completed_at,created_at,updated_at) VALUES(1,'synthetic-launch','Synthetic launch','test',$now,'completed',$now,$now,$now);
UPDATE myaac_payment_campaign_environments SET phase='lancamento',launch_id=1 WHERE environment='test';
INSERT INTO myaac_payment_reset_steps(launch_id,step_key,state,manifest_hash,actor_id,reason,completed_at,created_at,updated_at) VALUES(1,'synthetic-cleanup','completed','$hash',1,'Synthetic reset fixture',$now,$now,$now);
INSERT INTO myaac_payment_campaign_order_snapshots(order_id,offer_revision,original_quantity,multiplier,bonus_quantity,total_quantity,restitution_enabled,launch_id,approval_deadline,created_at) VALUES(1,'synthetic-offer',100,150,50,150,1,1,$now+86400,$now);
INSERT INTO myaac_payment_rights(id,order_id,payment_id,account_id,launch_id,product_type,quantity,state,financial_version,created_at,updated_at) VALUES(1,1,1,1,1,'coins',150,'delivered',1000,$now,$now);
INSERT INTO myaac_payment_restitutions(id,right_id,account_id,product_type,quantity,balance_before,balance_after,actor_type,delivered_at) VALUES(1,1,1,'coins',150,150,300,'service',$now);
INSERT INTO myaac_payment_restitution_outbox(restitution_id,account_id,created_at) VALUES(1,1,$now);
INSERT INTO myaac_payment_restitution_consumers(world_id,last_event_id,updated_at) VALUES(1,1,$now);
INSERT INTO myaac_payment_review_cases(id,environment,order_id,payment_id,right_id,reason,state,evidence_json,resolution,resolved_by,resolved_at,created_at,updated_at,case_key) VALUES(1,'test',1,1,1,'synthetic_adjustment','resolved','{}','compensated',1,$now,$now,$now,'synthetic-case');
INSERT INTO myaac_payment_compensations(id,case_id,account_id,product_type,quantity,balance_before,balance_after,actor_id,reason,evidence_json,created_at) VALUES(1,1,1,'coins',10,300,310,1,'Synthetic exception','{}',$now);
INSERT INTO myaac_payment_compensation_outbox(compensation_id,account_id,created_at) VALUES(1,1,$now);
INSERT INTO myaac_payment_compensation_consumers(world_id,last_event_id,updated_at) VALUES(1,1,$now);
INSERT INTO myaac_payment_actions(environment,action_key,actor_id,action,request_hash,result_json,created_at) VALUES('test','synthetic-archive-action',1,'compensate','$hash','{}',$now);
INSERT INTO myaac_payment_attempts(environment,correlation_id,origin,result,duration_ms,created_at) VALUES('test','synthetic-attempt','archive_fixture','success',1,$now);
UPDATE accounts SET coins_transferable=310 WHERE id=1;
INSERT INTO coins_transactions(account_id,type,coin_type,amount,description) VALUES(1,1,3,150,'Synthetic restitution'),(1,1,3,10,'Synthetic compensation');");
    if(is_file(dirname(__DIR__).'/schema/004.sql')) $db->exec("INSERT INTO myaac_payment_recovery_cursors(environment,stream,cursor_id,updated_at) VALUES('test','synthetic',1,$now);
INSERT INTO myaac_payment_recovery_queue(environment,stream,item_id,state,created_at,updated_at) VALUES('test','synthetic',1,'pending',$now,$now);
INSERT INTO myaac_payment_observations(environment,provider,external_id,order_id,reason,evidence_json,evidence_hash,observed_at) VALUES('test','mercadopago','456',1,'synthetic_observation','{\"secret\":\"must-not-export\",\"quantity\":10}','$hash',$now);");
    $q=$db->prepare('INSERT INTO myaac_payment_audit(environment,event_type,actor_type,order_id,correlation_id,reason,before_json,after_json,created_at) VALUES(?,?,?,?,?,?,?,?,?)');
    $q->execute(['test','synthetic_paid','service',1,'synthetic-correlation','synthetic-secret-token',json_encode(['access_token'=>'do-not-export','quantity'=>150]),json_encode(['nested'=>['password'=>'hidden','quantity'=>150]]),$now]);
    $q->execute(['production','synthetic_paid','service',1,'other-environment','private-production', '{}','{}',$now]);
    $testConfig=array_replace($config,['environment'=>'test','archive_root'=>$root,'access_token'=>'synthetic-secret-token','db_dsn'=>str_replace('dbname=payments_test','dbname='.$source,$dsn)]);
    $restoredTables=['accounts','coins_transactions','myaac_payment_orders','myaac_provider_payments','myaac_payment_deliveries','myaac_payment_outbox','myaac_payment_campaign_order_snapshots','myaac_payment_launches','myaac_payment_reset_steps','myaac_payment_campaign_environments','myaac_payment_rights','myaac_payment_restitutions','myaac_payment_restitution_outbox','myaac_payment_restitution_consumers','myaac_payment_review_cases','myaac_payment_compensations','myaac_payment_compensation_outbox','myaac_payment_compensation_consumers','myaac_payment_actions','myaac_payment_attempts','myaac_payment_audit'];
    if(is_file(dirname(__DIR__).'/schema/004.sql'))array_push($restoredTables,'myaac_payment_recovery_cursors','myaac_payment_recovery_queue','myaac_payment_observations');
    $baseline=[];foreach($restoredTables as $table)$baseline[$table]=hash('sha256',json_encode($db->query('SELECT * FROM `'.$table.'` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC),JSON_THROW_ON_ERROR));
    $archive=new CampaignArchive($db,$testConfig);$backup=$archive->backup();
    $check($backup['audit_pending']===false,'default backup audit remains mandatory');
    $daily=$backup['daily'];$check(is_file($daily['path'].'/database.sql')&&$backup['monthly']!==null,'daily and first monthly created');
    $check($daily['restore_status']==='not_verified' && hash_file('sha256',$daily['path'].'/database.sql')===$daily['files'][0]['sha256'],'dump hash recorded without restore claim');
    $check((fileperms($daily['path'].'/database.sql')&0777)===0600 && !file_exists($daily['path'].'/client.cnf'),'private dump and removed credentials');
    $export=$archive->exportAudit();$jsonl=file_get_contents($export['path'].'/audit.jsonl');
    $check(!str_contains($jsonl,'do-not-export')&&!str_contains($jsonl,'hidden')&&!str_contains($jsonl,'synthetic-secret-token')&&!str_contains($jsonl,'private-production'),'export removes nested/config secrets and other environment');
    $check($export['tables']['myaac_payment_audit']['count']===2&&$export['tables']['myaac_payment_audit']['last_id']===3&&str_contains($jsonl,'150'),'snapshot export count/lastid and benefit');
    // The opt-in must not suppress recording once the audit table exists.
    $existingSchemaArchive=new CampaignArchive($db,array_replace($testConfig,['archive_bootstrap_without_audit'=>true]));
    $second=$existingSchemaArchive->backup();$check($second['daily']['id']!==$daily['id']&&$second['monthly']===null&&$second['audit_pending']===false,'unique daily artifacts, one monthly and existing audit never skipped');
    $check((int)$db->query("SELECT COUNT(*) FROM myaac_payment_audit WHERE event_type IN ('archive_backup_created','archive_audit_created')")->fetchColumn()===3,'published metadata recorded for private-root web report');
    $credential=$root.'/restore-client.cnf';
    $quote=static fn(string $value):string=>'"'.str_replace(['\\','"'],['\\\\','\\"'],$value).'"';
    file_put_contents($credential,"[client]\nprotocol=socket\nsocket=/tmp/crystal-payments-test/mysql.sock\nuser=".$quote($config['db_user'])."\npassword=".$quote($config['db_password'])."\n");chmod($credential,0600);
    $error=$root.'/restore.stderr';
    $process=proc_open(['/usr/bin/mariadb','--defaults-file='.$credential,'--',$restored],[0=>['file',$daily['path'].'/database.sql','rb'],1=>['pipe','w'],2=>['file',$error,'wb']],$pipes,null,['PATH'=>'/usr/bin:/bin','LANG'=>'C']);
    if(!is_resource($process))throw new RuntimeException('synthetic_restore_failed');
    stream_get_contents($pipes[1]);fclose($pipes[1]);$exit=proc_close($process);unlink($credential);
    $check($exit===0,'restore synthetic full dump');
    $db->exec('USE `'.$restored.'`');
    $check((int)$db->query('SELECT SUM(coins_transferable) FROM accounts')->fetchColumn()===310&&(int)$db->query('SELECT SUM(quantity) FROM myaac_payment_deliveries')->fetchColumn()===150,'restored financial totals');
    $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_audit')->fetchColumn()===2&&(int)$db->query('SELECT COUNT(*) FROM myaac_payment_outbox')->fetchColumn()===1,'restored audit and outbox');
    foreach($baseline as $table=>$digest)$check($digest===hash('sha256',json_encode($db->query('SELECT * FROM `'.$table.'` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC),JSON_THROW_ON_ERROR)),'restored exact '.$table);
    try{$db->exec('DELETE FROM accounts WHERE id=1');throw new RuntimeException('restore_fk_not_preserved');}catch(PDOException $e){$check($e->getCode()==='23000','restored RESTRICT protects financial account');}
    echo "PASS: $checks local archive checks including synthetic dump/restore, financial totals, FK and sanitized export.\n";
} finally {
    $db->exec('USE payments_test; DROP DATABASE `'.$source.'`; DROP DATABASE `'.$restored.'`');$cleanup($root);
}
