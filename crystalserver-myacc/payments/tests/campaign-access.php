<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{CampaignAccessConfig,Runtime};
$checks=0;
function check(bool $value,string $message):void{global $checks;if(!$value)throw new RuntimeException($message);++$checks;}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,'expected_'.$code);return;}throw new RuntimeException('expected_'.$code);}
$dir=sys_get_temp_dir().'/campaign-access-'.bin2hex(random_bytes(6));mkdir($dir,0700);$path=$dir.'/private.php';
$previous=getenv('PAYMENT_CONFIG_FILE');
try{
    $config=['environment'=>'test','db_dsn'=>'mysql:unix_socket=/nonexistent;dbname=synthetic','db_password'=>'synthetic-private-value','access_token'=>'synthetic-token','sales_enabled'=>true,'campaigns_enabled'=>false];
    $source="<?php\nreturn ".var_export($config,true).";\n";file_put_contents($path,$source);chmod($path,0640);$inode=fileinode($path);
    reject(fn()=>CampaignAccessConfig::save($path,42,str_repeat('0',64)),'configuration_changed');
    check(file_get_contents($path)===$source,'hash_conflict_does_not_modify_configuration');
    reject(fn()=>CampaignAccessConfig::save($path,0,hash_file('sha256',$path)),'invalid_admin_id');
    $saved=CampaignAccessConfig::save($path,42,hash_file('sha256',$path));
    check($saved['account_id']===42&&$saved['changed'],'account_id_saved');
    check(is_file($saved['backup'])&&file_get_contents($saved['backup'])===$source,'private_backup_preserves_original');
    check((fileperms($saved['backup'])&0777)===0600,'backup_not_public');
    clearstatcache(true,$path);
    check(fileinode($path)===$inode&&(fileperms($path)&0777)===0640,'original_inode_and_permissions_preserved');
    putenv('PAYMENT_CONFIG_FILE='.$path);$loaded=Runtime::config();
    check($loaded===$config+['campaign_admin_account_id'=>42],'runtime_reads_configured_id_without_altering_other_settings');
    check($loaded['sales_enabled']===true&&$loaded['campaigns_enabled']===false,'sales_and_campaign_activation_unchanged');
    $same=CampaignAccessConfig::save($path,42,hash_file('sha256',$path));
    check(!$same['changed']&&$same['backup']===null,'repeat_does_not_rewrite_or_duplicate_backup');
    chmod($path,0644);reject(fn()=>CampaignAccessConfig::save($path,43,hash_file('sha256',$path)),'private_config_required');chmod($path,0640);
    $dirHandle=fopen($path,'r+');check(flock($dirHandle,LOCK_EX|LOCK_NB),'runtime_releases_configuration_lock');flock($dirHandle,LOCK_UN);fclose($dirHandle);
    $external=$loaded;$external['campaign_admin_account_id']=77;
    file_put_contents($path,"<?php return ".var_export($external,true).";\n");
    check(Runtime::config()['campaign_admin_account_id']===77,'runtime_refreshes_config_after_external_write');
    $dynamic=$dir.'/dynamic.php';$dynamicSource="<?php return ['environment'=>'test','access_token'=>getenv('SYNTHETIC_TOKEN')];\n";
    file_put_contents($dynamic,$dynamicSource);chmod($dynamic,0600);
    reject(fn()=>CampaignAccessConfig::save($dynamic,42,hash_file('sha256',$dynamic)),'configuration_requires_manual_edit');
    check(file_get_contents($dynamic)===$dynamicSource,'dynamic_configuration_is_not_frozen_or_rewritten');
    echo "PASS: $checks campaign access configuration checks; no database connection.\n";
}finally{
    if($previous===false)putenv('PAYMENT_CONFIG_FILE');else putenv('PAYMENT_CONFIG_FILE='.$previous);
    foreach(glob($dir.'/*')?:[]as $file)unlink($file);rmdir($dir);
}
