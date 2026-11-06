<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
$mode=$argv[1]??'';
if(!in_array($mode,['--check','--apply'],true)){
    fwrite(STDERR,"Usage: PAYMENT_CONFIG_FILE=/private/payments.php php payments/bin/activate-beta-campaign.php --check [--summary] [--launch-id=ID]\nApply: --apply --config-sha=HASH --campaign-revision=REVISION [--launch-id=ID]\nPreserves selected products; prepares 2x coins plus official-launch restitution, then enables campaigns. No reset, opening, credit or sales change.\n");exit(2);
}
if(!getenv('PAYMENT_CONFIG_FILE'))putenv('PAYMENT_CONFIG_FILE=/home/tibiaserver/payments.php');
try{
    $launchId=null;$summary=false;$expectedHash=null;$expectedRevision=null;
    foreach(array_slice($argv,2) as $argument){
        if($argument==='--summary'&&$mode==='--check'&&!$summary){$summary=true;continue;}
        if(preg_match('/^--launch-id=([1-9][0-9]{0,17})$/D',$argument,$match)&&$launchId===null){$launchId=(int)$match[1];continue;}
        if($mode==='--apply'&&preg_match('/^--config-sha=([a-f0-9]{64})$/D',$argument,$match)&&$expectedHash===null){$expectedHash=$match[1];continue;}
        if($mode==='--apply'&&preg_match('/^--campaign-revision=([1-9][0-9]{0,9})$/D',$argument,$match)&&$expectedRevision===null){$expectedRevision=(int)$match[1];continue;}
        throw new DomainException('invalid_activation_request');
    }
    if($mode==='--apply'&&($expectedHash===null||$expectedRevision===null))throw new DomainException('invalid_activation_request');
    $path=realpath((string)getenv('PAYMENT_CONFIG_FILE'));if(!$path)throw new DomainException('payment_config_invalid');
    $hash=hash_file('sha256',$path);$config=\Crystal\Payments\Runtime::config();
    if(!is_string($hash)||!hash_equals($hash,hash_file('sha256',$path)))throw new DomainException('configuration_changed');
    $activation=new \Crystal\Payments\CampaignActivation(\Crystal\Payments\Runtime::database($config),$config,$launchId);
    if($mode==='--check'){
        $result=$activation->check();$result['configuration_sha256']=$hash;
        $result['apply_arguments']='--apply --config-sha='.$hash.' --campaign-revision='.$result['campaign']['current_revision'].($launchId===null?'':' --launch-id='.$launchId);
        if($summary){
            $expectedLaunch=array_intersect_key($result['proposed'],array_flip(['launch_id','launch_public_id','launch_name']));
            $result=array_intersect_key($result,array_flip(['environment','campaigns_enabled','operation','configured_launch','available_launches','blockers','database_ready','ready_to_apply','active','reset','opens_launch']));
            $result['expected_launch']=$expectedLaunch;
        }
    }else{
        $result=$activation->apply($path,$expectedHash,$expectedRevision);
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
}catch(Throwable $error){
    $code=$error instanceof DomainException&&preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$error->getMessage())?$error->getMessage():'activation_failed';
    fwrite(STDERR,'Strack, ativação interrompida: '.$code.'. Confira --check antes de repetir; nenhuma abertura ou reset foi executado.'.PHP_EOL);exit(1);
}
