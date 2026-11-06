<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{Runtime,MercadoPago,CampaignBonusCompensation};
$mode=$argv[1]??'';
if(!in_array($mode,['--check','--apply'],true)){
    fwrite(STDERR,"Uso: php payments/bin/compensate-campaign-bonus.php --check|--apply --order ID_PUBLICO --payment-row-id ID_LOCAL --payment-external-id ID_PROVEDOR --account-id CONTA --original-quantity QUANTIDADE --bonus-quantity ADICIONAL --amount-cents CENTAVOS --actor-id ADMIN --reason MOTIVO\n");exit(2);
}
try{
    $values=[];
    for($index=2;$index<count($argv);$index+=2){$key=$argv[$index];if(!str_starts_with($key,'--')||!isset($argv[$index+1])||isset($values[$key]))throw new DomainException('invalid_bonus_request');$values[$key]=$argv[$index+1];}
    $names=['--order','--payment-row-id','--payment-external-id','--account-id','--original-quantity','--bonus-quantity','--amount-cents','--actor-id','--reason'];
    if(count($values)!==count($names)||array_diff(array_keys($values),$names))throw new DomainException('invalid_bonus_request');
    $number=static function(string $value):int{if(!preg_match('/^[1-9][0-9]{0,17}$/D',$value)||(int)$value<=0)throw new DomainException('invalid_bonus_request');return (int)$value;};
    $request=['order_public_id'=>$values['--order'],'payment_id'=>$number($values['--payment-row-id']),'external_id'=>$values['--payment-external-id'],'account_id'=>$number($values['--account-id']),'original_quantity'=>$number($values['--original-quantity']),'bonus_quantity'=>$number($values['--bonus-quantity']),'amount_cents'=>$number($values['--amount-cents']),'reason'=>$values['--reason']];
    $actor=$number($values['--actor-id']);
    if(!getenv('PAYMENT_CONFIG_FILE'))putenv('PAYMENT_CONFIG_FILE=/home/tibiaserver/payments.php');
    $options=Runtime::config();$db=Runtime::database($options);$provider=new MercadoPago($options);
    $helper=new CampaignBonusCompensation($db,$options,static fn(string $external):array=>$provider->payment($external));
    $result=$mode==='--check'?$helper->check($request,$actor):$helper->apply($request,$actor);
    if(isset($result['compensation']))$result['compensation']=array_intersect_key($result['compensation'],array_flip(['id','case_id','account_id','product_type','quantity','balance_before','balance_after','created_at','actor_id']));
    echo json_encode(['mode'=>$mode,'result'=>$result,'contract_unchanged'=>true,'campaign_activation_changed'=>false],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
}catch(Throwable $error){
    $code=$error instanceof DomainException&&preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$error->getMessage())?$error->getMessage():'bonus_operation_unavailable';
    fwrite(STDERR,'Strack, complemento não concluído: '.$code.'. Consulte o caso e o comprovante antes de repetir; a mesma solicitação é idempotente.'.PHP_EOL);exit(1);
}
