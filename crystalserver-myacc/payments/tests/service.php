<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Explicit synthetic test DSN only; never loads MyAAC or production config.
require __DIR__ . '/../src/Catalog.php';
require __DIR__ . '/../src/AccountWriter.php';
require __DIR__ . '/../src/PaymentService.php';
use Crystal\Payments\{Catalog,AccountWriter,PaymentService};
$config = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($config['db_dsn'],'/tmp/crystal-payments-test/') || !str_contains($config['db_dsn'],'dbname=payments_test')) throw new RuntimeException('synthetic_database_required');
$db = new PDO($config['db_dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function check(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function rejects(callable $fn,string $code): void { try { $fn(); } catch (DomainException $e) { check($e->getMessage()===$code,'wrong error '.$e->getMessage()); return; } throw new RuntimeException('expected '.$code); }
$db->exec('DELETE FROM myaac_payment_outbox; DELETE FROM myaac_payment_deliveries; DELETE FROM myaac_provider_payments; DELETE FROM myaac_payment_orders; DELETE FROM coins_transactions');
$db->exec("INSERT INTO accounts(id,name,password,email) VALUES(99001,'payments-test-a','',''),(99002,'payments-test-b','',''),(99003,'payments-test-unlimited','','') ON DUPLICATE KEY UPDATE coins=0,coins_transferable=0,premdays=0,lastday=0,premdays_purchased=0");
$db->exec('UPDATE accounts SET premdays=65535 WHERE id=99003');
$options=['environment'=>'test','receiver_id'=>'synthetic-receiver','sales_enabled'=>true,'clock'=>fn()=>2000000000];
$service = new PaymentService($db,$options);
rejects(fn()=>new PaymentService($db,array_replace($options,['environment'=>'staging'])),'invalid_configuration');
rejects(fn()=>new PaymentService($db,array_replace($options,['receiver_id'=>[]])),'invalid_configuration');
rejects(fn()=>(new PaymentService($db,array_replace($options,['sales_enabled'=>'true'])))->createOrder(99001,'coins_100','test-string-enabled-00001'),'sales_disabled');
check(count(Catalog::all())===12,'catalog');
$order=$service->createOrder(99001,'coins_100','test-idempotent-00001');
check($service->createOrder(99001,'coins_100','test-idempotent-00001')['public_id']===$order['public_id'],'idempotency');
rejects(fn()=>$service->createOrder(99001,'vip_30','test-idempotent-00001'),'idempotency_conflict');
check($service->getOrder(99002,$order['public_id'])===null,'ownership');
rejects(fn()=>$service->createOrder(99003,'vip_30','test-unlimited-00001'),'unlimited_vip');
rejects(fn()=>(new PaymentService($db,$options+[]))->applyVerifiedPayment([]),'invalid_payment');
$payment=['provider'=>'mercadopago','environment'=>'test','external_id'=>'99001001','order_public_id'=>$order['public_id'],'receiver_id'=>'synthetic-receiver','amount_cents'=>1000,'currency'=>'BRL','status'=>'approved','provider_updated_at'=>2000000000000];
$production=new PaymentService($db,array_replace($options,['environment'=>'production']));
check($order['environment']==='test','order environment snapshot');
check($production->getOrder(99001,$order['public_id'])===null,'cross environment ownership');
check($production->listOrders(99001)===[],'cross environment history');
rejects(fn()=>$production->applyVerifiedPayment(array_replace($payment,['environment'=>'production'])),'order_not_found');
$productionOrder=$production->createOrder(99001,'coins_100','test-idempotent-00001');
check($productionOrder['environment']==='production' && $productionOrder['public_id']!==$order['public_id'],'environment scoped idempotency');
check($service->getOrder(99001,$productionOrder['public_id'])===null,'test cannot read production');
rejects(fn()=>$service->applyVerifiedPayment(array_replace($payment,['external_id'=>'99001999','amount_cents'=>999])),'payment_amount_mismatch');
rejects(fn()=>$service->applyVerifiedPayment(array_replace($payment,['receiver_id'=>'wrong'])),'receiver_mismatch');
$service->applyVerifiedPayment(array_replace($payment,['status'=>'pending']));
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99001')->fetchColumn()===0,'pending no credit');
$payment['provider_updated_at']++;
$result=$service->applyVerifiedPayment($payment);
check($result['delivery_status']==='delivered','delivery status');
$service->applyVerifiedPayment($payment);
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99001')->fetchColumn()===100,'exactly once');
check((int)$db->query('SELECT COUNT(*) FROM coins_transactions WHERE account_id=99001 AND type=1 AND coin_type=3')->fetchColumn()===1,'compatible ledger');
$service->applyVerifiedPayment(array_replace($payment,['status'=>'refunded','refunded_cents'=>1000,'provider_updated_at'=>2000000000002]));
$service->applyVerifiedPayment($payment);
check($service->getOrder(99001,$order['public_id'])['financial_status']==='refunded','refund no regression');
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99001')->fetchColumn()===100,'refund no automatic debit');
$service->applyVerifiedPayment(array_replace($payment,['external_id'=>'99001002']));
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99001')->fetchColumn()===100,'excess no double credit');
$vip=$service->createOrder(99001,'vip_30','test-vip-order-00001');
$db->exec('UPDATE accounts SET lastday=2000000123,premdays=1 WHERE id=99001');
$service->applyVerifiedPayment(array_replace($payment,['external_id'=>'99001003','order_public_id'=>$vip['public_id'],'amount_cents'=>3600]));
check((int)$db->query('SELECT lastday FROM accounts WHERE id=99001')->fetchColumn()===2000000123+30*86400,'vip preserves fraction');
$failed=$service->createOrder(99002,'coins_100','test-rollback-00001');
$failureService=new PaymentService($db,array_replace($options,['after_benefit'=>fn()=>throw new RuntimeException('synthetic failure')]));
try {$failureService->applyVerifiedPayment(array_replace($payment,['external_id'=>'99001004','order_public_id'=>$failed['public_id'] ]));throw new LogicException('failure hook');}catch(RuntimeException $error){check($error->getMessage()==='synthetic failure','failure hook exception');}
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99002')->fetchColumn()===0,'rollback balance');
check((int)$db->query("SELECT COUNT(*) FROM myaac_provider_payments WHERE external_id='99001004'")->fetchColumn()===0,'rollback identity');
$service->applyVerifiedPayment(array_replace($payment,['external_id'=>'99001004','order_public_id'=>$failed['public_id']]));
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99002')->fetchColumn()===100,'recovery');
AccountWriter::changeCoins($db,99002,'coins_transferable',25);
rejects(fn()=>AccountWriter::compareSetCoins($db,99002,'coins_transferable',100,0),'account_changed_retry');
rejects(fn()=>AccountWriter::changeCoins($db,99002,'coins_transferable',-126),'insufficient_coins');
// Independent connections/processes exercise SQL row locks rather than mocks.
$concurrent=$service->createOrder(99002,'coins_300','test-concurrent-00001');
$concurrentPayment=array_replace($payment,['external_id'=>'99001005','order_public_id'=>$concurrent['public_id'],'amount_cents'=>3000]);
$children=[];
for($i=0;$i<4;$i++) {
    $pid=pcntl_fork();
    if($pid===0) {
        try {
            $childDb=new PDO($config['db_dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            if($i<2) (new PaymentService($childDb,$options))->applyVerifiedPayment($concurrentPayment);
            else AccountWriter::changeCoins($childDb,99002,'coins_transferable',-10,'Synthetic concurrent spend');
            exit(0);
        } catch(Throwable $error) {fwrite(STDERR,$error->getMessage()."\n");exit(1);}
    }
    $children[]=$pid;
}
foreach($children as $pid){pcntl_waitpid($pid,$status);check(pcntl_wexitstatus($status)===0,'concurrent child');}
// Forked PDO handles must not be reused after child destructors close sockets.
$db=new PDO($config['db_dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
check((int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99002')->fetchColumn()===405,'concurrent final balance');
check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_deliveries WHERE order_id='.(int)$concurrent['id'])->fetchColumn()===1,'concurrent one delivery');
echo "PASS: catalog, authorization, idempotency, pending, payment validation, delivery, ledger, refund ordering, excess payments, VIP extension, rollback/recovery, stale writer, insufficient balance and concurrent delivery/spending\n";
