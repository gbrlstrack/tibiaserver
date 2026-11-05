<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{AccountWriter,Catalog,CampaignMath,CampaignSchema,CampaignService};
$checks=0;
function check(bool $ok,string $message): void {global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function rejects(callable $fn,string $code): void {try{$fn();}catch(DomainException|LogicException $error){check($error->getMessage()===$code,'unexpected_'.$error->getMessage().'_expected_'.$code);return;}throw new RuntimeException('expected_'.$code);}
check(CampaignMath::quantity(1000,150,'coins')===['original_quantity'=>1000,'multiplier'=>150,'bonus_quantity'=>500,'total_quantity'=>1500],'math_exact');
check(CampaignMath::quantity(30,150,'vip')['total_quantity']===30,'vip_not_multiplied');
check(CampaignMath::quantity(30,150,'vip')['multiplier']===100,'vip_factor');
foreach([99,1001,0,-1] as $bad)rejects(fn()=>CampaignMath::quantity(100,$bad,'coins'),'invalid_multiplier');
rejects(fn()=>CampaignMath::quantity(1,150,'coins'),'fractional_coins');
rejects(fn()=>CampaignMath::quantity(AccountWriter::UINT32_MAX,1000,'coins'),'coin_limit');
check(CampaignMath::quantity(AccountWriter::UINT32_MAX,100,'coins')['total_quantity']===AccountWriter::UINT32_MAX,'uint32_exact');
foreach(Catalog::all() as $p) check(CampaignMath::quantity($p['quantity'],150,$p['product_type'])['total_quantity']>= $p['quantity'],'catalog_preview');
check(CampaignMath::effective('enabled',100,200,99)==='scheduled','before_start');
check(CampaignMath::effective('enabled',100,200,100)==='active','start_inclusive');
check(CampaignMath::effective('enabled',100,200,199)==='active','before_end');
check(CampaignMath::effective('enabled',100,200,200)==='expired','end_exclusive');
check(CampaignMath::effective('enabled',100,null,999999)==='active','open_end');
check(CampaignMath::effective('paused',100,200,150)==='paused','paused');
check(CampaignMath::effective('paused',100,200,200)==='expired','paused_expired');
check(CampaignMath::effective('closed',100,null,150)==='closed','closed');
check(CampaignMath::overlaps(100,null,200,null),'infinite_overlap');
check(!CampaignMath::overlaps(100,200,200,300),'touching_intervals');
check(!CampaignMath::overlaps(200,300,100,200),'touching_reverse');
check(CampaignMath::overlaps(100,201,200,300),'one_second_overlap');
if(($argv[1]??'')==='--pure'){echo "PASS: $checks pure campaign checks.\n";exit;}

$configPath=$argv[1]??'/tmp/crystal-payments-test/config.php';
if(!str_starts_with(realpath($configPath)?:'','/tmp/crystal-payments-test/')) throw new RuntimeException('synthetic_configuration_required');
$config=require $configPath;$dsn=$config['db_dsn']??'';
if(!str_starts_with($dsn,'mysql:'))throw new RuntimeException('synthetic_database_required');
$seen=[];
foreach(explode(';',substr($dsn,6)) as $part){if($part==='')continue;$pair=explode('=',$part,2);if(count($pair)!==2||isset($seen[$pair[0]])||!in_array($pair[0],['unix_socket','dbname','charset'],true))throw new RuntimeException('synthetic_database_required');$seen[$pair[0]]=$pair[1];}
if(($seen['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock'||($seen['dbname']??'')!=='payments_test')throw new RuntimeException('synthetic_database_required');
$db=new PDO($dsn,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$name='payments_campaign_engine_'.bin2hex(random_bytes(5));
$db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`');
try {
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name) VALUES(1,'synthetic-strack'),(2,'synthetic-player');");
    foreach(['001','002'] as $version){$sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$version.'.sql'));foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$db->exec($statement);}
    CampaignSchema::apply($db);
    $now=(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    $db->exec("INSERT INTO myaac_payment_launches(id,public_id,name,environment,created_at,updated_at) VALUES(1,'synthetic-launch','Synthetic launch','test',$now,$now),(2,'production-launch','Production fixture','production',$now,$now)");
    $options=['environment'=>'test','campaigns_enabled'=>true,'campaign_admin_account_id'=>1];
    $s=new CampaignService($db,$options);
    $off=new CampaignService($db,array_replace($options,['campaigns_enabled'=>false]));
    $production=new CampaignService($db,array_replace($options,['environment'=>'production']));
    $sequence=0;
    $key=static function()use(&$sequence):string{return 'campaign-action-'.str_pad((string)++$sequence,16,'0',STR_PAD_LEFT);};
    $input=['public_id'=>'beta-synthetic','name'=>'Synthetic Beta','environment'=>'test','starts_at'=>$now-60,'ends_at'=>null,'timezone'=>'UTC','multiplier'=>150,'restitution_enabled'=>true,'launch_id'=>1,'products'=>['coins_100','vip_30']];
    rejects(fn()=>$s->list(2),'campaign_admin_forbidden');
    rejects(fn()=>(new CampaignService($db,['campaigns_enabled'=>true]))->get(1,1),'campaign_admin_forbidden');
    rejects(fn()=>new CampaignService($db,array_replace($options,['campaigns_enabled'=>'true'])),'invalid_configuration');
    check(count($s->listLaunches(1))===1,'launch_environment');
    $normal=$s->offer('coins_100');check($normal['total_quantity']===100&&!$normal['restitution_enabled'],'normal_offer');
    $action=$key();$draft=$s->save(null,$input,1,'Synthetic draft',$action,null);
    check($draft['state']==='draft'&&$draft['effective_state']==='draft','draft_state');
    check($s->save(null,$input,1,'Synthetic draft',$action,null)===$draft,'save_action_replay');
    rejects(fn()=>$s->save(null,array_replace($input,['name'=>'Different']),1,'Synthetic draft',$action,null),'action_conflict');
    check(count($draft['preview'])===2,'preview_products');
    rejects(fn()=>$s->save(null,array_replace($input,['public_id'=>'bad','multiplier'=>1.5]),1,'Bad multiplier',$key(),null),'invalid_multiplier');
    rejects(fn()=>$s->save(null,array_replace($input,['public_id'=>'bad','timezone'=>'Invalid/Zone']),1,'Bad timezone',$key(),null),'invalid_timezone');
    rejects(fn()=>$s->save(null,array_replace($input,['public_id'=>'bad','ends_at'=>$now-60]),1,'Bad period',$key(),null),'invalid_period');
    rejects(fn()=>$s->save(null,array_replace($input,['public_id'=>'bad','launch_id'=>2]),1,'Cross environment',$key(),null),'invalid_campaign');
    $on=$s->transition($draft['id'],'enable',1,'Synthetic enable',$key(),$draft['current_revision']);
    check($on['effective_state']==='active','enable_active');
    $offer=$s->offer('coins_100');check($offer['total_quantity']===150&&$offer['original_quantity']===100&&$offer['bonus_quantity']===50&&$offer['amount_cents']===1000,'promotional_offer');
    check($s->offer('vip_30')['total_quantity']===30&&$s->offer('vip_30')['restitution_enabled'],'vip_terms');
    check($production->offer('coins_100')['total_quantity']===100,'production_separated');
    check($off->offer('coins_100')['total_quantity']===100,'feature_off_normal');
    check(count($s->offers())===12,'catalog_complete');
    rejects(fn()=>$s->selectForOrder('coins_100',$offer['offer_revision']),'transaction_required');
    AccountWriter::transaction($db,function()use($s,$normal,$offer){
        rejects(fn()=>$s->selectForOrder('coins_100',null),'offer_revision_required');
        rejects(fn()=>$s->selectForOrder('coins_100',$normal['offer_revision']),'offer_outdated');
        $selected=$s->selectForOrder('coins_100',$offer['offer_revision']);
        check($selected['approval_deadline']===$selected['created_at']+86400,'approval_deadline');
    });
    $overlap=$s->save(null,array_replace($input,['public_id'=>'overlap']),1,'Overlap draft',$key(),null);
    rejects(fn()=>$s->transition($overlap['id'],'enable',1,'Overlap enable',$key(),$overlap['current_revision']),'campaign_overlap');
    $paused=$s->transition($on['id'],'pause',1,'Synthetic pause',$key(),$on['current_revision']);
    check($s->offer('coins_100')['total_quantity']===100,'pause_normal');
    rejects(fn()=>$s->transition($overlap['id'],'enable',1,'Paused reserves',$key(),$overlap['current_revision']),'campaign_overlap');
    $resumed=$s->transition($on['id'],'resume',1,'Synthetic resume',$key(),$paused['current_revision']);
    check($s->offer('coins_100')['total_quantity']===150,'resume_offer');
    // Snapshot is a real immutable sale contract, never reconstructed on edits.
    $offer=$s->offer('coins_100');
    $db->exec("INSERT INTO myaac_payment_orders(id,public_id,account_id,environment,product_id,product_type,quantity,amount_cents,idempotency_key,created_at,expires_at,updated_at) VALUES(1,REPEAT('a',32),2,'test','coins_100','coins',150,1000,'synthetic-engine-order',$now,".($now+86400).",$now)");
    $q=$db->prepare('INSERT INTO myaac_payment_campaign_order_snapshots(order_id,campaign_id,campaign_revision,campaign_name,offer_revision,original_quantity,multiplier,bonus_quantity,total_quantity,restitution_enabled,launch_id,approval_deadline,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $q->execute([1,$resumed['id'],$resumed['current_revision'],$resumed['name'],$offer['offer_revision'],100,150,50,150,1,1,$now+86400,$now]);
    rejects(fn()=>$s->save($resumed['id'],array_replace($input,['restitution_enabled'=>false,'launch_id'=>null]),1,'Cannot change contract',$key(),$resumed['current_revision']),'campaign_contract_locked');
    $changed=$s->save($resumed['id'],array_replace($input,['multiplier'=>200]),1,'Future double coins',$key(),$resumed['current_revision']);
    check($changed['order_count']===1&&$s->offer('coins_100')['total_quantity']===200,'future_revision');
    check((int)$db->query('SELECT total_quantity FROM myaac_payment_campaign_order_snapshots WHERE order_id=1')->fetchColumn()===150,'old_snapshot_preserved');
    rejects(fn()=>$s->save($changed['id'],$input,1,'Stale revision',$key(),$resumed['current_revision']),'campaign_revision_conflict');
    $closeKey=$key();$closed=$s->transition($changed['id'],'close',1,'Synthetic close',$closeKey,$changed['current_revision']);
    check($s->transition($changed['id'],'close',1,'Synthetic close',$closeKey,$changed['current_revision'])===$closed,'close_replay');
    rejects(fn()=>$s->transition($closed['id'],'resume',1,'Cannot reopen',$key(),$closed['current_revision']),'campaign_closed');
    check($s->offer('coins_100')['total_quantity']===100,'closed_normal');
    check(count($s->history($closed['id'],1))===6,'revision_history');
    $freed=$s->transition($overlap['id'],'enable',1,'Closed releases reservation',$key(),$overlap['current_revision']);
    check($freed['state']==='enabled','closed_releases');
    $s->transition($freed['id'],'close',1,'Cleanup overlap',$key(),$freed['current_revision']);
    // Scheduled/time-bound selection uses database time, independently of cron.
    $future=$s->save(null,array_replace($input,['public_id'=>'future','starts_at'=>$now+3600,'ends_at'=>$now+7200]),1,'Future draft',$key(),null);
    $future=$s->transition($future['id'],'enable',1,'Future schedule',$key(),$future['current_revision']);
    check($future['effective_state']==='scheduled'&&$s->offer('coins_100')['total_quantity']===100,'scheduled_normal');
    $s->transition($future['id'],'close',1,'Cleanup future',$key(),$future['current_revision']);
    $past=$s->save(null,array_replace($input,['public_id'=>'past','starts_at'=>$now-7200,'ends_at'=>$now-3600]),1,'Past draft',$key(),null);
    rejects(fn()=>$s->transition($past['id'],'enable',1,'Cannot backdate',$key(),$past['current_revision']),'campaign_expired');
    // Independent connections contend on the environment row, rather than a mock.
    if(!function_exists('pcntl_fork')) throw new RuntimeException('pcntl_required_for_campaign_race');
    $raceA=$s->save(null,array_replace($input,['public_id'=>'race-a','products'=>['coins_300']]),1,'Race draft A',$key(),null);
    $raceB=$s->save(null,array_replace($input,['public_id'=>'race-b','products'=>['coins_300']]),1,'Race draft B',$key(),null);
    $raceKeys=[$key(),$key()];$children=[];
    foreach([$raceA,$raceB] as $index=>$candidate) {
        $pid=pcntl_fork();
        if($pid===-1)throw new RuntimeException('fork_failed');
        if($pid===0) {
            try {
                $childDb=new PDO('mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname='.$name,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
                (new CampaignService($childDb,$options))->transition($candidate['id'],'enable',1,'Race enable',$raceKeys[$index],$candidate['current_revision']);
                exit(0);
            } catch(DomainException $error) {exit($error->getMessage()==='campaign_overlap'?3:2);}
            catch(Throwable $error) {fwrite(STDERR,'campaign_race_failed\n');exit(2);}
        }
        $children[]=$pid;
    }
    $statuses=[];
    foreach($children as $pid) {pcntl_waitpid($pid,$status);$statuses[]=pcntl_wifexited($status)?pcntl_wexitstatus($status):2;}
    // Forked copies must not reuse the parent's inherited PDO socket.
    $db=new PDO('mysql:unix_socket=/tmp/crystal-payments-test/mysql.sock;dbname='.$name,$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $s=new CampaignService($db,$options);$off=new CampaignService($db,array_replace($options,['campaigns_enabled'=>false]));
    sort($statuses);check($statuses===[0,3],'concurrent_activations_exactly_one');
    check(count(array_filter($s->list(1),fn($row)=>in_array($row['public_id'],['race-a','race-b'],true)&&$row['state']==='enabled'))===1,'concurrent_no_ambiguity');
    $new=$off->save(null,array_replace($input,['public_id'=>'disabled-preparation']),1,'Prepare while feature disabled',$key(),null);
    check($new['state']==='draft','disabled_admin_prepares');
    check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_actions')->fetchColumn()===(int)$db->query('SELECT COUNT(*) FROM myaac_payment_audit')->fetchColumn(),'audit_every_mutation');
    check($s->get(999999,1)===null,'unknown_get');
    echo "PASS: $checks campaign checks: exact quantities, periods, authorization, previews, revisions, overlap, idempotency, stale offers, snapshots and lifecycle.\n";
} finally {$db->exec('USE payments_test');$db->exec('DROP DATABASE `'.$name.'`');}
