<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../bootstrap.php';
use Crystal\Payments\{PaymentService,MercadoPago,RecoveryWorker};
$config = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($config['db_dsn'], '/tmp/crystal-payments-test/') || !str_contains($config['db_dsn'], 'dbname=payments_test')) throw new RuntimeException('synthetic_database_required');
$config = array_replace($config, ['receiver_id'=>'123','sales_enabled'=>true,'public_base_url'=>'https://example.invalid']);
$db = new PDO($config['db_dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("INSERT INTO accounts(id,name,password,email) VALUES(99501,'review-fixture','','') ON DUPLICATE KEY UPDATE name=VALUES(name)");
$service = new PaymentService($db,$config);
$suffix = bin2hex(random_bytes(8));
$order = $service->createOrder(99501,'coins_100','review-pages-'.$suffix);
$firstId = (int)$db->query('SELECT COALESCE(MAX(CAST(external_id AS UNSIGNED)),95000000)+1000 FROM myaac_provider_payments')->fetchColumn();
$readOffsets = [];
$provider = new MercadoPago($config, static function (string $method,string $path,?array $body) use ($order,$firstId,&$readOffsets): array {
    if (str_starts_with($path,'/v1/payments/search?')) {
        parse_str(parse_url($path,PHP_URL_QUERY),$args);
        if ($args['sort'] !== 'id' || $args['criteria'] !== 'asc') throw new RuntimeException('stable_order_required');
        $offset = (int)$args['offset']; $readOffsets[]=$offset;
        $rows=[];
        for ($i=$offset;$i<min(606,$offset+50);$i++) $rows[]=['id'=>$firstId+$i];
        return ['status'=>200,'body'=>['results'=>$rows,'paging'=>['total'=>606]]];
    }
    if (preg_match('~^/v1/payments/([0-9]+)$~D',$path,$match)) {
        $id=(int)$match[1];
        return ['status'=>200,'body'=>['id'=>$id,'collector_id'=>123,'live_mode'=>false,
            'external_reference'=>$order['public_id'],'currency_id'=>'BRL',
            'status'=>$id===$firstId+605?'approved':'pending',
            'transaction_amount'=>$id===$firstId?'11.00':'10.00',
            'date_last_updated'=>'2026-10-07T00:00:00.000Z']];
    }
    throw new RuntimeException('unexpected_request');
});
$worker=new RecoveryWorker($db,$service,$provider,$config);
$before=(int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99501')->fetchColumn();
for($i=0;$i<13;$i++) $worker->reconcile(1,$order['id']-1,1);
$fresh=$service->getOrder(99501,$order['public_id']);
if($fresh['delivery_status']!=='delivered' || (int)$db->query('SELECT coins_transferable FROM accounts WHERE id=99501')->fetchColumn()!==$before+100) throw new RuntimeException('late_page_delivery_failed');
if(!in_array(600,$readOffsets,true) || (int)$fresh['reconcile_offset']!==0) throw new RuntimeException('pagination_not_recovered');
$audit=$db->prepare("SELECT COUNT(*) FROM myaac_payment_events WHERE environment='test' AND external_id=? AND status='manual_review'");
$audit->execute([(string)$firstId]);
if((int)$audit->fetchColumn()<1) throw new RuntimeException('invalid_payment_not_audited');
$prod=new PaymentService($db,array_replace($config,['environment'=>'production']));
$prodOrder=$prod->createOrder(99501,'coins_100','review-production-'.$suffix);
try { $worker->checkout($prodOrder['public_id']); throw new LogicException('cross_environment_checkout_allowed'); }
catch(RuntimeException $error) { if($error->getMessage()!=='order_not_found') throw $error; }

// A recovered preference must not erase a concurrently recorded financial review.
$recoveryOrder=$service->createOrder(99501,'coins_100','review-financial-'.$suffix);
$db->prepare("UPDATE myaac_payment_orders SET checkout_state='uncertain',checkout_started_at=?,review_reason='financial_review' WHERE public_id=?")->execute([time()-120,$recoveryOrder['public_id']]);
$preference=['id'=>'synthetic-pref','collector_id'=>123,'external_reference'=>$recoveryOrder['public_id'],
    'sandbox_init_point'=>'https://sandbox.mercadopago.com.br/checkout/v1/redirect?pref_id=test',
    'items'=>[['id'=>'coins_100','quantity'=>1,'currency_id'=>'BRL','unit_price'=>'10.00']]];
$recoverProvider=new MercadoPago($config,static function($method,$path,$body) use ($preference):array {
    if(str_starts_with($path,'/checkout/preferences/search?')) return ['status'=>200,'body'=>['elements'=>[['id'=>'synthetic-pref']],'total'=>1,'next_offset'=>0]];
    if($path==='/checkout/preferences/synthetic-pref') return ['status'=>200,'body'=>$preference];
    if(str_starts_with($path,'/v1/payments/search?')) return ['status'=>200,'body'=>['results'=>[],'paging'=>['total'=>0]]];
    throw new RuntimeException('unexpected_request');
});
(new RecoveryWorker($db,$service,$recoverProvider,$config))->reconcile(1,$recoveryOrder['id']-1);
if($service->getOrder(99501,$recoveryOrder['public_id'])['review_reason']!=='financial_review') throw new RuntimeException('financial_review_erased');
$expired=$service->createOrder(99501,'coins_100','review-expired-'.$suffix);
$db->prepare('UPDATE myaac_payment_orders SET expires_at=? WHERE id=?')->execute([time()-1,$expired['id']]);
(new RecoveryWorker($db,$service,$recoverProvider,$config))->reconcile(1,$expired['id']-1);
if($service->getOrder(99501,$expired['public_id'])['financial_status']!=='expired') throw new RuntimeException('expiry_not_visible');
$verified=['provider'=>'mercadopago','environment'=>'test','external_id'=>(string)($firstId+1000),
    'order_public_id'=>$expired['public_id'],'receiver_id'=>'123','amount_cents'=>1000,'currency'=>'BRL',
    'status'=>'pending','provider_updated_at'=>time()*1000];
$service->applyVerifiedPayment($verified);
if($service->getOrder(99501,$expired['public_id'])['financial_status']!=='expired') throw new RuntimeException('pending_resets_expiry');
$verified['status']='approved'; $verified['provider_updated_at']++;
if($service->applyVerifiedPayment($verified)['delivery_status']!=='delivered') throw new RuntimeException('valid_late_approval_lost');
echo "Review recovery checks passed: environment, 606 attempts, per-item audit, review preservation, expiry and valid late approval.\n";
