<?php
declare(strict_types=1);
// Explicit operator workflow. --prepare creates a private backup/plan only.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{Runtime,CampaignArchive,CampaignAudit,AccountWriter,CampaignService};
$mode=$argv[1]??'';
if(!in_array($mode,['--prepare','--apply'],true)){
    fwrite(STDERR,"Uso: php payments/bin/install-campaign-panel.php --prepare|--apply\n--prepare: backup e plano, sem migrar. --apply: instala tabelas com campanhas desativadas.\n");exit(2);
}
if(!getenv('PAYMENT_CONFIG_FILE'))putenv('PAYMENT_CONFIG_FILE=/home/tibiaserver/payments.php');
function version(PDO $db):int{
    $exists=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='myaac_payment_schema'")->fetchColumn();
    return $exists?(int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn():0;
}
function counts(PDO $db):array{
    $rows=[];
    foreach(['accounts','myaac_payment_orders','myaac_provider_payments','myaac_payment_deliveries','myaac_payment_outbox']as $table){
        $q=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);
        $rows[$table]=$q->fetchColumn()?(int)$db->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn():0;
    }
    return $rows;
}
function privateDirectory(string $path):void{
    if(is_link($path))throw new RuntimeException('unsafe_install_path');
    if(!is_dir($path)&&!mkdir($path,0700))throw new RuntimeException('install_directory_failed');
    clearstatcache(true,$path);
    if((fileperms($path)&0777)!==0700||(function_exists('posix_geteuid')&&fileowner($path)!==posix_geteuid()))throw new RuntimeException('unsafe_install_path');
}
try{
    $path=realpath((string)getenv('PAYMENT_CONFIG_FILE'));if(!$path)throw new RuntimeException('configuration_missing');
    $hash=hash_file('sha256',$path);$options=Runtime::config();
    if(!is_string($hash)||!hash_equals($hash,hash_file('sha256',$path)))throw new RuntimeException('configuration_changed');
    if(($options['campaigns_enabled']??false)!==false)throw new RuntimeException('campaigns_must_remain_disabled');
    $actor=$options['campaign_admin_account_id']??null;if(!is_int($actor)||$actor<=0)throw new RuntimeException('administrator_not_configured');
    $db=Runtime::database($options);$q=$db->prepare('SELECT id FROM accounts WHERE id=?');$q->execute([$actor]);
    if(!$q->fetchColumn())throw new RuntimeException('administrator_not_found');
    foreach(['accounts','coins_transactions']as $table){$q=$db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);if($q->fetchColumn()!=='InnoDB')throw new RuntimeException('transactional_tables_required');}
    $engines=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND (LEFT(TABLE_NAME,14)='myaac_payment_' OR TABLE_NAME IN ('accounts','coins_transactions','myaac_provider_payments'))")->fetchAll(PDO::FETCH_COLUMN);
    foreach($engines as $engine)if($engine!=='InnoDB')throw new RuntimeException('transactional_tables_required');
    if($mode==='--apply'&&version($db)<2)throw new RuntimeException('pre_v2_requires_separate_migration_review');
    if(version($db)<2&&counts($db)['myaac_payment_orders']>0)throw new RuntimeException('legacy_order_environment_review_required');
    $database=(string)$db->query('SELECT DATABASE()')->fetchColumn();
    if(version($db)>4)throw new RuntimeException('newer_schema_not_supported');
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute(['campaign-panel-install-'.substr(hash('sha256',$database),0,32)]);
    if((int)$q->fetchColumn()!==1)throw new RuntimeException('installation_already_running');
    $identity=hash('sha256',$options['db_dsn']."\0".$options['environment']);
    $archiveOptions=array_replace($options,['archive_bootstrap_without_audit'=>true]);
    // Pin PDO's default TCP port in the isolated dump defaults file, without editing the real config.
    $dsnParts=[];foreach(explode(';',substr($options['db_dsn'],6))as $segment){$pair=explode('=',$segment,2);if(count($pair)===2)$dsnParts[$pair[0]]=$pair[1];}
    if(isset($dsnParts['host'])&&$dsnParts['host']!==''&&$dsnParts['host']!=='localhost'&&!isset($dsnParts['port'])&&!isset($dsnParts['unix_socket']))$archiveOptions['db_dsn']=rtrim($options['db_dsn'],';').';port=3306';
    $archive=new CampaignArchive($db,$archiveOptions);
    $root=$archive->status()['root'];$install=$root.'/panel-install';
    if($mode==='--prepare'){
        $backup=$archive->backup();privateDirectory($install);
        if(!hash_equals($hash,hash_file('sha256',$path)))throw new RuntimeException('configuration_changed');
        $daily=$backup['daily'];
        $plan=['format'=>1,'created_at'=>time(),'source_version'=>version($db),'target_version'=>4,'environment'=>$options['environment'],
            'database'=>$database,'connection_hash'=>$identity,'config_hash'=>$hash,'admin_account_id'=>$actor,'counts'=>counts($db),
            'backup_path'=>$daily['path'],'backup_file'=>$daily['path'].'/database.sql','backup_sha256'=>$daily['files'][0]['sha256'],'backup_bytes'=>$daily['files'][0]['bytes'],
            'audit_pending'=>(bool)$backup['audit_pending'],'campaigns_enabled'=>false,'reset'=>false];
        $receipt=$install.'/latest.json';if(is_link($receipt))throw new RuntimeException('unsafe_install_path');
        $temporary=$install.'/.plan-'.bin2hex(random_bytes(8));$old=umask(0077);
        try{$written=file_put_contents($temporary,json_encode($plan,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n",LOCK_EX);}finally{umask($old);}
        if(!$written||!chmod($temporary,0600)||!rename($temporary,$receipt))throw new RuntimeException('install_plan_failed');
        echo json_encode(['prepared'=>true,'schema_version'=>$plan['source_version'],'target_version'=>4,'admin_account_id'=>$actor,'backup'=>$daily['path'],
            'backup_sha256'=>$plan['backup_sha256'],'restore_status'=>'not_verified','plan'=>$receipt,'counts'=>$plan['counts'],
            'campaigns_enabled'=>false,'migration_applied'=>false,'reset'=>false],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
        exit;
    }
    // --apply never generates or silently replaces its pre-migration backup.
    privateDirectory($root);privateDirectory($install);$receipt=$install.'/latest.json';
    if(is_link($receipt)||!is_file($receipt)||(fileperms($receipt)&0777)!==0600)throw new RuntimeException('prepared_plan_required');
    $plan=json_decode((string)file_get_contents($receipt),true,32,JSON_THROW_ON_ERROR);
    if(($plan['format']??null)!==1||($plan['target_version']??null)!==4||($plan['connection_hash']??null)!==$identity||($plan['database']??null)!==$database||($plan['environment']??null)!==$options['environment']||($plan['admin_account_id']??null)!==$actor||($plan['config_hash']??null)!==$hash)throw new RuntimeException('prepared_plan_mismatch');
    if(!is_int($plan['created_at']??null)||time()<$plan['created_at']||time()-$plan['created_at']>3600)throw new RuntimeException('prepared_plan_expired');
    $archiveLock=$root.'/.archive.lock';
    if(is_link($archiveLock)||!is_file($archiveLock))throw new RuntimeException('archive_lock_missing');
    $archiveHandle=fopen($archiveLock,'r+');
    if(!$archiveHandle||!flock($archiveHandle,LOCK_EX|LOCK_NB))throw new RuntimeException('backup_is_running');
    $backup=$plan['backup_file']??'';$canonical=is_string($backup)?realpath($backup):false;
    if(!$canonical||$canonical!==$backup||!str_starts_with($canonical,$root.'/backups/daily/')||!is_file($backup)||(fileperms($backup)&0777)!==0600||filesize($backup)!==$plan['backup_bytes']||!hash_equals($plan['backup_sha256'],hash_file('sha256',$backup)))throw new RuntimeException('backup_validation_failed');
    $before=counts($db);$oldVersion=version($db);
    if($oldVersion<(int)$plan['source_version'])throw new RuntimeException('prepared_plan_mismatch');
    if(!hash_equals($hash,hash_file('sha256',$path)))throw new RuntimeException('configuration_changed');
    // Child DDL uses the connection already reviewed, even if the live config rotates meanwhile.
    $snapshot=$install.'/.migration-config-'.bin2hex(random_bytes(12)).'.php';
    $connection=array_intersect_key($options,array_flip(['db_dsn','db_user','db_password']));
    $old=umask(0077);
    try{$handle=fopen($snapshot,'x');}finally{umask($old);}
    if(!$handle)throw new RuntimeException('migration_configuration_failed');
    try{
        $source="<?php\nreturn ".var_export($connection,true).";\n";
        if(fwrite($handle,$source)!==strlen($source)||!fflush($handle))throw new RuntimeException('migration_configuration_failed');
        fclose($handle);$handle=null;
        $env=getenv();$env['PAYMENT_CONFIG_FILE']=$snapshot;
        $process=proc_open([PHP_BINARY,__DIR__.'/migrate.php','--apply'],[0=>['pipe','r'],1=>STDOUT,2=>STDERR],$pipes,null,$env);
        if(!is_resource($process))throw new RuntimeException('migration_start_failed');fclose($pipes[0]);
        if(proc_close($process)!==0)throw new RuntimeException('migration_failed');
    }finally{
        if(is_resource($handle))fclose($handle);
        if(!unlink($snapshot))throw new RuntimeException('migration_configuration_cleanup_failed');
    }
    if(version($db)!==4||!hash_equals($hash,hash_file('sha256',$path)))throw new RuntimeException('installation_verification_failed');
    $after=counts($db);foreach($before as $table=>$number)if($after[$table]<$number)throw new RuntimeException('history_count_decreased');
    (new CampaignService($db,$options))->list($actor);
    AccountWriter::transaction($db,function()use($db,$options,$plan,$oldVersion,$before,$after,$actor):void{
        $audit=new CampaignAudit($db,$options['environment']);
        if(!empty($plan['audit_pending']))$audit->event('archive_backup_created',[],[],['path'=>$plan['backup_path'],'sha256'=>$plan['backup_sha256'],'bytes'=>$plan['backup_bytes'],'restore_status'=>'not_verified'],'Pre-migration local backup; audit deferred until schema installation',$actor);
        $audit->event('campaign_schema_installed',[],['version'=>$oldVersion,'counts'=>$before],['version'=>4,'counts'=>$after,'campaigns_enabled'=>false],'Panel schema installed without activating campaign or reset',$actor);
    });
    echo json_encode(['installed'=>true,'schema_version'=>4,'admin_account_id'=>$actor,'campaigns_enabled'=>false,'sales_enabled'=>$options['sales_enabled']??false,'backup'=>$plan['backup_path'],'reset'=>false],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
}catch(Throwable $error){
    $code=$error instanceof RuntimeException&&preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$error->getMessage())?$error->getMessage():'installation_failed';
    fwrite(STDERR,'Strack, preparação/instalação interrompida: '.$code.'. Nenhum reset ou restauração automática foi executado. Confira o plano e o backup privado antes de repetir.'.PHP_EOL);exit(1);
}
