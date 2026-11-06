<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignAccessConfig,CampaignActivation,CampaignSchema,CampaignService,PaymentService};
$checks=0;
$check=static function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException($name);++$checks;};
$reject=static function(callable $work,string $code)use($check):void{try{$work();}catch(DomainException|LogicException $e){$check($e->getMessage()===$code,$code);return;}throw new RuntimeException('expected_'.$code);};
$root='/tmp/crystal-campaign-activation-'.bin2hex(random_bytes(6));mkdir($root,0700);$path=$root.'/payments.php';
$cleanup=static function(string $dir)use(&$cleanup):void{foreach(scandir($dir)?:[]as$name){if($name==='.'||$name==='..')continue;$file=$dir.'/'.$name;if(is_dir($file)&&!is_link($file))$cleanup($file);else unlink($file);}rmdir($dir);};
$save=static function(string $path,array $config):void{file_put_contents($path,"<?php return ".var_export($config,true).";\n");chmod($path,0600);};
try{
    $original=['environment'=>'test','campaign_admin_account_id'=>1,'campaigns_enabled'=>false,'sales_enabled'=>true,'access_token'=>'synthetic-private','nested'=>['keep'=>true]];
    $save($path,$original);chmod($path,0640);clearstatcache(true,$path);$hash=hash_file('sha256',$path);$inode=fileinode($path);$mode=fileperms($path)&0777;$called=false;
    $reject(fn()=>CampaignAccessConfig::enableCampaigns($path,2,$hash,fn()=>null),'campaign_admin_forbidden');
    $reject(fn()=>CampaignAccessConfig::enableCampaigns($path,1,str_repeat('0',64),fn()=>null),'configuration_changed');
    $result=CampaignAccessConfig::enableCampaigns($path,1,$hash,function(array $config,callable $publish)use($check,$original,&$called):array{$check($config===$original,'callback receives original config under one lock');$called=true;$publish();return ['reviewed'=>true];});
    $updated=require $path;$expected=$original;$expected['campaigns_enabled']=true;
    $check($called&&$updated===$expected,'only campaign flag changed');
    clearstatcache(true,$path);$check(fileinode($path)===$inode&&(fileperms($path)&0777)===$mode,'config inode and permissions preserved');
    $check(is_file($result['backup'])&&(fileperms($result['backup'])&0777)===0600&&hash_file('sha256',$result['backup'])===$hash,'private exact source backup');
    $repeat=CampaignAccessConfig::enableCampaigns($path,1,hash_file('sha256',$path),function(array $config,callable $publish):array{$publish();return ['reviewed'=>true];});
    $check(!$repeat['changed']&&$repeat['backup']===null,'enabled config retry is no-op');
    $save($path,$original);$hash=hash_file('sha256',$path);
    try{CampaignAccessConfig::enableCampaigns($path,1,$hash,function(array $config,callable $publish):array{$publish();throw new RuntimeException('synthetic_commit_failure');});throw new LogicException('fault not triggered');}
    catch(RuntimeException $e){$check($e->getMessage()==='synthetic_commit_failure','post-publication failure surfaced');}
    $check(hash_file('sha256',$path)===$hash&&(require $path)===$original,'failure after publishing restores exact original configuration');
    $reject(fn()=>CampaignAccessConfig::enableCampaigns($path,1,$hash,fn()=>[]),'configuration_not_published');
}finally{$cleanup($root);}
if(($argv[1]??'')==='--pure'){echo "PASS: $checks pure campaign activation configuration checks.\n";exit;}
$configPath=$argv[1]??'/tmp/crystal-payments-test/config.php';
if(!str_starts_with(realpath($configPath)?:'','/tmp/crystal-payments-test/'))throw new RuntimeException('synthetic_configuration_required');
$source=require $configPath;$dsn=$source['db_dsn']??'';$parts=[];
if(!str_starts_with($dsn,'mysql:'))throw new RuntimeException('synthetic_database_required');
foreach(explode(';',substr($dsn,6))as$part){if($part==='')continue;$p=explode('=',$part,2);if(count($p)!==2||isset($parts[$p[0]])||!in_array($p[0],['unix_socket','dbname','charset'],true))throw new RuntimeException('synthetic_database_required');$parts[$p[0]]=$p[1];}
if(($parts['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock'||($parts['dbname']??'')!=='payments_test')throw new RuntimeException('synthetic_database_required');
$db=new PDO($dsn,$source['db_user'],$source['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$name='payments_activation_'.bin2hex(random_bytes(5));$db->exec('CREATE DATABASE `'.$name.'`; USE `'.$name.'`');
$root='/tmp/crystal-campaign-activation-'.bin2hex(random_bytes(6));mkdir($root,0700);$path=$root.'/payments.php';
try{
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name) VALUES(1,'synthetic-strack'),(2,'synthetic-buyer');");
    foreach(['001','002']as$v){$sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$v.'.sql'));foreach(explode(';',$sql)as$statement)if(trim($statement)!=='')$db->exec($statement);}
    CampaignSchema::apply($db);
    $config=array_replace($source,['environment'=>'test','campaign_admin_account_id'=>1,'campaigns_enabled'=>false,'sales_enabled'=>true,'receiver_id'=>'synthetic-receiver','db_dsn'=>str_replace('dbname=payments_test','dbname='.$name,$dsn)]);$save($path,$config);
    $service=new CampaignService($db,$config);$now=(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    $input=['public_id'=>'beta-2026','name'=>'Synthetic beta','environment'=>'test','starts_at'=>$now-600,'ends_at'=>null,'timezone'=>'America/Sao_Paulo','multiplier'=>200,'restitution_enabled'=>false,'launch_id'=>null,'products'=>['coins_100','vip_30']];
    $campaign=$service->save(null,$input,1,'Synthetic setup','synthetic-activation-create',null);
    $campaign=$service->transition($campaign['id'],'enable',1,'Synthetic enable','synthetic-activation-enable',1);
    $activation=new CampaignActivation($db,$config);$before=(int)$db->query('SELECT COUNT(*) FROM myaac_payment_audit')->fetchColumn();$hash=hash_file('sha256',$path);
    $report=$activation->check();
    $check($report['ready_to_apply']&&!$report['active']&&!$report['database_ready']&&count($report['packages'])===12,'readonly preflight reports all catalog packages');
    $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_audit')->fetchColumn()===$before&&(int)$db->query('SELECT COUNT(*) FROM myaac_payment_launches')->fetchColumn()===0&&hash_file('sha256',$path)===$hash,'check performs no writes');
    $selected=array_values(array_filter($report['packages'],fn(array$p):bool=>$p['selected']));
    $check(count($selected)===2&&$selected[0]['total_quantity']===200,'selection preserved and coins double');
    $vip=array_values(array_filter($report['packages'],fn(array$p):bool=>$p['product_id']==='vip_30'))[0];$check($vip['selected']&&$vip['total_quantity']===30&&$vip['bonus_quantity']===0,'VIP never multiplied');
    $reject(fn()=>$activation->apply($path,$hash,1),'campaign_revision_conflict');
    $other=$service->save(null,array_replace($input,['public_id'=>'other-campaign','products'=>['coins_300']]),1,'Synthetic other','synthetic-other-create',null);
    $other=$service->transition($other['id'],'enable',1,'Synthetic other','synthetic-other-enable',1);
    $check(in_array('other_reserved_campaigns',$activation->check()['blockers'],true),'global flag detects other enabled campaign');
    $reject(fn()=>$activation->apply($path,$hash,2),'other_reserved_campaigns');
    $service->transition($other['id'],'close',1,'Synthetic close other','synthetic-other-close',2);
    $faulty=new CampaignActivation($db,$config+['before_activation_publish'=>static function():void{throw new RuntimeException('synthetic_publication_failure');}]);
    try{$faulty->apply($path,$hash,2);throw new LogicException('publication fault not triggered');}catch(RuntimeException$e){$check($e->getMessage()==='synthetic_publication_failure','publication failure surfaced after DB preparation');}
    $check(hash_file('sha256',$path)===$hash&&(require $path)['campaigns_enabled']===false,'publication failure keeps global campaigns disabled');
    $prepared=$activation->check();$check($prepared['database_ready']&&(int)$db->query('SELECT COUNT(*) FROM myaac_payment_launches')->fetchColumn()===1,'prepared destination survives config failure without duplication');
    $applied=$activation->apply($path,$hash,2);$enabled=require $path;
    $check($applied['result']['active']&&$enabled['campaigns_enabled']===true&&$enabled['sales_enabled']===true,'retry applies reviewed configuration and preserves sales');
    $check($applied['backup']&&hash_file('sha256',$applied['backup'])===$hash,'activation has private prior config backup');
    $launch=$db->query('SELECT * FROM myaac_payment_launches')->fetch();$env=$db->query("SELECT * FROM myaac_payment_campaign_environments WHERE environment='test'")->fetch();
    $check($launch['public_id']==='lancamento-oficial'&&$launch['opened_at']===null&&$launch['reset_status']==='not_started'&&$env['phase']==='beta','destination registered without opening/reset/phase transition');
    $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_orders')->fetchColumn()===0&&(int)$db->query('SELECT SUM(coins_transferable) FROM accounts')->fetchColumn()===0,'activation creates no charge or credit');
    $active=new CampaignActivation($db,$enabled);$activeReport=$active->check();$check($activeReport['active']&&$activeReport['campaign']['products']===$campaign['products'],'final preflight confirms exact active selection');
    $offers=(new CampaignService($db,$enabled))->offers();$coin=array_values(array_filter($offers,fn(array$p):bool=>$p['product_id']==='coins_100'))[0];$unselected=array_values(array_filter($offers,fn(array$p):bool=>$p['product_id']==='coins_300'))[0];
    $check($coin['total_quantity']===200&&$coin['restitution_enabled']&&$coin['launch_id']===(int)$launch['id'],'actual selector supplies 2x plus restitution');
    $check($unselected['total_quantity']===300&&!$unselected['restitution_enabled'],'unselected catalog unchanged');
    $revision=$activeReport['campaign']['current_revision'];$again=$active->apply($path,hash_file('sha256',$path),$revision);
    $check(!$again['changed']&&(int)$db->query('SELECT COUNT(*) FROM myaac_payment_launches')->fetchColumn()===1&&$active->check()['campaign']['current_revision']===$revision,'successful activation replay does not revise or duplicate destination');
    // Reuse an operator-created destination by stable ID; never rename or replace it.
    $reuseConfig=$enabled;$reuseConfig['campaigns_enabled']=false;$save($path,$reuseConfig);
    $reuseService=new CampaignService($db,$reuseConfig);
    $withoutPromise=$reuseService->save($campaign['id'],$input,1,'Synthetic existing-destination preparation','synthetic-reuse-prepare',$revision);
    $q=$db->prepare('UPDATE myaac_payment_launches SET public_id=?,name=? WHERE id=?');
    $q->execute(['existing-beta-destination','Synthetic existing official destination',$launch['id']]);
    $defaultDestination=new CampaignActivation($db,$reuseConfig);
    $check(in_array('other_launch_configured',$defaultDestination->check()['blockers'],true),'unselected existing identity remains blocked');
    $reuse=new CampaignActivation($db,$reuseConfig,(int)$launch['id']);$reuseReport=$reuse->check();
    $check($reuseReport['ready_to_apply']&&!$reuseReport['database_ready']&&$reuseReport['proposed']['launch_public_id']==='existing-beta-destination','explicit configured destination is eligible without renaming');
    $reused=$reuse->apply($path,hash_file('sha256',$path),$withoutPromise['current_revision']);
    $existing=$db->query('SELECT * FROM myaac_payment_launches')->fetch();$afterReuse=require $path;
    $check($reused['result']['active']&&(int)$reused['result']['launch_id']===(int)$launch['id']&&(int)$db->query('SELECT COUNT(*) FROM myaac_payment_launches')->fetchColumn()===1&&$existing['public_id']==='existing-beta-destination'&&$existing['name']==='Synthetic existing official destination','activation preserves existing destination identity and count');
    $reusedOffer=(new CampaignService($db,$afterReuse))->offer('coins_100');
    $check($reusedOffer['total_quantity']===200&&$reusedOffer['restitution_enabled']&&$reusedOffer['launch_id']===(int)$launch['id'],'reused destination receives future contractual rights');
    $missing=new CampaignActivation($db,$afterReuse,(int)$launch['id']+999);
    $check(in_array('selected_launch_missing',$missing->check()['blockers'],true),'missing explicit destination is blocked instead of created');
    $reject(fn()=>$missing->apply($path,hash_file('sha256',$path),(new CampaignActivation($db,$afterReuse,(int)$launch['id']))->check()['campaign']['current_revision']),'selected_launch_missing');
    // A separate environment in the same synthetic database tests immutable promises.
    $production=array_replace($config,['environment'=>'production']);$prodPath=$root.'/production-fixture.php';$save($prodPath,$production);$prod=new CampaignService($db,$production);
    $p=$prod->save(null,array_replace($input,['environment'=>'production']),1,'Synthetic locked setup','synthetic-prod-create',null);$prod->transition($p['id'],'enable',1,'Synthetic locked enable','synthetic-prod-enable',1);
    $pays=new PaymentService($db,array_replace($production,['campaigns_enabled'=>true]));
    $offer=(new CampaignService($db,array_replace($production,['campaigns_enabled'=>true])))->offer('coins_100');$pays->createOrder(2,'coins_100','synthetic-existing-order',$offer['offer_revision']);
    $locked=new CampaignActivation($db,$production);$check(in_array('campaign_contract_locked',$locked->check()['blockers'],true),'prior purchase prevents changing restitution promise');
    $reject(fn()=>$locked->apply($prodPath,hash_file('sha256',$prodPath),2),'campaign_contract_locked');
    echo "PASS: $checks campaign activation checks; synthetic database only.\n";
}finally{$db->exec('USE payments_test; DROP DATABASE `'.$name.'`');$cleanup($root);}
