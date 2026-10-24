<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use Crystal\Payments\Runtime;
use Crystal\Payments\PaymentService;
use Crystal\Payments\MercadoPago;
use Crystal\Payments\RecoveryWorker;
try {
    $config=Runtime::config(); $db=Runtime::database($config);
    $worker=new RecoveryWorker($db,new PaymentService($db,$config),new MercadoPago($config),$config);
    $cursor=max(0,(int)($argv[2] ?? 0)); $pages=max(1,min(10000,(int)($argv[1] ?? 100))); $totals=['orders'=>0,'retry'=>0,'next_id'=>$cursor,'complete'=>false];
    for ($page=0;$page<$pages;$page++) {
        $result=$worker->reconcile(20,$cursor);
        $totals['orders']+=$result['orders']; $totals['retry']+=$result['retry'];
        if ($result['next_id']===$cursor) { $totals['complete']=true; break; }
        $cursor=$result['next_id']; $totals['next_id']=$cursor;
    }
    // Resume a capped sweep using next_id as argument 2; restart at zero after complete.
    echo json_encode($totals,JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR,"payment_reconciliation_unavailable\n"); exit(1); }
