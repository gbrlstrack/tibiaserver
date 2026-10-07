<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
use Crystal\Payments\Runtime;
use Crystal\Payments\Webhook;
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); echo '{"error":"method_not_allowed"}'; exit;
}
try {
    $config = Runtime::config();
    // PHP normalizes the dot in Mercado Pago's query parameter to an underscore.
    $id = $_GET['data_id'] ?? '';
    if (!is_string($id)) { throw new RuntimeException('webhook_signature_invalid'); }
    Webhook::accept(Runtime::database($config), $config, $id,
        $_SERVER['HTTP_X_REQUEST_ID'] ?? '', $_SERVER['HTTP_X_SIGNATURE'] ?? '');
    http_response_code(200); echo '{"received":true}';
} catch (Throwable $e) {
    $invalid = $e->getMessage() === 'webhook_signature_invalid';
    http_response_code($invalid ? 401 : 503);
    echo $invalid ? '{"error":"signature_invalid"}' : '{"error":"temporarily_unavailable"}';
}
