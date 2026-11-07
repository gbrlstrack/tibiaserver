<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignAudit,CampaignSchema,CampaignService,PaymentService,EntitlementService,PageController,AccountWriter};
$checks=0;
function verify(bool $condition,string $message): void { global $checks; if(!$condition) throw new RuntimeException($message); ++$checks; }
function denied(callable $operation,string $code): void {
    try { $operation(); } catch (DomainException $e) { verify($e->getMessage()===$code,'expected_'.$code.'_received_'.$e->getMessage()); return; }
    throw new RuntimeException('expected_'.$code);
}
$clean=CampaignAudit::filtered(['access_token'=>'secret','email'=>'private','nested'=>['password'=>'hidden','quantity'=>150],'status'=>'approved']);
verify(!isset($clean['access_token'],$clean['email']) && $clean['nested']===['quantity'=>150], 'audit_filters_secrets');
verify(!str_contains(CampaignAudit::json(['payload'=>['token'=>'secret'],'quantity'=>150]),'secret'),'audit_no_raw_payload');
$dummy=new class extends PDO { public function __construct() {} };
denied(fn()=>(new EntitlementService($dummy,['campaign_admin_account_id'=>1]))->listCases(2),'campaign_admin_forbidden');
$session=[];
$reviewOptions=['environment'=>'test','campaign_admin_account_id'=>1];
$review=new \Crystal\Payments\CampaignReviewController($dummy,$reviewOptions);
verify($review->handle('GET',[],2,$session)['available']===false&&$session===[],'review_auth_before_sql');
$badCsrf=$review->handle('POST',['csrf'=>'invalid'],1,$session);
verify(str_contains($badCsrf['error'],'sessão expirou'),'review_csrf_before_sql');
spl_autoload_register(static function(string $class):void {
    if(str_starts_with($class,'Twig\\')){$file=dirname(__DIR__,2).'/system/libs/'.str_replace('\\','/',$class).'.php';if(is_file($file))require $file;}
});
$twig=new \Twig\Environment(new \Twig\Loader\FilesystemLoader(dirname(__DIR__,2).'/system/templates'),['strict_variables'=>true]);
$render=['available'=>true,'error'=>null,'success'=>null,'cases'=>[],'case'=>null,'operation'=>['phase'=>'beta','sales_enabled'=>1,'deliveries_enabled'=>1,'revision'=>1],'launch'=>null,'csrf'=>'synthetic','action_key'=>str_repeat('a',64),'environment'=>'test'];
verify(str_contains($twig->render('admin.payment-reviews.html.twig',$render),'Cadastrar lançamento'),'review_operation_render');
$render['case']=['id'=>1,'state'=>'open','account_id'=>2,'quantity'=>150,'product_type'=>'coins','amount_cents'=>1000,'original_delivery'=>null,'right'=>null,'restitution'=>null,'compensation'=>null,'evidence_json'=>'<script>bad()</script>','audit'=>[]];
$html=$twig->render('admin.payment-reviews.html.twig',$render);
verify(!str_contains($html,'<script>bad()')&&str_contains($html,'evidence'),'review_evidence_escaped');
if (($argv[1]??'')==='--pure') { echo "PASS: $checks pure campaign payment checks.\n"; exit; }
$path=$argv[1]??'/tmp/crystal-payments-test/config.php';
if(!str_starts_with(realpath($path)?:'','/tmp/crystal-payments-test/'))throw new RuntimeException('synthetic_configuration_required');
$config=require $path;$dsn=$config['db_dsn']??'';
if(!is_string($dsn)||!str_starts_with($dsn,'mysql:'))throw new RuntimeException('synthetic_database_required');
$seen=[];
foreach(explode(';',substr($dsn,6)) as $part){if($part==='')continue;$pair=explode('=',$part,2);if(count($pair)!==2||isset($seen[$pair[0]])||!in_array($pair[0],['unix_socket','dbname','charset'],true))throw new RuntimeException('synthetic_database_required');$seen[$pair[0]]=$pair[1];}
if(($seen['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock'||($seen['dbname']??'')!=='payments_test')throw new RuntimeException('synthetic_database_required');
$connect=static fn(string $target):PDO=>new PDO($target,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db=$connect($dsn);$name='payments_test_campaign_flow_'.bin2hex(random_bytes(5));
$db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`');
$fixtureDsn='mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname='.$name;
$privateConfig='/tmp/crystal-payments-test/'.$name.'.php';
try {
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),password VARCHAR(255) DEFAULT '',email VARCHAR(255) DEFAULT '',coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name) VALUES(1,'synthetic-strack'),(2,'coins-buyer'),(3,'vip-buyer'),(4,'overflow-buyer'),(5,'rollback-buyer'),(6,'concurrent-buyer');");
    foreach(['001','002'] as $v){$sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$v.'.sql'));foreach(explode(';',$sql)as $statement)if(trim($statement)!=='')$db->exec($statement);}
    CampaignSchema::apply($db);
    $isolated=array_replace($config,['db_dsn'=>$fixtureDsn,'environment'=>'test','receiver_id'=>'123','sales_enabled'=>true,'campaigns_enabled'=>false]);
    file_put_contents($privateConfig,'<?php return '.var_export($isolated,true).';');chmod($privateConfig,0600);
    // Regressions run on this disposable v3 schema, never on payments_test's tables.
    foreach(['service','page','recovery','review-recovery'] as $regression) {
        $process=proc_open([PHP_BINARY,__DIR__.'/'.$regression.'.php',$privateConfig],[0=>['pipe','r'],1=>STDOUT,2=>STDERR],$pipes);
        if(!is_resource($process))throw new RuntimeException('regression_start_failed');fclose($pipes[0]);
        verify(proc_close($process)===0,'legacy_regression_'.$regression);
    }
    $now=(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    $db->exec("INSERT INTO myaac_payment_launches(id,public_id,name,environment,created_at,updated_at) VALUES(1,'synthetic-official','Synthetic official','test',$now,$now)");
    $db->exec("UPDATE myaac_payment_campaign_environments SET launch_id=1 WHERE environment='test'");
    $options=['environment'=>'test','receiver_id'=>'synthetic-receiver','sales_enabled'=>true,'campaigns_enabled'=>true,'campaign_admin_account_id'=>1];
    $service=new PaymentService($db,$options);$engine=new CampaignService($db,$options);
    $counter=0;$key=static function()use(&$counter):string{return 'campaign-integration-'.str_pad((string)++$counter,16,'0',STR_PAD_LEFT);};
    $input=['public_id'=>'integration-beta','name'=>'Synthetic Beta','environment'=>'test','starts_at'=>$now-60,'ends_at'=>null,'timezone'=>'UTC','multiplier'=>150,'restitution_enabled'=>true,'launch_id'=>1,'products'=>['coins_100','vip_30']];
    $campaign=$engine->save(null,$input,1,'synthetic fixture',$key(),null);
    $campaign=$engine->transition($campaign['id'],'enable',1,'synthetic enable',$key(),$campaign['current_revision']);
    $offer=$engine->offer('coins_100');
    denied(fn()=>$service->createOrder(2,'coins_100',$key()),'offer_revision_required');
    $idempotency=$key();$coin=$service->createOrder(2,'coins_100',$idempotency,$offer['offer_revision']);
    verify($coin['quantity']===150 && $coin['original_quantity']===100 && $coin['bonus_quantity']===50 && $coin['amount_cents']===1000,'snapshot_exact_contract');
    verify($coin['approval_deadline']===$coin['created_at']+86400,'snapshot_deadline');
    verify($service->getOrder(3,$coin['public_id'])===null,'snapshot_ownership');
    $vip=$service->createOrder(3,'vip_30',$key(),$engine->offer('vip_30')['offer_revision']);
    verify($vip['quantity']===30 && $vip['multiplier']===100 && $vip['restitution_enabled'],'vip_no_multiplier');
    $late=$service->createOrder(2,'coins_100',$key(),$offer['offer_revision']);
    $missing=$service->createOrder(2,'coins_100',$key(),$offer['offer_revision']);
    $overflow=$service->createOrder(4,'coins_100',$key(),$offer['offer_revision']);
    $rollback=$service->createOrder(5,'coins_100',$key(),$offer['offer_revision']);
    $held=$service->createOrder(2,'coins_100',$key(),$offer['offer_revision']);
    $parallel=$service->createOrder(6,'coins_100',$key(),$offer['offer_revision']);
    $refunded=$service->createOrder(2,'coins_100',$key(),$offer['offer_revision']);
    $payments=[];$paymentSequence=8000000000;
    $paid=static function(array $order,?int $approval=null)use(&$paymentSequence):array {
        $at=$approval??$order['created_at']*1000;
        return ['provider'=>'mercadopago','environment'=>'test','external_id'=>(string)++$paymentSequence,'order_public_id'=>$order['public_id'],'receiver_id'=>'synthetic-receiver','amount_cents'=>$order['amount_cents'],'currency'=>'BRL','status'=>'approved','provider_updated_at'=>max($at,$order['created_at']*1000)+1000,'provider_approved_at'=>$at,'refunded_cents'=>0];
    };
    $apply=static function(array $payment)use(&$service,&$payments):array{$payments[$payment['external_id']]=$payment;return $service->applyVerifiedPayment($payment);};
    $refresh=static function(string $external)use(&$service,&$payments):void{if(!isset($payments[$external]))throw new RuntimeException('synthetic_payment_unknown');$service->applyVerifiedPayment($payments[$external]);};
    $service->setPaymentRefresher($refresh);
    $entitlements=static fn():EntitlementService=>new EntitlementService($db,$options+['refresh_payment'=>$refresh,'resume_original'=>fn(int $orderId,int $paymentId):array=>$service->resumeOriginal($orderId,$paymentId)]);
    $coinPayment=$paid($coin);verify($apply($coinPayment)['delivery_status']==='delivered','beta_delivery');
    for($i=0;$i<100;$i++)$apply($coinPayment);
    verify((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn()===150,'hundred_retries_one_credit');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_payment_rights WHERE order_id='.(int)$coin['id'])->fetchColumn()===1,'single_right');
    $vipPayment=$paid($vip);$apply($vipPayment);
    verify((int)$db->query('SELECT premdays_purchased FROM accounts WHERE id=3')->fetchColumn()===30,'vip_site_delivery');
    $latePayment=$paid($late,$late['approval_deadline']*1000+1);verify($apply($latePayment)['review_reason']==='approval_after_deadline','late_payment_review');
    $missingPayment=$paid($missing);$missingPayment['provider_approved_at']=null;verify($apply($missingPayment)['review_reason']==='approval_date_missing','missing_approval_review');
    $db->exec('UPDATE accounts SET coins_transferable=4294967295 WHERE id=4');
    $overflowPayment=$paid($overflow);verify($apply($overflowPayment)['review_reason']==='coin_limit','overflow_review');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_payment_rights WHERE order_id='.(int)$overflow['id'])->fetchColumn()===1,'right_survives_delivery_failure');
    $failure=new PaymentService($db,$options+['after_benefit'=>static fn()=>throw new RuntimeException('synthetic_crash')]);
    $rollbackPayment=$paid($rollback);
    try{$failure->applyVerifiedPayment($rollbackPayment);throw new LogicException('expected_crash');}catch(RuntimeException $e){verify($e->getMessage()==='synthetic_crash','crash_injected');}
    verify((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=5')->fetchColumn()===0,'crash_rolls_back_balance');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_provider_payments WHERE external_id='.$db->quote($rollbackPayment['external_id']))->fetchColumn()===0,'crash_rolls_back_payment');
    verify((int)$db->query("SELECT COUNT(*) FROM myaac_payment_attempts WHERE result='failed'")->fetchColumn()>0,'failed_attempt_survives_rollback');
    $apply($rollbackPayment);$parallelPayment=$paid($parallel);$apply($parallelPayment);
    $refundPayment=$paid($refunded);$apply($refundPayment);
    $refundPayment=array_replace($refundPayment,['status'=>'refunded','refunded_cents'=>1000,'provider_updated_at'=>$refundPayment['provider_updated_at']+1]);
    verify($apply($refundPayment)['review_reason']==='financial_review','refund_blocks_right_without_debit');
    $session=[];$checkoutCalls=0;$page=new PageController($service,function()use(&$checkoutCalls):void{++$checkoutCalls;});
    $view=$page->view(2,[],'GET',$session,true);
    $form=$twig->render('payments.html.twig',$view+['payments_link'=>'/?subtopic=payments','login_link'=>'/?accountmanagement']);
    verify(preg_match('/name="offer_revision" value="([a-f0-9]{64})"/',$form,$revisionField)===1,'campaign_form_has_offer_revision');
    $fresh=$page->view(2,['csrf'=>$view['csrf'],'idempotency_key'=>$view['idempotency'],'product_id'=>'coins_100','offer_revision'=>$revisionField[1]],'POST',$session,true);
    verify($fresh['error']===null && $fresh['order']['quantity']===150 && $checkoutCalls===1,'current_form_creates_campaign_order');
    $campaign=$engine->save($campaign['id'],array_replace($input,['multiplier'=>200]),1,'new contracts only',$key(),$campaign['current_revision']);
    verify($service->createOrder(2,'coins_100',$idempotency,'stale')['quantity']===150,'idempotency_preserves_old_terms');
    denied(fn()=>$service->createOrder(2,'coins_100',$key(),$offer['offer_revision']),'offer_outdated');
    $session=[];$checkoutCalls=0;$page=new PageController($service,function()use(&$checkoutCalls):void{++$checkoutCalls;});
    $view=$page->view(2,[],'GET',$session,true);
    $stale=$page->view(2,['csrf'=>$view['csrf'],'idempotency_key'=>$view['idempotency'],'product_id'=>'coins_100','offer_revision'=>$offer['offer_revision']],'POST',$session,true);
    verify($checkoutCalls===0 && $stale['order']===null && str_contains($stale['error'],'oferta mudou'),'stale_page_no_checkout');
    $off=new PaymentService($db,array_replace($options,['campaigns_enabled'=>false]));
    verify($off->applyVerifiedPayment($coinPayment)['quantity']===150,'flag_off_preserves_existing_snapshot');
    $extra=$paid($coin);verify($apply($extra)['review_reason']==='excess_payment','extra_real_payment_review');
    $revision=(int)$db->query("SELECT revision FROM myaac_payment_campaign_environments WHERE environment='test'")->fetchColumn();
    $entitlements()->phaseTransition('maintenance',[],1,'synthetic reset barrier',$key(),$revision);
    $heldPayment=$paid($held);verify($apply($heldPayment)['delivery_status']==='pending','maintenance_holds_delivery');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_payment_deliveries WHERE order_id='.(int)$held['id'])->fetchColumn()===0,'no_credit_during_maintenance');
    // Synthetic reset fixture only. No game/reset command is exposed by this test.
    $db->exec('UPDATE accounts SET coins_transferable=0,premdays=0,lastday=0,premdays_purchased=0 WHERE id BETWEEN 2 AND 6');
    $manifest=str_repeat('a',64);
    $db->exec("UPDATE myaac_payment_launches SET reset_status='completed',reset_completed_at=$now,opened_at=$now WHERE id=1");
    $db->exec("INSERT INTO myaac_payment_reset_steps(launch_id,step_key,state,manifest_hash,actor_id,reason,started_at,completed_at,created_at,updated_at) VALUES(1,'synthetic-cleanup','completed','$manifest',1,'synthetic fixture',$now,$now,$now,$now)");
    $revision=(int)$db->query("SELECT revision FROM myaac_payment_campaign_environments WHERE environment='test'")->fetchColumn();
    $entitlements()->phaseTransition('open_launch',[],1,'synthetic opening',$key(),$revision);
    $rightId=(int)$db->query('SELECT id FROM myaac_payment_rights WHERE order_id='.(int)$parallel['id'])->fetchColumn();
    if(!function_exists('pcntl_fork'))throw new RuntimeException('pcntl_required_for_concurrency');
    $raceDir='/tmp/crystal-payments-test/'.$name.'-race';
    if(!mkdir($raceDir,0700))throw new RuntimeException('race_directory_failed');
    // Hold the shared lock until BOTH public deliverRight calls are waiting.
    // In the old implementation both transactions opened their read view
    // before this lock, so the second waiter could not see the first receipt.
    $coordinator=$connect($fixtureDsn);$coordinator->beginTransaction();
    $coordinator->query("SELECT * FROM myaac_payment_campaign_environments WHERE environment='test' FOR UPDATE")->fetch();
    $children=[];
    for($i=0;$i<2;$i++){
        $pid=pcntl_fork();
        if($pid===-1){$coordinator->rollBack();foreach($children as $startedChild)pcntl_waitpid($startedChild,$ignored);throw new RuntimeException('fork_failed');}
        if($pid===0){
            try {
                $child=$connect($fixtureDsn);
                file_put_contents($raceDir.'/connection-'.$i,(string)$child->query('SELECT CONNECTION_ID()')->fetchColumn());
                // The synthetic provider reconfirms this unchanged payment.
                // No local transaction in this callback may consume the race barrier.
                $childRefresh=static function(string $id)use($parallelPayment):void {
                    if($id!==$parallelPayment['external_id'])throw new RuntimeException('unexpected_synthetic_payment');
                };
                $childEntitlements=new EntitlementService($child,$options+['refresh_payment'=>$childRefresh]);
                $receipt=$childEntitlements->deliverRight($rightId);
                for($repeat=0;$repeat<100;$repeat++) {
                    if($childEntitlements->deliverRight($rightId)!==$receipt)throw new RuntimeException('receipt_changed_on_replay');
                }
                file_put_contents($raceDir.'/receipt-'.$i,json_encode($receipt,JSON_THROW_ON_ERROR));
                exit(0);
            } catch(Throwable $e) {
                $code=preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$e->getMessage())?$e->getMessage():'database_or_concurrency_failure';
                fwrite(STDERR,'concurrent_restitution_failed:'.$code."\n");exit(1);
            }
        }
        $children[]=$pid;
    }
    $bothWaiting=false;$deadline=microtime(true)+10;
    try {
        $observer=$connect($fixtureDsn);
        while(microtime(true)<$deadline) {
            if(is_file($raceDir.'/connection-0')&&is_file($raceDir.'/connection-1')) {
                $ids=[(int)file_get_contents($raceDir.'/connection-0'),(int)file_get_contents($raceDir.'/connection-1')];
                $q=$observer->prepare("SELECT COUNT(*) FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id IN (?,?) AND trx_state='LOCK WAIT'");$q->execute($ids);
                if((int)$q->fetchColumn()===2){$bothWaiting=true;break;}
            }
            usleep(10000);
        }
    } finally {
        // Release both contenders before reaping, even if observation fails.
        $coordinator->commit();
        $outcomes=[];
        foreach($children as $pid){pcntl_waitpid($pid,$status);$outcomes[]=pcntl_wifexited($status)&&pcntl_wexitstatus($status)===0;}
    }
    verify($bothWaiting,'both_restitution_transactions_waited_on_environment');
    foreach($outcomes as $ok)verify($ok,'concurrent_restitution_process');
    $receipts=[];
    for($i=0;$i<2;$i++){$file=$raceDir.'/receipt-'.$i;verify(is_file($file),'concurrent_receipt_recorded');$receipts[]=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);}
    verify($receipts[0]===$receipts[1],'concurrent_restitution_same_receipt');
    $db=$connect($fixtureDsn);$service=new PaymentService($db,$options);$service->setPaymentRefresher($refresh);
    // Rebind closures after forked PDO descriptors are closed.
    $entitlements=static fn():EntitlementService=>new EntitlementService($db,$options+['refresh_payment'=>$refresh,'resume_original'=>fn(int $orderId,int $paymentId):array=>$service->resumeOriginal($orderId,$paymentId)]);
    verify((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=6')->fetchColumn()===150,'concurrent_restitution_once');
    $service->resumePending(100);
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_payment_restitutions WHERE right_id='.$rightId)->fetchColumn()===1,'unique_restitution_identity');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_payment_restitution_outbox WHERE restitution_id='.(int)$receipts[0]['id'])->fetchColumn()===1,'concurrent_restitution_one_notification');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_payment_review_cases WHERE right_id='.$rightId)->fetchColumn()===0,'concurrency_is_not_financial_review');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_payment_deliveries WHERE order_id='.(int)$held['id'])->fetchColumn()===0,'held_beta_payment_never_credited_as_beta_after_reset');
    verify($service->getOrder(2,$held['public_id'])['restitution_state']==='delivered','maintenance_approval_recovered_at_launch');
    verify((int)$db->query('SELECT premdays_purchased FROM accounts WHERE id=3')->fetchColumn()===30,'vip_restituted_once');
    $before=(int)$db->query('SELECT lastday FROM accounts WHERE id=3')->fetchColumn();$service->resumePending(100);
    verify((int)$db->query('SELECT lastday FROM accounts WHERE id=3')->fetchColumn()===$before,'vip_retry_does_not_extend');
    $caseId=(int)$db->query('SELECT id FROM myaac_payment_review_cases WHERE order_id='.(int)$missing['id'].' AND reason=\'approval_date_missing\'')->fetchColumn();
    $resolveKey=$key();$resolved=$entitlements()->resolveCase($caseId,'fulfill_contract',['evidence'=>'Synthetic verified provider evidence'],1,'Strack synthetic decision',$resolveKey);
    verify($resolved['state']==='resolved' && isset($resolved['receipt']),'manual_fulfillment_uses_right');
    verify($entitlements()->resolveCase($caseId,'fulfill_contract',['evidence'=>'Synthetic verified provider evidence'],1,'Strack synthetic decision',$resolveKey)===$resolved,'manual_resolution_replay');
    denied(fn()=>$entitlements()->resolveCase($caseId,'fulfill_contract',['evidence'=>'different'],1,'different',$resolveKey),'action_conflict');
    $extraCase=(int)$db->query('SELECT id FROM myaac_payment_review_cases WHERE payment_id=(SELECT id FROM myaac_provider_payments WHERE external_id='.$db->quote($extra['external_id']).')')->fetchColumn();
    $compKey=$key();$comp=['evidence'=>'Synthetic extra-payment evidence','account_id'=>2,'product_type'=>'coins','quantity'=>25];
    $compensated=$entitlements()->resolveCase($extraCase,'compensate',$comp,1,'Strack synthetic compensation',$compKey);
    verify(isset($compensated['compensation']),'explicit_compensation_recorded');
    verify($entitlements()->resolveCase($extraCase,'compensate',$comp,1,'Strack synthetic compensation',$compKey)===$compensated,'compensation_idempotent');
    verify((int)$db->query('SELECT COUNT(*) FROM myaac_payment_compensation_outbox WHERE compensation_id='.(int)$compensated['compensation']['id'])->fetchColumn()===1,'compensation_notification_identity');
    verify((int)$db->query("SELECT COUNT(*) FROM myaac_payment_rights WHERE state='blocked'")->fetchColumn()>=3,'late_refund_overflow_remain_visible');
    echo "PASS: $checks campaign payment checks: legacy regressions, snapshots, deadlines, review, rollback, maintenance, launch, concurrent restitution, VIP and compensation.\n";
} finally {
    if(isset($coordinator)&&$coordinator->inTransaction())$coordinator->rollBack();
    if(isset($raceDir)&&is_dir($raceDir)){foreach(glob($raceDir.'/*')?:[]as $file)unlink($file);rmdir($raceDir);}
    if(is_file($privateConfig))unlink($privateConfig);
    $cleanup=$connect($dsn);$cleanup->exec('DROP DATABASE `'.$name.'`');
}
