<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use Crystal\Payments\{Runtime,PaymentService,MercadoPago,RecoveryWorker,Webhook};
$dbConfig=require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($dbConfig['db_dsn'],'/tmp/crystal-payments-test/') || !str_contains($dbConfig['db_dsn'],'dbname=payments_test')) {
    throw new RuntimeException('synthetic_database_required');
}
$db=Runtime::database($dbConfig);
$db->exec("INSERT INTO accounts(id,name,password,email) VALUES(99004,'payments-test-provider','','') ON DUPLICATE KEY UPDATE coins_transferable=0");
$config=array_replace($dbConfig,['environment'=>'test','receiver_id'=>'123','sales_enabled'=>true,'webhook_secret'=>'fake-secret','public_base_url'=>'https://example.invalid']);
$service=new PaymentService($db,$config);
$checks=0;
function check(bool $condition,string $reason):void { global $checks; $checks++; if (!$condition) { throw new RuntimeException($reason); } }
$prefix='provider-' . bin2hex(random_bytes(8));
$order=$service->createOrder(99004,'coins_100',$prefix.'-ready');
$postCount=0;
$prefFor=static function (array $order):array {
    return ['id'=>'pref-'.$order['public_id'],'external_reference'=>$order['public_id'],'collector_id'=>123,
        'sandbox_init_point'=>'https://sandbox.mercadopago.com.br/checkout/v1/redirect?pref_id=fake',
        'items'=>[['id'=>'coins_100','quantity'=>1,'currency_id'=>'BRL','unit_price'=>'10.00']]];
};
$provider=new MercadoPago($config,static function ($method,$path,$body) use (&$postCount,$prefFor,$order) {
    $postCount++; return ['status'=>200,'body'=>$prefFor($order)];
});
$worker=new RecoveryWorker($db,$service,$provider,$config);
check($worker->checkout($order['public_id'])['checkout_state']==='ready','checkout ready');
$worker->checkout($order['public_id']);check($postCount===1,'checkout idempotent');
$uncertain=$service->createOrder(99004,'coins_100',$prefix.'-uncertain');
$failure=new MercadoPago($config,static fn()=>['status'=>503,'body'=>[]]);
$failedWorker=new RecoveryWorker($db,$service,$failure,$config);
check($failedWorker->checkout($uncertain['public_id'])['checkout_state']==='uncertain','timeout uncertain');
$started=$db->prepare('UPDATE myaac_payment_orders SET checkout_started_at=? WHERE public_id=?');$started->execute([time()-120,$uncertain['public_id']]);
$createAttempts=0;
$recovery=new MercadoPago($config,static function ($method,$path,$body) use (&$createAttempts,$prefFor,$uncertain) {
    if ($method==='POST') { $createAttempts++; throw new RuntimeException('unexpected_recreate'); }
    if (str_starts_with($path,'/checkout/preferences/search')) { return ['status'=>200,'body'=>['elements'=>[['id'=>'pref-'.$uncertain['public_id']]],'total'=>1,'next_offset'=>1]]; }
    if (str_starts_with($path,'/checkout/preferences/')) { return ['status'=>200,'body'=>$prefFor($uncertain)]; }
    return ['status'=>200,'body'=>['results'=>[],'paging'=>['total'=>0]]];
});
$recoveredWorker=new RecoveryWorker($db,$service,$recovery,$config);
$recoveredWorker->reconcile(100,(int)$uncertain['id']-1);
check($service->getOrder(99004,$uncertain['public_id'])['checkout_state']==='ready','uncertain recovered existing');
check($createAttempts===0,'no recreate');
$empty=$service->createOrder(99004,'coins_100',$prefix.'-empty');
$failedWorker->checkout($empty['public_id']);$started->execute([time()-120,$empty['public_id']]);
$emptyProvider=new MercadoPago($config,static fn()=>['status'=>200,'body'=>['elements'=>[],'total'=>0,'results'=>[],'paging'=>['total'=>0]]]);
(new RecoveryWorker($db,$service,$emptyProvider,$config))->reconcile(100,(int)$empty['id']-1);
check($service->getOrder(99004,$empty['public_id'])['checkout_state']==='manual_review','empty search requires review');
check($service->getOrder(99004,$empty['public_id'])['review_reason']===null,'checkout review independent of delivery');
$external=(string)random_int(100000000,999999999);
$signature='ts=1742505638683,v1='.hash_hmac('sha256','id:'.$external.';request-id:recovery-test;ts:1742505638683;','fake-secret');
Webhook::accept($db,$config,$external,'recovery-test',$signature);
$eventId=(int)$db->lastInsertId();
check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_events WHERE id='.$eventId)->fetchColumn()===1,'durable receipt');
$failedWorker->run(100);
$event=$db->query('SELECT * FROM myaac_payment_events WHERE id='.$eventId)->fetch();
check($event['status']==='pending' && (int)$event['attempts']===1 && (int)$event['next_attempt_at']>time(),'retry backoff');
$db->exec('UPDATE myaac_payment_events SET next_attempt_at=0 WHERE id='.$eventId);
$raw=['id'=>$external,'live_mode'=>false,'collector_id'=>123,'external_reference'=>$order['public_id'],
    'currency_id'=>'BRL','transaction_amount'=>'10.00','status'=>'approved','date_last_updated'=>gmdate('Y-m-d\TH:i:s.000\Z')];
$success=new MercadoPago($config,static fn()=>['status'=>200,'body'=>$raw]);
$disabled=array_replace($config,['sales_enabled'=>false]);
$successWorker=new RecoveryWorker($db,new PaymentService($db,$disabled),$success,$disabled);
$successWorker->run(100);
check($db->query('SELECT status FROM myaac_payment_events WHERE id='.$eventId)->fetchColumn()==='done','event completed');
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99004')->fetchColumn()===100,'sales disabled still delivers');
Webhook::accept($db,$config,$external,'recovery-test',$signature);$successWorker->run(100);
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99004')->fetchColumn()===100,'duplicate receipt exactly once');
// Events whose process crashed are reclaimed once the lease expires.
Webhook::accept($db,$config,$external,'recovery-test',$signature);$crashedId=(int)$db->lastInsertId();
$db->exec("UPDATE myaac_payment_events SET status='processing',lease_until=1 WHERE id=".$crashedId);
$successWorker->run(100);
check($db->query('SELECT status FROM myaac_payment_events WHERE id='.$crashedId)->fetchColumn()==='done','expired lease recovered');
$lateRaw=array_replace($raw,['id'=>(string)random_int(100000000,999999999),'external_reference'=>$empty['public_id']]);
$lateProvider=new MercadoPago($config,static fn()=>['status'=>200,'body'=>$lateRaw]);
$service->applyVerifiedPayment($lateProvider->payment($lateRaw['id']));
check($service->getOrder(99004,$empty['public_id'])['delivery_status']==='delivered','valid approval after ambiguous checkout delivered');
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99004')->fetchColumn()===200,'late approved credit');
echo "recovery SQL checks: $checks passed\n";
