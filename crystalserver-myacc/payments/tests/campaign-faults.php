<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignSchema,CampaignService,EntitlementService,MercadoPago,PaymentService};
$checks=0;
function check(bool $condition,string $message):void{global $checks;if(!$condition)throw new RuntimeException($message);++$checks;}
function denied(callable $operation,string $code):void{try{$operation();}catch(DomainException $error){check($error->getMessage()===$code,'expected_'.$code.'_received_'.$error->getMessage());return;}throw new RuntimeException('expected_'.$code);}
function isolatedDsn(string $dsn):void{
    if(!str_starts_with($dsn,'mysql:'))throw new DomainException('synthetic_database_required');
    $seen=[];
    foreach(explode(';',substr($dsn,6))as$part){if($part==='')continue;$pair=explode('=',$part,2);if(count($pair)!==2||isset($seen[$pair[0]])||!in_array($pair[0],['unix_socket','dbname','charset'],true))throw new DomainException('synthetic_database_required');$seen[$pair[0]]=$pair[1];}
    if(($seen['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock'||($seen['dbname']??'')!=='payments_test')throw new DomainException('synthetic_database_required');
}
foreach([
    'mysql:host=127.0.0.1;dbname=payments_test',
    'mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname=production',
    'mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname=payments_test;host=localhost',
    'mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;unix_socket=/run/mysqld/mysqld.sock;dbname=payments_test',
    'mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname=payments_test;dbname=production',
    'sqlite:/tmp/crystal-payments-test/payments_test',
]as$unsafe)denied(fn()=>isolatedDsn($unsafe),'synthetic_database_required');
isolatedDsn('mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname=payments_test;charset=utf8mb4');
check(true,'explicit_fixture_endpoint_accepted');
if(($argv[1]??'')==='--pure'){echo "PASS: $checks pure fixture isolation checks; financial fault/concurrency scenarios require SQL and were not executed.\n";exit;}

/** Simulates a response lost AFTER the database has committed. No production hook. */
final class LostAckPDO extends PDO
{
    public bool $loseNextCommit=false;
    public function commit():bool{
        $result=parent::commit();
        if($result&&$this->loseNextCommit){$this->loseNextCommit=false;throw new RuntimeException('synthetic_commit_ack_lost');}
        return $result;
    }
}
$configPath=$argv[1]??'/tmp/crystal-payments-test/config.php';
if(!str_starts_with(realpath($configPath)?:'','/tmp/crystal-payments-test/'))throw new RuntimeException('synthetic_configuration_required');
$config=require $configPath;$dsn=$config['db_dsn']??'';
if(!is_string($dsn))throw new RuntimeException('synthetic_database_required');isolatedDsn($dsn);
$clock=2000000000;
$connect=static function(string $target,bool $lostAck=false)use($config,&$clock):PDO{
    $class=$lostAck?LostAckPDO::class:PDO::class;
    $connection=new $class($target,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $connection->exec('SET timestamp='.$clock);return $connection;
};
$db=$connect($dsn);$name='payments_campaign_faults_'.bin2hex(random_bytes(5));
$db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`');
$fixtureDsn='mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname='.$name;
$raceDir=null;$coordinator=null;
try{
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name) VALUES(1,'synthetic-strack'),(2,'lost-ack'),(3,'benefit-crash'),(4,'audit-failure'),(5,'manual-auto-race'),(6,'before-campaign'),(7,'ordinary-campaign'),(8,'approval-conflict');");
    foreach(['001','002']as$version){$sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$version.'.sql'));foreach(explode(';',$sql)as$statement)if(trim($statement)!=='')$db->exec($statement);}
    CampaignSchema::apply($db);
    $db->exec("INSERT INTO myaac_payment_launches(id,public_id,name,environment,opened_at,reset_status,reset_completed_at,created_at,updated_at) VALUES(1,'faults-synthetic-launch','Synthetic launch','test',$clock,'completed',$clock,$clock,$clock)");
    $db->exec("UPDATE myaac_payment_campaign_environments SET phase='lancamento',launch_id=1 WHERE environment='test'");
    $options=['environment'=>'test','receiver_id'=>'synthetic-receiver','sales_enabled'=>true,'campaigns_enabled'=>true,'campaign_admin_account_id'=>1];
    $seed=static function(int $id,int $account,bool $blocked=false)use($db,$clock):void{
        $created=$clock-60;$approved=$blocked?null:$created*1000;$reason=$blocked?'approval_date_missing':null;
        $q=$db->prepare('INSERT INTO myaac_payment_orders(id,public_id,account_id,environment,product_id,product_type,quantity,amount_cents,idempotency_key,financial_status,delivery_status,review_reason,created_at,expires_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$id,str_pad(dechex($id),32,'0',STR_PAD_LEFT),$account,'test','coins_100','coins',150,1000,'synthetic-fault-order-'.$id,'approved',$blocked?'manual_review':'launch_pending',$reason,$created,$created+86400,$created]);
        $q=$db->prepare('INSERT INTO myaac_provider_payments(id,provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,provider_approved_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$id,'mercadopago','test',(string)(7000+$id),$id,'synthetic-receiver',1000,'BRL','approved',$created*1000+1000,$approved,$created,$created]);
        $q=$db->prepare('INSERT INTO myaac_payment_campaign_order_snapshots(order_id,offer_revision,original_quantity,multiplier,bonus_quantity,total_quantity,restitution_enabled,launch_id,approval_deadline,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$id,'synthetic-fault-offer',100,150,50,150,1,1,$created+86400,$created]);
        $q=$db->prepare('INSERT INTO myaac_payment_rights(id,order_id,payment_id,account_id,launch_id,product_type,quantity,state,review_reason,provider_approved_at,financial_version,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$id,$id,$id,$account,1,'coins',150,$blocked?'blocked':'pending',$reason,$approved,$created*1000+1000,$created,$created]);
    };
    for($id=1;$id<=4;$id++)$seed($id,$id+1,$id===4);
    // Synthetic provider evidence is stable and preverified in this fixture.
    $refresh=static function(string $external):void{if(!in_array($external,['7001','7002','7003','7004'],true))throw new RuntimeException('unexpected_synthetic_payment');};
    $e=static fn(PDO $connection,array $extra=[]):EntitlementService=>new EntitlementService($connection,array_replace($options,['refresh_payment'=>$refresh],$extra));
    $financial=static function(int $orderId,int $account)use(&$db):array{
        return[
            'balance'=>(int)$db->query('SELECT coins_transferable FROM accounts WHERE id='.$account)->fetchColumn(),
            'ledger'=>(int)$db->query('SELECT COUNT(*) FROM coins_transactions WHERE account_id='.$account)->fetchColumn(),
            'receipt'=>(int)$db->query('SELECT COUNT(*) FROM myaac_payment_restitutions WHERE right_id='.$orderId)->fetchColumn(),
            'outbox'=>(int)$db->query('SELECT COUNT(*) FROM myaac_payment_restitution_outbox WHERE restitution_id IN (SELECT id FROM myaac_payment_restitutions WHERE right_id='.$orderId.')')->fetchColumn(),
            'audit'=>(int)$db->query("SELECT COUNT(*) FROM myaac_payment_audit WHERE order_id=$orderId AND event_type='restitution_delivered'")->fetchColumn(),
            'state'=>$db->query('SELECT state FROM myaac_payment_rights WHERE id='.$orderId)->fetchColumn(),
        ];
    };
    $empty=['balance'=>0,'ledger'=>0,'receipt'=>0,'outbox'=>0,'audit'=>0,'state'=>'pending'];
    $done=['balance'=>150,'ledger'=>1,'receipt'=>1,'outbox'=>1,'audit'=>1,'state'=>'delivered'];

    // The transaction committed, but the caller saw an exception instead of its receipt.
    $lost=$connect($fixtureDsn,true);$lost->loseNextCommit=true;
    try{$e($lost)->deliverRight(1);throw new LogicException('lost_ack_not_injected');}
    catch(RuntimeException $error){check($error->getMessage()==='synthetic_commit_ack_lost','lost_ack_after_real_commit');}
    unset($lost);$db=$connect($fixtureDsn);
    check($financial(1,2)===$done,'lost_ack_committed_all_financial_rows');
    $receipt=$db->query('SELECT * FROM myaac_payment_restitutions WHERE right_id=1')->fetch(PDO::FETCH_ASSOC);
    for($repeat=0;$repeat<100;$repeat++)check($e($db)->deliverRight(1)===$receipt,'lost_ack_replay_same_receipt');
    check($financial(1,2)===$done,'lost_ack_replays_never_duplicate');

    // Crash after changing the benefit must roll back ledger and every financial marker.
    try{$e($db,['after_restitution_benefit'=>static fn()=>throw new RuntimeException('synthetic_benefit_crash')])->deliverRight(2);throw new LogicException('benefit_crash_not_injected');}
    catch(RuntimeException $error){check($error->getMessage()==='synthetic_benefit_crash','benefit_crash_injected');}
    check($financial(2,3)===$empty,'benefit_crash_rolls_back_all_financial_rows');
    check((int)$db->query("SELECT COUNT(*) FROM myaac_payment_attempts WHERE origin='restitution' AND result='failed'")->fetchColumn()>=2,'operational_failure_attempts_survive_rollback');
    $e($db)->deliverRight(2);check($financial(2,3)===$done,'benefit_crash_retry_once');

    // The audit write happens after granting and inserting the receipt/outbox.
    $db->exec("CREATE TRIGGER synthetic_audit_failure BEFORE INSERT ON myaac_payment_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic_audit_failure'");
    try{
        try{$e($db)->deliverRight(3);throw new LogicException('audit_failure_not_injected');}
        catch(PDOException $error){check(($error->errorInfo[0]??'')==='45000','audit_insert_failure_injected');}
        check($financial(3,4)===$empty,'audit_failure_rolls_back_benefit_receipt_outbox_and_right');
    }finally{$db->exec('DROP TRIGGER synthetic_audit_failure');}
    $e($db)->deliverRight(3);check($financial(3,4)===$done,'audit_failure_recovery_once');

    // One blocked right: admin decision, automatic delivery and webhook contend.
    $q=$db->prepare('INSERT INTO myaac_payment_review_cases(id,environment,order_id,payment_id,right_id,reason,evidence_json,case_key,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)');
    $q->execute([1,'test',4,4,4,'approval_date_missing','{}','payment:4:approval_date_missing',$clock,$clock]);
    $webhook=['provider'=>'mercadopago','environment'=>'test','external_id'=>'7004','order_public_id'=>str_pad('4',32,'0',STR_PAD_LEFT),'receiver_id'=>'synthetic-receiver','amount_cents'=>1000,'currency'=>'BRL','status'=>'approved','provider_updated_at'=>($clock-60)*1000+1000,'provider_approved_at'=>null,'refunded_cents'=>0];
    if(!function_exists('pcntl_fork'))throw new RuntimeException('pcntl_required_for_fault_race');
    $raceDir='/tmp/crystal-payments-test/'.$name.'-race';if(!mkdir($raceDir,0700))throw new RuntimeException('race_directory_failed');
    $coordinator=$connect($fixtureDsn);$coordinator->beginTransaction();$coordinator->query("SELECT * FROM myaac_payment_campaign_environments WHERE environment='test' FOR UPDATE")->fetch();
    $children=[];
    for($index=0;$index<3;$index++){
        $pid=pcntl_fork();
        if($pid===-1){$coordinator->rollBack();foreach($children as$child)pcntl_waitpid($child,$ignored);throw new RuntimeException('fork_failed');}
        if($pid===0){
            try{
                $child=$connect($fixtureDsn);file_put_contents($raceDir.'/connection-'.$index,(string)$child->query('SELECT CONNECTION_ID()')->fetchColumn());
                if($index===0){$resolved=$e($child)->resolveCase(1,'fulfill_contract',['evidence'=>'Synthetic verified provider approval'],1,'Synthetic Strack decision','synthetic-fault-manual-race-0001');$out=['actor'=>'manual','receipt'=>$resolved['receipt']??null];}
                elseif($index===1){try{$out=['actor'=>'automatic','receipt'=>$e($child)->deliverRight(4)];}catch(DomainException $error){if($error->getMessage()!=='right_blocked')throw$error;$out=['actor'=>'automatic','blocked_before_decision'=>true];}}
                else{$out=['actor'=>'webhook','order'=>(new PaymentService($child,$options))->applyVerifiedPayment($webhook)];}
                file_put_contents($raceDir.'/result-'.$index,json_encode($out,JSON_THROW_ON_ERROR));exit(0);
            }catch(Throwable $error){$code=preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$error->getMessage())?$error->getMessage():'database_or_concurrency_failure';fwrite(STDERR,'manual_auto_webhook_race_failed:'.$code."\n");exit(1);}
        }
        $children[]=$pid;
    }
    $waiting=false;$deadline=microtime(true)+10;
    try{
        $observer=$connect($fixtureDsn);
        while(microtime(true)<$deadline){
            if(is_file($raceDir.'/connection-0')&&is_file($raceDir.'/connection-1')&&is_file($raceDir.'/connection-2')){
                $ids=[];for($index=0;$index<3;$index++)$ids[]=(int)file_get_contents($raceDir.'/connection-'.$index);
                $q=$observer->prepare("SELECT COUNT(*) FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id IN (?,?,?) AND trx_state='LOCK WAIT'");$q->execute($ids);
                if((int)$q->fetchColumn()===3){$waiting=true;break;}
            }
            usleep(10000);
        }
    }finally{$coordinator->commit();$outcomes=[];foreach($children as$child){pcntl_waitpid($child,$status);$outcomes[]=pcntl_wifexited($status)&&pcntl_wexitstatus($status)===0;}}
    check($waiting,'manual_auto_webhook_all_waited_on_shared_lock');foreach($outcomes as$ok)check($ok,'manual_auto_webhook_process_completed');
    $db=$connect($fixtureDsn);
    $manual=json_decode(file_get_contents($raceDir.'/result-0'),true,512,JSON_THROW_ON_ERROR);$automatic=json_decode(file_get_contents($raceDir.'/result-1'),true,512,JSON_THROW_ON_ERROR);
    $receipt=$e($db)->deliverRight(4);check($manual['receipt']===$receipt,'manual_receipt_is_automatic_identity');
    check(isset($automatic['blocked_before_decision'])||($automatic['receipt']??null)===$receipt,'automatic_before_or_after_manual_decision');
    check($financial(4,5)===$done,'manual_auto_webhook_one_financial_delivery');
    check($db->query('SELECT state FROM myaac_payment_review_cases WHERE id=1')->fetchColumn()==='resolved','manual_case_resolved');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_deliveries WHERE order_id=4')->fetchColumn()===0,'launch_never_creates_original_beta_delivery');

    // SQL clock boundaries: inclusive start, exclusive end, immutable early contract.
    $clock=2000001000;$db->exec('SET timestamp='.$clock);
    $service=new PaymentService($db,$options);$engine=new CampaignService($db,$options);$counter=0;
    $key=static function()use(&$counter):string{return 'synthetic-fault-action-'.str_pad((string)++$counter,16,'0',STR_PAD_LEFT);};
    $start=$clock+100;$end=$clock+200;
    $input=['public_id'=>'ordinary-fault-campaign','name'=>'Ordinary campaign, no restitution','environment'=>'test','starts_at'=>$start,'ends_at'=>$end,'timezone'=>'UTC','multiplier'=>150,'restitution_enabled'=>false,'launch_id'=>null,'products'=>['coins_300']];
    $campaign=$engine->save(null,$input,1,'Synthetic ordinary campaign',$key(),null);$engine->transition($campaign['id'],'enable',1,'Synthetic scheduling',$key(),$campaign['current_revision']);
    $db->exec('SET timestamp='.($start-1));$before=$engine->offer('coins_300');check($before['total_quantity']===300&&$before['campaign_id']===null,'sql_before_start_normal');
    $early=$service->createOrder(6,'coins_300',$key(),$before['offer_revision']);
    $db->exec('SET timestamp='.$start);$active=$engine->offer('coins_300');check($active['total_quantity']===450&&!$active['restitution_enabled'],'sql_start_inclusive');
    denied(fn()=>$service->createOrder(7,'coins_300',$key(),$before['offer_revision']),'offer_outdated');
    $ordinary=$service->createOrder(7,'coins_300',$key(),$active['offer_revision']);check($ordinary['quantity']===450&&$ordinary['amount_cents']===3000&&!$ordinary['restitution_enabled'],'ordinary_campaign_price_and_snapshot');
    $conflictOrder=$service->createOrder(8,'coins_300',$key(),$active['offer_revision']);
    $db->exec('SET timestamp='.($end-1));check($engine->offer('coins_300')['total_quantity']===450,'sql_before_end_active');
    $db->exec('SET timestamp='.$end);check($engine->offer('coins_300')['total_quantity']===300,'sql_end_exclusive');
    denied(fn()=>$service->createOrder(7,'coins_300',$key(),$active['offer_revision']),'offer_outdated');
    $paid=static function(array $order,string $external,int $approved):array{return ['provider'=>'mercadopago','environment'=>'test','external_id'=>$external,'order_public_id'=>$order['public_id'],'receiver_id'=>'synthetic-receiver','amount_cents'=>$order['amount_cents'],'currency'=>'BRL','status'=>'approved','provider_updated_at'=>$approved+1000,'provider_approved_at'=>$approved,'refunded_cents'=>0];};
    $db->exec('SET timestamp='.($ordinary['approval_deadline']+86400));
    $result=$service->applyVerifiedPayment($paid($ordinary,'8001',$ordinary['approval_deadline']*1000));
    check($result['delivery_status']==='delivered'&&$result['quantity']===450,'exact_deadline_accepted_despite_late_notification_and_expired_offer');
    $result=$service->applyVerifiedPayment($paid($early,'8002',($start+1)*1000));
    check($result['delivery_status']==='delivered'&&$result['quantity']===300&&!$result['restitution_enabled'],'pre_campaign_order_never_retroactive');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_rights WHERE order_id IN ('.(int)$ordinary['id'].','.(int)$early['id'].')')->fetchColumn()===0,'ordinary_and_early_orders_have_no_launch_rights');
    // Raw provider approval changes must preserve the first date and open review.
    $raw=['id'=>8003,'live_mode'=>false,'collector_id'=>'synthetic-receiver','external_reference'=>$conflictOrder['public_id'],'currency_id'=>'BRL','transaction_amount'=>'30.00','transaction_amount_refunded'=>0,'status'=>'approved','date_last_updated'=>gmdate('Y-m-d\TH:i:s',$start+10).'Z','date_approved'=>gmdate('Y-m-d\TH:i:s',$start).'Z'];
    $provider=new MercadoPago($options);$first=$provider->normalize($raw);$service->applyVerifiedPayment($first);
    $raw['date_last_updated']=gmdate('Y-m-d\TH:i:s',$start+11).'Z';$raw['date_approved']=gmdate('Y-m-d\TH:i:s',$start+1).'Z';
    $result=$service->applyVerifiedPayment($provider->normalize($raw));
    check($result['review_reason']==='approval_date_conflict'&&$result['delivery_status']==='delivered','raw_approval_change_audited');
    check((int)$db->query("SELECT provider_approved_at FROM myaac_provider_payments WHERE external_id='8003'")->fetchColumn()===$start*1000,'original_provider_approval_immutable');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=8')->fetchColumn()===450,'approval_conflict_does_not_repeat_or_debit_credit');
    check((int)$db->query("SELECT COUNT(*) FROM myaac_payment_review_cases WHERE order_id=".(int)$conflictOrder['id']." AND reason='approval_date_conflict'")->fetchColumn()===1,'approval_conflict_has_case');
    echo "PASS: $checks campaign fault checks: lost commit acknowledgement/100 replays, benefit/audit rollback, manual-auto-webhook race, ordinary campaign, SQL interval boundaries, approval deadline and provider-date conflict.\n";
}finally{
    if($coordinator instanceof PDO&&$coordinator->inTransaction())$coordinator->rollBack();
    if(is_string($raceDir)&&is_dir($raceDir)){foreach(glob($raceDir.'/*')?:[]as$file)unlink($file);rmdir($raceDir);}
    $cleanup=$connect($dsn);$cleanup->exec('DROP DATABASE `'.$name.'`');
}
