<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignSchema,CampaignOperations,CampaignReviewController,PaymentService,EntitlementService,CampaignService,MercadoPago,RecoveryWorker};
$checks=0;
function check(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,'expected_'.$code.'_got_'.$e->getMessage());return;}throw new RuntimeException('expected_'.$code);}
$dummy=new class extends PDO{public function __construct(){}};
reject(fn()=>(new CampaignOperations($dummy,['environment'=>'test','campaign_admin_account_id'=>1]))->report(2),'campaign_admin_forbidden');
check(RecoveryWorker::nextCursor(['orders'=>20,'next_id'=>20,'retry'=>1])===20,'poison_does_not_pin_sweep');
check(RecoveryWorker::nextCursor(['orders'=>0,'next_id'=>20,'retry'=>0])===0,'sweep_wraps_to_revisit_failures');
if(($argv[1]??'')==='--pure'){echo "PASS: $checks pure campaign operation checks.\n";exit;}
$path=$argv[1]??'/tmp/crystal-payments-test/config.php';if(!str_starts_with(realpath($path)?:'','/tmp/crystal-payments-test/'))throw new RuntimeException('synthetic_configuration_required');
$config=require $path;$dsn=$config['db_dsn']??'';$seen=[];
if(!is_string($dsn)||!str_starts_with($dsn,'mysql:'))throw new RuntimeException('synthetic_database_required');
foreach(explode(';',substr($dsn,6))as $segment){if($segment==='')continue;$pair=explode('=',$segment,2);if(count($pair)!==2||isset($seen[$pair[0]])||!in_array($pair[0],['unix_socket','dbname','charset'],true))throw new RuntimeException('synthetic_database_required');$seen[$pair[0]]=$pair[1];}
if(($seen['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock'||($seen['dbname']??'')!=='payments_test')throw new RuntimeException('synthetic_database_required');
$db=new PDO($dsn,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$name='payments_test_campaign_operations_'.bin2hex(random_bytes(5));$db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`');
try{
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name)VALUES(1,'synthetic-strack'),(2,'synthetic-buyer');");
    foreach(['001','002']as $version){$sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$version.'.sql'));foreach(explode(';',$sql)as $statement)if(trim($statement)!=='')$db->exec($statement);}
    CampaignSchema::apply($db);$now=(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    $options=['environment'=>'test','receiver_id'=>'synthetic-receiver','sales_enabled'=>true,'campaigns_enabled'=>true,'campaign_admin_account_id'=>1];
    $s=new PaymentService($db,$options);$engine=new CampaignService($db,$options);$counter=0;
    $key=static function()use(&$counter):string{return 'operations-synthetic-'.str_pad((string)++$counter,16,'0',STR_PAD_LEFT);};
    $order=$s->createOrder(2,'coins_100',$key(),$engine->offer('coins_100')['offer_revision']);
    $bad=['provider'=>'mercadopago','environment'=>'test','external_id'=>'9200000001','order_public_id'=>$order['public_id'],'receiver_id'=>'synthetic-receiver','amount_cents'=>999,'currency'=>'BRL','status'=>'approved','provider_updated_at'=>$order['created_at']*1000+1000,'provider_approved_at'=>$order['created_at']*1000,'refunded_cents'=>0,'access_token'=>'never-store-this'];
    reject(fn()=>$s->applyVerifiedPayment($bad),'payment_amount_mismatch');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn()===0,'wrong_amount_no_credit');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_observations')->fetchColumn()===1,'verified_discrepancy_observed');
    $case=$db->query("SELECT * FROM myaac_payment_review_cases WHERE reason='payment_amount_mismatch'")->fetch(PDO::FETCH_ASSOC);
    check($case&&$case['payment_id']!==null,'verified_money_has_case_and_payment_identity');
    check(!str_contains($case['evidence_json'],'never-store-this'),'observation_excludes_secrets');
    reject(fn()=>$s->applyVerifiedPayment($bad),'payment_amount_mismatch');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_observations')->fetchColumn()===1,'observation_replay_identity');
    $good=array_replace($bad,['external_id'=>'9200000002','amount_cents'=>1000]);
    check($s->applyVerifiedPayment($good)['delivery_status']==='delivered','separate_valid_payment_preserves_contract');
    $entitlements=new EntitlementService($db,$options+['refresh_payment'=>fn(string $id)=>$s->refreshVerifiedPayment($bad),'resume_original'=>fn(int $o,int $p):array=>$s->resumeOriginal($o,$p)]);
    reject(fn()=>$entitlements->resolveCase((int)$case['id'],'fulfill_contract',['evidence'=>'Synthetic provider amount still differs'],1,'Cannot fulfill wrong amount',$key()),'financial_review');
    $comp=$entitlements->resolveCase((int)$case['id'],'compensate',['evidence'=>'Verified synthetic discrepancy','account_id'=>2,'product_type'=>'coins','quantity'=>25],1,'Strack synthetic exception',$key());
    check(isset($comp['compensation']),'quarantined_payment_can_be_adjudicated_after_fresh_query');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn()===125,'only_contract_and_explicit_compensation_credited');
    $stale=array_replace($good,['amount_cents'=>998,'provider_updated_at'=>$good['provider_updated_at']-1]);
    check($s->applyVerifiedPayment($stale)['delivery_status']==='delivered','stale_mismatch_does_not_reopen_valid_delivery');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_review_cases')->fetchColumn()===1,'stale_mismatch_does_not_create_current_case');
    $newEvidence=array_replace($bad,['status'=>'refunded','refunded_cents'=>999,'provider_updated_at'=>$bad['provider_updated_at']+1000]);
    reject(fn()=>$s->applyVerifiedPayment($newEvidence),'payment_amount_mismatch');
    check($db->query('SELECT state FROM myaac_payment_review_cases WHERE id='.(int)$case['id'])->fetchColumn()==='open','new_financial_evidence_reopens_case');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn()===125,'reopened_case_no_automatic_debit_or_credit');
    $correctedOrder=$s->createOrder(2,'coins_100',$key(),$engine->offer('coins_100')['offer_revision']);
    $incorrect=array_replace($bad,['external_id'=>'9200000010','order_public_id'=>$correctedOrder['public_id'],'provider_approved_at'=>$correctedOrder['created_at']*1000,'provider_updated_at'=>$correctedOrder['created_at']*1000+1000]);
    reject(fn()=>$s->applyVerifiedPayment($incorrect),'payment_amount_mismatch');
    $corrected=array_replace($incorrect,['amount_cents'=>1000,'provider_updated_at'=>$incorrect['provider_updated_at']+1000,'review_reason'=>null]);
    $held=$s->applyVerifiedPayment($corrected);
    check($held['delivery_status']==='manual_review'&&$held['review_reason']==='payment_amount_mismatch','raw_review_reason_cannot_bypass_existing_quarantine');
    check((int)$db->query("SELECT amount_cents FROM myaac_provider_payments WHERE external_id='9200000010'")->fetchColumn()===1000,'corrected_verified_amount_persisted_without_grant');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn()===125,'corrected_amount_still_requires_explicit_decision');
    $q=$db->prepare("INSERT INTO myaac_payment_review_cases(environment,order_id,reason,evidence_json,case_key,created_at,updated_at)VALUES('test',?,'synthetic_manual','{}',?,?,?)");
    for($i=0;$i<51;$i++)$q->execute([$order['id'],'operations-page-'.$i,$now-90000,$now-90000]);
    $session=[];$controller=new CampaignReviewController($db,$options);
    $page1=$controller->handle('GET',[],1,$session);$page2=$controller->handle('GET',['page'=>'2'],1,$session);
    check($page1['available']&&$page1['has_next']&&count($page1['cases'])===50,'review_first_page');
    check($page2['available']&&$page2['has_previous']&&count($page2['cases'])>=1,'review_old_cases_discoverable');
    $ops=new CampaignOperations($db,$options);$report=$ops->report(1);
    check($report['cases']['overdue']>=51,'overdue_cases_alert');
    check(count(array_filter($report['alerts'],fn(array $a):bool=>$a['code']==='cases_overdue'))===1,'overdue_link_present');
    check($report['invariants']['approved_without_right']===0&&$report['invariants']['inconsistent_rights']===0,'normal_purchase_no_false_entitlement_alert');
    $db->exec("INSERT INTO myaac_payment_launches(id,public_id,name,environment,created_at,updated_at)VALUES(1,'ops-launch','Synthetic launch','test',$now,$now)");
    $input=['public_id'=>'ops-beta','name'=>'Synthetic beta','starts_at'=>$now-60,'ends_at'=>null,'timezone'=>'UTC','multiplier'=>150,'restitution_enabled'=>true,'launch_id'=>1,'products'=>['coins_100']];
    $campaign=$engine->save(null,$input,1,'Synthetic campaign',$key(),null);$engine->transition($campaign['id'],'enable',1,'Synthetic campaign',$key(),$campaign['current_revision']);
    $missing=$s->createOrder(2,'coins_100',$key(),$engine->offer('coins_100')['offer_revision']);
    // Inject a broken writer's observation: the report must detect, never heal it.
    $q=$db->prepare("INSERT INTO myaac_provider_payments(provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,provider_approved_at,created_at,updated_at)VALUES('mercadopago','test','9200000003',?,'synthetic-receiver',1000,'BRL','approved',?,?,?,?)");$q->execute([$missing['id'],$missing['created_at']*1000+1000,$missing['created_at']*1000,$now,$now]);
    check($ops->report(1)['invariants']['approved_without_right']===1,'approved_without_right_alert');
    $normal=$s->createOrder(2,'coins_100',$key(),$engine->offer('coins_100')['offer_revision']);$normalPayment=array_replace($good,['external_id'=>'9200000004','order_public_id'=>$normal['public_id'],'provider_approved_at'=>$normal['created_at']*1000,'provider_updated_at'=>$normal['created_at']*1000+1000]);$s->applyVerifiedPayment($normalPayment);
    $db->exec('UPDATE myaac_payment_rights SET quantity=151 WHERE order_id='.(int)$normal['id']);
    check($ops->report(1)['invariants']['right_contract_mismatch']===1,'pending_contract_mismatch_alert');
    $db->exec("UPDATE myaac_payment_rights SET quantity=150,state='delivered' WHERE order_id=".(int)$normal['id']);
    $balance=(int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn();
    check($ops->report(1)['invariants']['inconsistent_rights']===1,'receipt_inconsistency_alert');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn()===$balance,'report_never_changes_balance');
    $db->exec("INSERT INTO myaac_payment_events(environment,external_id,request_id,status,next_attempt_at,last_error,created_at,updated_at)VALUES('test','9200000009','synthetic-unverified','manual_review',$now,'provider_receiver_mismatch',$now,$now)");
    check(count($ops->report(1)['verification_queue'])===1,'unverified_notifications_visible_without_claiming_money');
    // A poison checkout in segment one cannot keep a valid payment in segment two unseen.
    $legacy=new PaymentService($db,array_replace($options,['campaigns_enabled'=>false]));$orders=[];
    for($i=0;$i<21;$i++)$orders[]=$legacy->createOrder(2,'coins_100',$key());
    $db->exec("UPDATE myaac_payment_orders SET checkout_state='uncertain',checkout_started_at=".($now-120).' WHERE id='.(int)$orders[0]['id']);
    $last=$orders[20];$external='9200000099';
    $raw=['id'=>$external,'live_mode'=>false,'collector_id'=>'synthetic-receiver','external_reference'=>$last['public_id'],'currency_id'=>'BRL','transaction_amount'=>'10.00','status'=>'approved','date_last_updated'=>gmdate('Y-m-d\\TH:i:s\\Z',$last['created_at']+1),'date_approved'=>gmdate('Y-m-d\\TH:i:s\\Z',$last['created_at'])];
    $provider=new MercadoPago($options+['public_base_url'=>'https://example.invalid'],static function(string $method,string $path,?array $body)use($orders,$last,$raw):array {
        if(str_starts_with($path,'/checkout/preferences/search?'))throw new RuntimeException('provider_http_retry');
        if(str_starts_with($path,'/v1/payments/search?')){parse_str((string)parse_url($path,PHP_URL_QUERY),$args);$found=($args['external_reference']??'')===$last['public_id'];return ['status'=>200,'body'=>['results'=>$found?[['id'=>$raw['id']]]:[],'paging'=>['total'=>$found?1:0]]];}
        if($path==='/v1/payments/'.$raw['id'])return ['status'=>200,'body'=>$raw];
        throw new RuntimeException('provider_http_retry');
    });
    $worker=new RecoveryWorker($db,$legacy,$provider,$options);
    $first=$worker->reconcile(20,(int)$orders[0]['id']-1,1);check($first['retry']>0&&$first['orders']===20,'poison_segment_has_durable_error');
    $next=RecoveryWorker::nextCursor($first);check($next===(int)$orders[19]['id'],'poison_segment_advances');
    $worker->reconcile(20,$next,1);check($legacy->getOrder(2,$last['public_id'])['delivery_status']==='delivered','later_segment_payment_delivered');
    echo "PASS: $checks campaign operation checks: quarantine, fresh manual compensation, paging, alerts, reconciliation and poison recovery.\n";
}finally{$db->exec('USE payments_test; DROP DATABASE `'.$name.'`');}
