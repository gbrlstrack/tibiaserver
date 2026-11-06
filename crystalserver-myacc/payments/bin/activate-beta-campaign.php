<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
$mode=$argv[1]??'';
if(!in_array($mode,['--check','--apply'],true)){
    fwrite(STDERR,"Usage: PAYMENT_CONFIG_FILE=/private/payments.php php payments/bin/activate-beta-campaign.php --check [--summary]\nApply: --apply --config-sha=HASH --campaign-revision=REVISION\nPreserves selected products; prepares 2x coins plus official-launch restitution, then enables campaigns. No reset, opening, credit or sales change.\n");exit(2);
}
if(!getenv('PAYMENT_CONFIG_FILE'))putenv('PAYMENT_CONFIG_FILE=/home/tibiaserver/payments.php');
try{
    $path=realpath((string)getenv('PAYMENT_CONFIG_FILE'));if(!$path)throw new DomainException('payment_config_invalid');
    $hash=hash_file('sha256',$path);$config=\Crystal\Payments\Runtime::config();
    if(!is_string($hash)||!hash_equals($hash,hash_file('sha256',$path)))throw new DomainException('configuration_changed');
    $activation=new \Crystal\Payments\CampaignActivation(\Crystal\Payments\Runtime::database($config),$config);
    if($mode==='--check'){
        if(count($argv)!==2&&!(count($argv)===3&&$argv[2]==='--summary'))throw new DomainException('invalid_activation_request');
        $result=$activation->check();$result['configuration_sha256']=$hash;
        $result['apply_arguments']='--apply --config-sha='.$hash.' --campaign-revision='.$result['campaign']['current_revision'];
        if(($argv[2]??'')==='--summary'){
            $result=array_intersect_key($result,array_flip(['environment','campaigns_enabled','operation','configured_launch','available_launches','blockers','database_ready','ready_to_apply','active','reset','opens_launch']));
            $result['expected_launch']=['public_id'=>\Crystal\Payments\CampaignActivation::LAUNCH,'name'=>\Crystal\Payments\CampaignActivation::LAUNCH_NAME];
        }
    }else{
        if(count($argv)!==4||!preg_match('/^--config-sha=([a-f0-9]{64})$/D',$argv[2],$m)||!preg_match('/^--campaign-revision=([1-9][0-9]{0,9})$/D',$argv[3],$r))throw new DomainException('invalid_activation_request');
        $result=$activation->apply($path,$m[1],(int)$r[1]);
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
}catch(Throwable $error){
    $code=$error instanceof DomainException&&preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$error->getMessage())?$error->getMessage():'activation_failed';
    fwrite(STDERR,'Strack, ativação interrompida: '.$code.'. Confira --check antes de repetir; nenhuma abertura ou reset foi executado.'.PHP_EOL);exit(1);
}
