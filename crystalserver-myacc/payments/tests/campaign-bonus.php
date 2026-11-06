<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignBonusCompensation,CampaignSchema,EntitlementService,PaymentService};
$checks=0;
function check(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function denied(callable $fn,string $code):void{try{$fn();}catch(DomainException $error){check($error->getMessage()===$code,'expected_'.$code.'_received_'.$error->getMessage());return;}throw new RuntimeException('expected_'.$code);}
$base=['order_public_id'=>str_repeat('a',32),'external_id'=>'9001','payment_id'=>1,'account_id'=>2,'original_quantity'=>100,'bonus_quantity'=>100,'amount_cents'=>1000,'reason'=>'Synthetic authorized bonus correction'];
check(CampaignBonusCompensation::request($base)==$base,'normalized_explicit_terms');
foreach(['payment_id','account_id','original_quantity','bonus_quantity','amount_cents']as$field)denied(fn()=>CampaignBonusCompensation::request(array_replace($base,[$field=>0])),'invalid_bonus_request');
denied(fn()=>CampaignBonusCompensation::request(array_replace($base,['bonus_quantity'=>'100'])),'invalid_bonus_request');
denied(fn()=>CampaignBonusCompensation::request(array_replace($base,['order_public_id'=>'invalid'])),'invalid_bonus_request');
denied(fn()=>CampaignBonusCompensation::request(array_replace($base,['reason'=>''])),'invalid_bonus_request');
$dummy=new class extends PDO{public function __construct(){}};
$helper=new CampaignBonusCompensation($dummy,['environment'=>'test','campaign_admin_account_id'=>1],static fn()=>throw new RuntimeException('provider_must_not_be_called'));
denied(fn()=>$helper->check($base,2),'campaign_admin_forbidden');
denied(fn()=>$helper->apply($base,2),'campaign_admin_forbidden');
if(($argv[1]??'')==='--pure'){echo "PASS: $checks pure bonus argument/authorization checks; no database or provider accessed.\n";exit;}
$path=$argv[1]??'/tmp/crystal-payments-test/config.php';
if(!str_starts_with(realpath($path)?:'','/tmp/crystal-payments-test/'))throw new RuntimeException('synthetic_configuration_required');
$config=require $path;$dsn=$config['db_dsn']??'';
if(!is_string($dsn)||!str_starts_with($dsn,'mysql:'))throw new RuntimeException('synthetic_database_required');
$parts=[];foreach(explode(';',substr($dsn,6))as$part){if($part==='')continue;$pair=explode('=',$part,2);if(count($pair)!==2||isset($parts[$pair[0]])||!in_array($pair[0],['unix_socket','dbname','charset'],true))throw new RuntimeException('synthetic_database_required');$parts[$pair[0]]=$pair[1];}
if(($parts['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock'||($parts['dbname']??'')!=='payments_test')throw new RuntimeException('synthetic_database_required');
final class BonusLostAckPDO extends PDO{
    public int $loseForAccount=0;
    public function commit():bool{
        $ok=parent::commit();
        if($ok&&$this->loseForAccount>0&&(int)$this->query('SELECT COUNT(*) FROM myaac_payment_compensations WHERE account_id='.$this->loseForAccount)->fetchColumn()>0){$this->loseForAccount=0;throw new RuntimeException('synthetic_bonus_commit_ack_lost');}
        return $ok;
    }
}
$connect=static function(string $target,bool $lost=false)use($config):PDO{$class=$lost?BonusLostAckPDO::class:PDO::class;return new $class($target,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);};
$db=$connect($dsn);$name='payments_campaign_bonus_'.bin2hex(random_bytes(5));$db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`');
$fixtureDsn='mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname='.$name;$raceDir=null;
try{
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name,coins_transferable) VALUES(1,'synthetic-strack',0),(2,'additive-buyer',137),(3,'lost-ack-buyer',100),(4,'refund-race-buyer',100),(5,'guard-buyer',100),(6,'concurrent-buyer',100);");
    foreach(['001','002']as$v){$sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$v.'.sql'));foreach(explode(';',$sql)as$statement)if(trim($statement)!=='')$db->exec($statement);}
    CampaignSchema::apply($db);$now=(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    $options=['environment'=>'test','campaign_admin_account_id'=>1,'receiver_id'=>'synthetic-receiver','sales_enabled'=>true,'campaigns_enabled'=>false];
    $payments=[];$requests=[];
    for($id=1;$id<=5;$id++){
        $public=str_pad(dechex($id),32,'0',STR_PAD_LEFT);$account=$id+1;$external=(string)(9000+$id);
        $q=$db->prepare('INSERT INTO myaac_payment_orders(id,public_id,account_id,environment,product_id,product_type,quantity,amount_cents,idempotency_key,financial_status,delivery_status,created_at,expires_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$id,$public,$account,'test','coins_100','coins',100,1000,'synthetic-manual-bonus-'.$id,'approved','delivered',$now,$now+86400,$now]);
        $q=$db->prepare('INSERT INTO myaac_provider_payments(id,provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,provider_approved_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$id,'mercadopago','test',$external,$id,'synthetic-receiver',1000,'BRL','approved',$now*1000+1000,$now*1000,$now,$now]);
        $db->exec("INSERT INTO myaac_payment_deliveries(order_id,payment_id,product_type,quantity,balance_before,balance_after,delivered_at) VALUES($id,$id,'coins',100,0,100,$now)");
        $db->exec("INSERT INTO coins_transactions(account_id,type,coin_type,amount,description) VALUES($account,1,3,100,'Synthetic original delivery')");
        $payments[$external]=['provider'=>'mercadopago','environment'=>'test','external_id'=>$external,'order_public_id'=>$public,'receiver_id'=>'synthetic-receiver','amount_cents'=>1000,'currency'=>'BRL','status'=>'approved','provider_updated_at'=>$now*1000+1000,'provider_approved_at'=>$now*1000,'refunded_cents'=>0];
        $requests[$id]=array_replace($base,['order_public_id'=>$public,'external_id'=>$external,'payment_id'=>$id,'account_id'=>$account]);
    }
    $db->exec("INSERT INTO coins_transactions(account_id,type,coin_type,amount,description) VALUES(2,1,3,37,'Synthetic independent prior balance')");
    $calls=0;$provider=static function(string $external)use(&$payments,&$calls):array{++$calls;if(!isset($payments[$external]))throw new RuntimeException('unexpected_synthetic_payment');return $payments[$external];};
    $helper=new CampaignBonusCompensation($db,$options,$provider);
    $counts=static function()use(&$db):array{$rows=[];foreach(['myaac_payment_review_cases','myaac_payment_audit','myaac_payment_attempts','myaac_payment_observations','myaac_payment_compensations','myaac_payment_compensation_outbox','coins_transactions']as$table)$rows[$table]=(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();return $rows;};
    $before=$counts();$view=$helper->check($requests[1],1);
    check($view['eligible']&&$view['original_delivered']===100&&$view['additional_coins']===100,'check_displays_concrete_correction');
    check($before===$counts()&&(int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn()===137,'check_is_read_only');
    $payments['9001']['provider_updated_at']++;
    $view=$helper->check($requests[1],1);check(!$view['eligible']&&$view['local_refresh_required'],'read_only_check_reports_newer_provider_version');
    check($before===$counts(),'stale_check_does_not_persist_provider_evidence');
    $result=$helper->apply($requests[1],1);
    check((int)$result['compensation']['quantity']===100&&(int)$result['compensation']['balance_before']===137&&(int)$result['compensation']['balance_after']===237,'bonus_adds_to_current_balance');
    check((int)$db->query('SELECT quantity FROM myaac_payment_orders WHERE id=1')->fetchColumn()===100&&(int)$db->query('SELECT quantity FROM myaac_payment_deliveries WHERE order_id=1')->fetchColumn()===100,'original_contract_and_delivery_unchanged');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaign_order_snapshots')->fetchColumn()===0&&(int)$db->query('SELECT COUNT(*) FROM myaac_payment_rights')->fetchColumn()===0,'no_retroactive_campaign_or_rights');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_compensation_outbox')->fetchColumn()===1,'one_online_refresh_event');
    // A committed action is final even if a later provider update is a refund.
    $payments['9001']['status']='refunded';$payments['9001']['refunded_cents']=1000;$payments['9001']['provider_updated_at']++;
    $completedCheck=$helper->check($requests[1],1);check(!$completedCheck['eligible']&&$completedCheck['already_compensated']&&$completedCheck['current_provider_status']==='refunded','check_displays_existing_compensation_after_later_refund');
    $withoutProvider=new CampaignBonusCompensation($db,$options,static fn()=>throw new RuntimeException('replay_must_not_call_provider'));
    for($repeat=0;$repeat<200;$repeat++)check($withoutProvider->apply($requests[1],1)===$result,'repeat_returns_original_compensation');
    denied(fn()=>$withoutProvider->apply(array_replace($requests[1],['bonus_quantity'=>101]),1),'bonus_request_conflict');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=2')->fetchColumn()===237,'replay_and_different_amount_do_not_grant_more');
    $lost=$connect($fixtureDsn,true);$lost->loseForAccount=3;
    try{(new CampaignBonusCompensation($lost,$options,$provider))->apply($requests[2],1);throw new LogicException('expected_lost_ack');}catch(RuntimeException $error){check($error->getMessage()==='synthetic_bonus_commit_ack_lost','lost_ack_after_compensation_commit');}
    unset($lost);$db=$connect($fixtureDsn);$helper=new CampaignBonusCompensation($db,$options,$provider);
    $recovered=$helper->apply($requests[2],1);check((int)$recovered['compensation']['balance_after']===200,'lost_ack_recovered_receipt');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_compensations WHERE account_id=3')->fetchColumn()===1&&(int)$db->query('SELECT coins_transferable FROM accounts WHERE id=3')->fetchColumn()===200,'lost_ack_once_only');
    // A clean GET can be superseded by a persisted webhook before compensation locks.
    $raceCalls=0;$refunded=new CampaignBonusCompensation($db,$options,static function(string $external)use(&$raceCalls,$payments,$connect,$fixtureDsn,$options):array{
        $clean=$payments[$external];++$raceCalls;
        if($raceCalls===2){$current=$clean;$current['status']='refunded';$current['refunded_cents']=1000;$current['provider_updated_at']+=1000;(new PaymentService($connect($fixtureDsn),$options))->applyVerifiedPayment($current);}
        return $clean;
    });
    try{$refunded->apply($requests[3],1);throw new LogicException('expected_refund_guard');}catch(DomainException $error){check(in_array($error->getMessage(),['bonus_original_contract_mismatch','bonus_payment_not_clean','bonus_provider_version_changed'],true),'newer_refund_blocks_bonus');}
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=4')->fetchColumn()===100&&(int)$db->query('SELECT COUNT(*) FROM myaac_payment_compensations WHERE account_id=4')->fetchColumn()===0,'refund_race_grants_nothing');
    $caseId=(int)$db->query("SELECT id FROM myaac_payment_review_cases WHERE payment_id=3 AND reason='manual_campaign_bonus'")->fetchColumn();
    check($db->query('SELECT state FROM myaac_payment_review_cases WHERE id='.$caseId)->fetchColumn()==='open','guard_failure_keeps_case_open');
    check((int)$db->query("SELECT COUNT(*) FROM myaac_payment_audit WHERE case_id=$caseId AND event_type IN ('review_decided','manual_bonus_verified','compensation_delivered')")->fetchColumn()===0,'guard_failure_rolls_back_decision_and_financial_audit');
    // A server-side guard rejection reverses the entire ordinary resolution too.
    $db->exec("INSERT INTO myaac_payment_review_cases(environment,order_id,payment_id,reason,evidence_json,case_key,created_at,updated_at) VALUES('test',4,4,'synthetic_guard','{}','synthetic-guard-case',$now,$now)");$guardCase=(int)$db->lastInsertId();$before=$counts();
    $guarded=new EntitlementService($db,$options+['refresh_payment'=>static function(string $external):void{},'compensation_guard'=>static fn()=>throw new DomainException('synthetic_guard_reject')]);
    denied(fn()=>$guarded->resolveCase($guardCase,'compensate',['evidence'=>'Synthetic evidence','account_id'=>5,'product_type'=>'coins','quantity'=>100],1,'Synthetic guard check','synthetic-bonus-guard-action-0001'),'synthetic_guard_reject');
    $after=$counts();unset($before['myaac_payment_attempts'],$after['myaac_payment_attempts']);
    check($before===$after&&(int)$db->query('SELECT coins_transferable FROM accounts WHERE id=5')->fetchColumn()===100,'guard_rolls_back_case_audit_balance_ledger_outbox');
    // Identical operators race through independent PDO connections and one case identity.
    if(!function_exists('pcntl_fork'))throw new RuntimeException('pcntl_required_for_bonus_race');
    $raceDir='/tmp/crystal-payments-test/'.$name.'-bonus-race';if(!mkdir($raceDir,0700))throw new RuntimeException('race_directory_failed');$children=[];
    for($index=0;$index<2;$index++){
        $pid=pcntl_fork();if($pid===-1)throw new RuntimeException('fork_failed');
        if($pid===0){try{
            $child=$connect($fixtureDsn);$attempt=0;
            $fetch=static function(string $external)use(&$attempt,$index,$raceDir,$payments):array{if(++$attempt===1){file_put_contents($raceDir.'/ready-'.$index,'ready');$deadline=microtime(true)+10;while(!is_file($raceDir.'/release')){if(microtime(true)>$deadline)throw new RuntimeException('bonus_race_timeout');usleep(10000);}}return $payments[$external];};
            $receipt=(new CampaignBonusCompensation($child,$options,$fetch))->apply($requests[5],1);file_put_contents($raceDir.'/result-'.$index,json_encode($receipt,JSON_THROW_ON_ERROR));exit(0);
        }catch(Throwable $error){fwrite(STDERR,'synthetic_bonus_race_failed:'.($error instanceof DomainException?$error->getMessage():'infrastructure_failure')."\n");exit(1);}}
        $children[]=$pid;
    }
    $ready=false;$deadline=microtime(true)+10;
    try{while(microtime(true)<$deadline){if(is_file($raceDir.'/ready-0')&&is_file($raceDir.'/ready-1')){$ready=true;break;}usleep(10000);}}
    finally{file_put_contents($raceDir.'/release','release');$outcomes=[];foreach($children as$pid){pcntl_waitpid($pid,$status);$outcomes[]=pcntl_wifexited($status)&&pcntl_wexitstatus($status)===0;}}
    check($ready,'both_bonus_operators_verified_provider');foreach($outcomes as$ok)check($ok,'bonus_race_process_completed');
    $db=$connect($fixtureDsn);$a=json_decode(file_get_contents($raceDir.'/result-0'),true,512,JSON_THROW_ON_ERROR);$b=json_decode(file_get_contents($raceDir.'/result-1'),true,512,JSON_THROW_ON_ERROR);
    check($a===$b,'concurrent_bonus_returns_same_receipt');
    check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=6')->fetchColumn()===200&&(int)$db->query('SELECT COUNT(*) FROM myaac_payment_compensations WHERE account_id=6')->fetchColumn()===1,'concurrent_bonus_exactly_once');
    check((int)$db->query("SELECT COUNT(*) FROM myaac_payment_review_cases WHERE payment_id=5 AND reason='manual_campaign_bonus'")->fetchColumn()===1,'one_case_per_payment_reason');
    echo "PASS: $checks campaign bonus checks: read-only check, verified provider, additive audited correction, 200 replays, lost acknowledgement, guard/refund rollback and concurrency.\n";
}finally{
    if(is_string($raceDir)&&is_dir($raceDir)){foreach(glob($raceDir.'/*')?:[]as$file)unlink($file);rmdir($raceDir);}
    $cleanup=$connect($dsn);$cleanup->exec('DROP DATABASE `'.$name.'`');
}
