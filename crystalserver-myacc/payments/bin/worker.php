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
    echo json_encode($worker->run((int)($argv[1] ?? 50)),JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR,"payment_worker_unavailable\n"); exit(1); }
