<?php
defined('MYAAC') or die('Direct access not allowed!');
global $twig, $logged, $account_logged;
require_once BASE . 'payments/bootstrap.php';

use Crystal\Payments\PageController;
use Crystal\Payments\Runtime;
use Crystal\Payments\PaymentService;
use Crystal\Payments\MercadoPago;
use Crystal\Payments\RecoveryWorker;

$service = null;
$checkout = null;
$salesEnabled = false;
try {
    $paymentConfig = Runtime::config();
    $paymentDb = Runtime::database($paymentConfig);
    $service = new PaymentService($paymentDb, $paymentConfig);
    $salesEnabled = ($paymentConfig['sales_enabled'] ?? false) === true;
    $worker = new RecoveryWorker($paymentDb, $service, new MercadoPago($paymentConfig), $paymentConfig);
    $checkout = static function (string $publicId) use ($worker): array { return $worker->checkout($publicId); };
} catch (Throwable $error) {
    // Catalog remains available while checkout is disabled or unavailable.
}
$accountId = $logged && $account_logged && $account_logged->isLoaded() ? (int) $account_logged->getId() : 0;
$input = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET;
$view = (new PageController($service, $checkout))->view($accountId, $input, $_SERVER['REQUEST_METHOD'] ?? 'GET', $_SESSION, $salesEnabled);
// The short ?payments route cannot be combined with &order=... in MyAAC.
$view['payments_link'] = BASE_URL . '?subtopic=payments';
$view['login_link'] = getLink('accountmanagement');
if ($view['redirect_url'] !== null) {
    header('Location: ' . $view['redirect_url'], true, 303);
    exit;
}
// Production Twig caches survive deployments. Refresh the purchase form when
// its contract fields change, including the required campaign offer revision.
$twig->enableAutoReload();
echo $twig->render('payments.html.twig', $view);
