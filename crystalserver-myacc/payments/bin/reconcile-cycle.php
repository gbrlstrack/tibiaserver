<?php
declare(strict_types=1);

// One bounded sweep segment per timer activation; the cursor survives restarts.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';

use Crystal\Payments\Runtime;
use Crystal\Payments\PaymentService;
use Crystal\Payments\MercadoPago;
use Crystal\Payments\RecoveryWorker;

try {
    $state = getenv('STATE_DIRECTORY');
    if (!$state || !is_dir($state)) { throw new RuntimeException('state_directory_missing'); }
    $lock = fopen($state . '/reconcile.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { throw new RuntimeException('reconcile_already_running'); }
    $path = $state . '/reconcile-cursor';
    $cursor = is_file($path) ? trim((string)file_get_contents($path)) : '0';
    if (!preg_match('/^[0-9]{1,18}$/D', $cursor)) { throw new RuntimeException('cursor_invalid'); }
    $config = Runtime::config();
    $db = Runtime::database($config);
    $worker = new RecoveryWorker($db, new PaymentService($db, $config), new MercadoPago($config), $config);
    $result = $worker->reconcile(20, (int)$cursor);
    // Retry the same segment after transient errors instead of advancing past it.
    $next = $result['retry'] > 0 ? (int)$cursor : (int)$result['next_id'];
    if ($result['orders'] === 0 && $result['retry'] === 0) { $next = 0; }
    $temporary = $path . '.tmp';
    $value = (string)$next . "\n";
    if (file_put_contents($temporary, $value) !== strlen($value) || !rename($temporary, $path)) {
        throw new RuntimeException('cursor_write_failed');
    }
    echo json_encode($result + ['resume_id'=>$next], JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "payment_reconciliation_unavailable\n");
    exit(1);
}
