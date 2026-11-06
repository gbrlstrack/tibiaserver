<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignAdminController,CampaignSchema};
$path = $argv[1] ?? '/tmp/crystal-payments-test/config.php';
if (!str_starts_with(realpath($path) ?: '', '/tmp/crystal-payments-test/')) throw new RuntimeException('synthetic_configuration_required');
$config = require $path;
$parts = [];
if (!str_starts_with($config['db_dsn'] ?? '', 'mysql:')) throw new RuntimeException('synthetic_database_required');
foreach (explode(';',substr($config['db_dsn'],6)) as $part) {
    if ($part === '') continue;
    $pair = explode('=',$part,2);
    if (count($pair)!==2 || isset($parts[$pair[0]]) || !in_array($pair[0],['unix_socket','dbname','charset'],true)) throw new RuntimeException('synthetic_database_required');
    $parts[$pair[0]]=$pair[1];
}
if (($parts['unix_socket']??'')!=='/tmp/crystal-payments-test/mysql.sock' || ($parts['dbname']??'')!=='payments_test') throw new RuntimeException('synthetic_database_required');
$db = new PDO($config['db_dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='payments_campaign_admin_'.bin2hex(random_bytes(5));
$db->exec('CREATE DATABASE `'.$database.'`; USE `'.$database.'`');
$checks=0;
$check=static function(bool $ok,string $name) use (&$checks): void { if (!$ok) throw new RuntimeException($name); ++$checks; };
try {
    $db->exec("CREATE TABLE accounts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(32),coins INT UNSIGNED DEFAULT 0,coins_transferable INT UNSIGNED DEFAULT 0,tournament_coins INT UNSIGNED DEFAULT 0,premdays INT DEFAULT 0,lastday INT UNSIGNED DEFAULT 0,premdays_purchased INT DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE coins_transactions(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,account_id INT UNSIGNED,type TINYINT UNSIGNED,coin_type TINYINT UNSIGNED,amount INT UNSIGNED,description VARCHAR(3500),timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(account_id) REFERENCES accounts(id)) ENGINE=InnoDB;
INSERT INTO accounts(id,name) VALUES(1,'synthetic-strack'),(2,'synthetic-player');");
    foreach (['001','002'] as $version) {
        $sql=preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/schema/'.$version.'.sql'));
        foreach (explode(';',$sql) as $statement) if (trim($statement)!=='') $db->exec($statement);
    }
    CampaignSchema::apply($db);
    $now=(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    $db->exec("INSERT INTO myaac_payment_launches(id,public_id,name,environment,created_at,updated_at) VALUES(1,'synthetic','Synthetic launch','test',$now,$now)");
    $controller=new CampaignAdminController($db,['environment'=>'test','campaigns_enabled'=>true,'campaign_admin_account_id'=>1]);
    $session=[];
    $view=$controller->handle('GET',[],1,$session);
    $check($view['available'] && count($view['launches'])===1,'authorized read');
    $post=['action'=>'save','csrf'=>$view['csrf'],'action_key'=>hash('sha256','save'),'id'=>'','expected_revision'=>'','public_id'=>'synthetic-beta','name'=>'Synthetic beta','environment'=>'production',
        'timezone'=>'UTC','starts_at'=>(new DateTimeImmutable('@'.($now-120)))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d\TH:i'),'ends_at'=>'','multiplier'=>'1,50','restitution_enabled'=>'1','launch_id'=>'1','products'=>['coins_100','vip_30'],'reason'=>'Synthetic test'];
    $denied=$controller->handle('POST',$post,2,$session);
    $check(!$denied['available'] && (int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaigns')->fetchColumn()===0,'foreign actor no mutation');
    $bad=$controller->handle('POST',array_replace($post,['csrf'=>'forged']),1,$session);
    $check($bad['error']!==null && (int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaigns')->fetchColumn()===0,'CSRF no mutation');
    $missingLaunch=$controller->handle('POST',array_replace($post,['launch_id'=>'']),1,$session);
    $check($missingLaunch['available'] && str_contains($missingLaunch['error'],'selecione um lançamento') && $missingLaunch['form']['public_id']===$post['public_id'] && $missingLaunch['form']['multiplier']===$post['multiplier'] && $missingLaunch['form']['products']===$post['products'] && $missingLaunch['form']['reason']===$post['reason'] && (int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaigns')->fetchColumn()===0,'missing launch preserves form with no campaign write');
    $saved=$controller->handle('POST',$post,1,$session);
    $check($saved['success']!==null && $saved['campaign']['state']==='draft' && $saved['campaign']['environment']==='test','draft uses runtime environment');
    $check($saved['campaign']['multiplier']===150 && $saved['campaign']['ends_at']===null,'exact multiplier and open end');
    $check($saved['campaign']['timezone']==='America/Sao_Paulo' && $saved['campaign']['starts_at']===$now-120-($now%60) && $saved['form']['starts_at']===$post['starts_at'],'Brasilia fixed server-side despite submitted UTC; edit preserves instant');
    $repeat=$controller->handle('POST',$post,1,$session);
    $check($repeat['campaign']['id']===$saved['campaign']['id'] && (int)$db->query('SELECT COUNT(*) FROM myaac_payment_campaigns')->fetchColumn()===1,'repeat original save');
    $action=['action'=>'enable','csrf'=>$view['csrf'],'action_key'=>hash('sha256','enable'),'id'=>(string)$saved['campaign']['id'],'expected_revision'=>'1','reason'=>'Synthetic enable'];
    $bad=$controller->handle('POST',$action,1,$session);
    $check($bad['error']!==null && $db->query('SELECT state FROM myaac_payment_campaigns')->fetchColumn()==='draft','effect confirmation required');
    $action['confirm_effect']='1';
    $enabled=$controller->handle('POST',$action,1,$session);
    $check($enabled['success']!==null && $enabled['campaign']['effective_state']==='active','activate after preview');
    $repeat=$controller->handle('POST',$action,1,$session);
    $check($repeat['success']!==null && $repeat['campaign']['current_revision']===2,'lost response replay');
    $action=array_replace($action,['action'=>'pause','action_key'=>hash('sha256','pause'),'expected_revision'=>'2']);
    $paused=$controller->handle('POST',$action,1,$session);
    $check($paused['campaign']['state']==='paused','pause');
    $action=array_replace($action,['action'=>'resume','action_key'=>hash('sha256','resume'),'expected_revision'=>'3']);
    $resumed=$controller->handle('POST',$action,1,$session);
    $check($resumed['campaign']['state']==='enabled','resume');
    $action=array_replace($action,['action'=>'close','action_key'=>hash('sha256','close'),'expected_revision'=>'4']);
    $closed=$controller->handle('POST',$action,1,$session);
    $check($closed['campaign']['state']==='closed' && count($closed['history'])===5,'close and history');
    $check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_orders')->fetchColumn()===0,'admin never creates charge');
    echo "Campaign admin integration checks: $checks passed in dedicated synthetic database.\n";
} finally {
    $db->exec('USE payments_test; DROP DATABASE `'.$database.'`');
}
