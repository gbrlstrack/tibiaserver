<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignRecoveryQueue,CampaignSchema,EntitlementService,PaymentService};
$checks=0;
function check(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function denied(callable $fn,string $code):void{try{$fn();}catch(DomainException|LogicException $e){check($e->getMessage()===$code,'unexpected_'.$e->getMessage());return;}throw new RuntimeException('expected_'.$code);}
check(CampaignRecoveryQueue::retryDelay(1)===5,'retry_first');
check(CampaignRecoveryQueue::retryDelay(2)===10,'retry_double');
check(CampaignRecoveryQueue::retryDelay(12)===3600,'retry_cap');
check(CampaignRecoveryQueue::errorCode(new RuntimeException('provider_http_retry'))==='provider_http_retry','provider_cause');
check(CampaignRecoveryQueue::errorCode(new RuntimeException('secret private response'))==='infrastructure_failure','sanitized_cause');
$dbError=new PDOException('sensitive database failure');$dbError->errorInfo=['40001',1213];
check(CampaignRecoveryQueue::errorCode($dbError)==='database_deadlock_retry','deadlock_cause');
if(($argv[1]??'')==='--pure'){echo "PASS: $checks pure campaign recovery checks.\n";exit;}
$configPath=$argv[1]??'/tmp/crystal-payments-test/config.php';
if(!str_starts_with(realpath($configPath)?:'','/tmp/crystal-payments-test/'))throw new RuntimeException('synthetic_configuration_required');
$config=require $configPath;$dsn=$config['db_dsn']??'';
if(!str_starts_with($dsn,'mysql:'))throw new RuntimeException('synthetic_database_required');
$seen=[];
foreach(explode(';',substr($dsn,6))as$segment){if($segment==='')continue;$pair=explode('=',$segment,2);if(count($pair)!==2||isset($seen[$pair[0]])||!in_array($pair[0],['unix_socket','dbname','charset'],true))throw new RuntimeException('synthetic_database_required');$seen[$pair[0]]=$pair[1];}
if(($seen['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock'||($seen['dbname']??'')!=='payments_test')throw new RuntimeException('synthetic_database_required');
$db=new PDO($dsn,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$name='payments_campaign_recovery_'.bin2hex(random_bytes(5));$db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`');
try {
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name) VALUES(1,'synthetic-strack'),(2,'poison-original'),(3,'healthy-original'),(4,'poison-right'),(5,'healthy-right'),(6,'lease-test');");
    foreach(['001','002']as$version){$sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$version.'.sql'));foreach(explode(';',$sql)as$statement)if(trim($statement)!=='')$db->exec($statement);}
    // v3 schema compatibility is detected without querying absent queue tables.
    $db->exec('CREATE TABLE myaac_payment_campaign_environments(environment VARCHAR(16) PRIMARY KEY,phase VARCHAR(24) NOT NULL,revision INT UNSIGNED NOT NULL DEFAULT 1,launch_id BIGINT UNSIGNED NULL,sales_enabled TINYINT UNSIGNED DEFAULT 1,deliveries_enabled TINYINT UNSIGNED DEFAULT 1,updated_at BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB');
    check(!(new CampaignRecoveryQueue($db,'test'))->available(),'v3_without_queue_compatible');
    $db->exec('DROP TABLE myaac_payment_campaign_environments');
    CampaignSchema::apply($db);$queue=new CampaignRecoveryQueue($db,'test');check($queue->available(),'v4_queue_available');
    $now=(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();$db->exec('SET timestamp='.$now);
    $options=['environment'=>'test','receiver_id'=>'synthetic-receiver','sales_enabled'=>true,'campaigns_enabled'=>false,'campaign_admin_account_id'=>1];
    $service=new PaymentService($db,$options);$poison=['1001'=>true,'1003'=>true];$observed=[];
    $refresh=static function(string $external)use(&$poison,&$observed,&$service,$db):void{
        $observed[]=$external;
        if($poison[$external]??false)throw new RuntimeException('provider_http_retry');
        $q=$db->prepare('SELECT p.*,o.public_id AS order_public_id FROM myaac_provider_payments p JOIN myaac_payment_orders o ON o.id=p.order_id WHERE p.external_id=?');$q->execute([$external]);$payment=$q->fetch(PDO::FETCH_ASSOC);
        if(!$payment)throw new DomainException('payment_not_found');
        foreach(['amount_cents','provider_updated_at','refunded_cents']as$field)$payment[$field]=(int)$payment[$field];
        $payment['provider_approved_at']=$payment['provider_approved_at']===null?null:(int)$payment['provider_approved_at'];
        $service->applyVerifiedPayment($payment);
    };
    $service->setPaymentRefresher($refresh);
    $e=new EntitlementService($db,$options+['refresh_payment'=>$refresh,'resume_original'=>fn(int $orderId,int $paymentId):array=>$service->resumeOriginal($orderId,$paymentId)]);
    $seed=static function(int $id,int $account,bool $right=false)use($db,$now):void{
        $quantity=$right?150:100;
        $q=$db->prepare('INSERT INTO myaac_payment_orders(id,public_id,account_id,environment,product_id,product_type,quantity,amount_cents,idempotency_key,financial_status,created_at,expires_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$id,str_pad((string)$id,32,'0',STR_PAD_LEFT),$account,'test','coins_100','coins',$quantity,1000,'synthetic-queue-order-'.$id,'approved',$now,$now+86400,$now]);
        $q=$db->prepare('INSERT INTO myaac_provider_payments(id,provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,provider_approved_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$id,'mercadopago','test',(string)(1000+$id),$id,'synthetic-receiver',1000,'BRL','approved',$now*1000+1000,$now*1000,$now,$now]);
        if($right){
            $q=$db->prepare('INSERT INTO myaac_payment_campaign_order_snapshots(order_id,offer_revision,original_quantity,multiplier,bonus_quantity,total_quantity,restitution_enabled,launch_id,approval_deadline,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)');$q->execute([$id,'synthetic-queue-offer',100,150,50,150,1,1,$now+86400,$now]);
            $q=$db->prepare('INSERT INTO myaac_payment_rights(id,order_id,payment_id,account_id,launch_id,product_type,quantity,provider_approved_at,financial_version,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$id,$id,$id,$account,1,'coins',150,$now*1000,$now*1000+1000,$now,$now]);
        }
    };
    $seed(1,2);$seed(2,3);
    $first=$e->resumePending(1);check($first['pending']===1,'poison_original_pending');
    $second=$e->resumePending(1);check($second['original']===1,'healthy_original_not_starved');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=3')->fetchColumn()===100,'healthy_original_once');
    check($observed===['1001','1002'],'bounded_work_one_item_each_call');
    check((int)$db->query("SELECT cursor_id FROM myaac_payment_recovery_cursors WHERE environment='test' AND stream='original'")->fetchColumn()===2,'discovery_cursor_advanced');
    // Twelve failed verified-provider attempts become an explicit human case.
    for($i=1;$i<12;$i++){
        $db->exec("UPDATE myaac_payment_recovery_queue SET next_attempt_at=0 WHERE environment='test' AND stream='original' AND item_id=1");
        $e->resumePending(1);
    }
    $job=$db->query("SELECT * FROM myaac_payment_recovery_queue WHERE environment='test' AND stream='original' AND item_id=1")->fetch(PDO::FETCH_ASSOC);
    check($job['state']==='manual_review'&&(int)$job['attempts']===12&&$job['last_error']==='provider_http_retry','exhaustion_tracks_cause');
    check($db->query('SELECT review_reason FROM myaac_payment_orders WHERE id=1')->fetchColumn()==='recovery_retries_exhausted','exhaustion_blocks_original');
    $case=$db->query("SELECT * FROM myaac_payment_review_cases WHERE payment_id=1 AND reason='recovery_retries_exhausted'")->fetch(PDO::FETCH_ASSOC);
    check((bool)$case&&str_contains($case['evidence_json'],'provider_http_retry'),'exhaustion_has_human_evidence');
    $before=count($observed);$e->resumePending(1);check(count($observed)===$before,'exhausted_job_not_discarded_or_retried');
    $db->exec("INSERT INTO myaac_payment_launches(id,public_id,name,environment,opened_at,reset_status,reset_completed_at,created_at,updated_at) VALUES(1,'synthetic-official','Synthetic launch','test',$now,'completed',$now,$now,$now)");
    $db->exec("UPDATE myaac_payment_campaign_environments SET phase='lancamento',launch_id=1 WHERE environment='test'");
    $seed(3,4,true);$seed(4,5,true);
    $db->exec("INSERT INTO myaac_payment_deliveries(order_id,payment_id,product_type,quantity,balance_before,balance_after,delivered_at) VALUES(3,3,'coins',150,0,150,$now)");
    check($e->resumePending(1)['pending']===1,'poison_right_pending');
    check($e->resumePending(1)['restituted']===1,'healthy_right_not_starved');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=5')->fetchColumn()===150,'healthy_restitution_once');
    $receipt=$e->deliverRight(4);
    $actionKey='synthetic-admin-confirm-0001';
    check($e->deliverRight(4,1,'Confirm existing receipt',$actionKey)===$receipt,'admin_existing_receipt_action');
    check($e->deliverRight(4,1,'Confirm existing receipt',$actionKey)===$receipt,'admin_existing_receipt_replay');
    denied(fn()=>$e->deliverRight(4,1,'Changed content',$actionKey),'action_conflict');
    denied(fn()=>$e->deliverRight(4,1,'Missing key'),'invalid_action_key');
    check((int)$db->query("SELECT COUNT(*) FROM myaac_payment_audit WHERE event_type='restitution_confirmed'")->fetchColumn()===1,'admin_confirmation_audited_once');
    $q=$db->query("SELECT p.*,o.public_id AS order_public_id FROM myaac_provider_payments p JOIN myaac_payment_orders o ON o.id=p.order_id WHERE p.id=4");$partial=$q->fetch(PDO::FETCH_ASSOC);
    foreach(['amount_cents','provider_updated_at','provider_approved_at','refunded_cents']as$field)$partial[$field]=(int)$partial[$field];
    $partial['refunded_cents']=1;$partial['provider_updated_at']++;
    $result=$service->applyVerifiedPayment($partial);
    check($result['delivery_status']==='delivered'&&$result['review_reason']==='financial_review','partial_refund_preserves_launch_receipt');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=5')->fetchColumn()===150,'partial_refund_no_debit');
    check($e->deliverRight(4)===$receipt,'partial_refund_replay_same_receipt');
    // SQL snapshots are accepted as internal inputs, but their old/forged
    // database metadata must never override the newly persisted payment.
    $excess=$partial;$excess['external_id']='9999';$excess['refunded_cents']=0;$excess['provider_updated_at']++;
    $excess['id']=999999;$excess['order_id']=999998;$excess['review_reason']='approval_date_missing';
    $excess['created_at']=0;$excess['updated_at']=0;
    $result=$service->applyVerifiedPayment($excess);
    check($result['delivery_status']==='delivered'&&$result['review_reason']==='excess_payment','excess_preserves_launch_delivery');
    $persisted=$db->query("SELECT * FROM myaac_provider_payments WHERE environment='test' AND external_id='9999'")->fetch(PDO::FETCH_ASSOC);
    check((int)$persisted['id']!==$excess['id']&&(int)$persisted['order_id']===4,'incoming_database_ids_never_replace_payment_identity');
    check((int)$persisted['created_at']>0&&(int)$persisted['updated_at']>0,'incoming_timestamps_never_replace_persisted_metadata');
    $extraCase=$db->query("SELECT * FROM myaac_payment_review_cases WHERE payment_id=".(int)$persisted['id']." AND reason='excess_payment'")->fetch(PDO::FETCH_ASSOC);
    check((bool)$extraCase&&(int)$extraCase['order_id']===4,'excess_case_uses_real_persisted_payment');
    check((int)$db->query('SELECT refunded_cents FROM myaac_provider_payments WHERE id=4')->fetchColumn()===1,'extra_input_does_not_rewrite_original_refund');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=5')->fetchColumn()===150,'excess_input_never_creates_another_credit');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_restitutions WHERE right_id=4')->fetchColumn()===1,'refund_and_excess_do_not_repeat_receipt');
    // An original beta receipt does not count as a completed launch job.
    for($i=1;$i<12;$i++){
        $db->exec("UPDATE myaac_payment_recovery_queue SET next_attempt_at=0 WHERE environment='test' AND stream='right' AND item_id=3");
        $e->resumePending(1);
    }
    check($db->query('SELECT state FROM myaac_payment_rights WHERE id=3')->fetchColumn()==='blocked','exhausted_right_blocked_despite_beta_receipt');
    check((int)$db->query("SELECT COUNT(*) FROM myaac_payment_review_cases WHERE payment_id=3 AND reason='recovery_retries_exhausted'")->fetchColumn()===1,'exhausted_right_has_case');
    check($db->query('SELECT delivery_status FROM myaac_payment_orders WHERE id=3')->fetchColumn()==='delivered','original_receipt_preserved_on_launch_failure');
    $seed(5,6);
    $claimed=$queue->claim(1);check(count($claimed)===1&&$claimed[0]['stream']==='original'&&$claimed[0]['item_id']===5,'queue_claim_identity');
    check($queue->claim(1)===[],'leased_item_not_claimed_twice');
    $db->exec("UPDATE myaac_payment_recovery_queue SET lease_until=0 WHERE stream='original' AND item_id=5");
    $reclaimed=$queue->claim(1);check(count($reclaimed)===1&&$reclaimed[0]['attempts']===$claimed[0]['attempts']+1,'expired_lease_reclaimed');
    check($queue->finish($claimed[0],null)['lost_lease'],'old_holder_cannot_finish_new_lease');
    check($queue->finish($reclaimed[0],null)['state']==='done','new_holder_finishes');
    for($i=0;$i<55;$i++){
        $q=$db->prepare('INSERT INTO myaac_payment_review_cases(environment,order_id,payment_id,reason,evidence_json,case_key,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)');$q->execute(['test',1,1,'synthetic_page_'.$i,'{}','pagination-case-'.$i,$now,$now]);
    }
    $total=$e->countCases(1);check($total>=58,'all_cases_counted');
    $page1=$e->listCases(1,50,0);$page2=$e->listCases(1,50,50);
    check(count($page1)===50&&count($page2)===$total-50,'older_cases_paginated');
    check((int)$page1[0]['id']===(int)$case['id'],'oldest_open_case_first');
    denied(fn()=>$e->countCases(2),'campaign_admin_forbidden');
    echo "PASS: $checks campaign recovery checks: bounded fairness, durable retries, exhaustion cases, leases, admin idempotency, partial refund, excess payment and pagination.\n";
} finally {$db->exec('USE payments_test');$db->exec('DROP DATABASE `'.$name.'`');}
