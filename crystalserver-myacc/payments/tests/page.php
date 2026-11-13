<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../bootstrap.php';
use Crystal\Payments\{Catalog, PaymentService, PageController};
$config = require ($argv[1] ?? '/tmp/crystal-payments-test/config.php');
if (!str_contains($config['db_dsn'], '/tmp/crystal-payments-test/') || !str_contains($config['db_dsn'], 'dbname=payments_test')) {
    throw new RuntimeException('synthetic_database_required');
}
$db = new PDO($config['db_dsn'], $config['db_user'], $config['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("INSERT INTO accounts(id,name,password,email) VALUES(99401,'payments-page-a','',''),(99402,'payments-page-b','','') ON DUPLICATE KEY UPDATE name=VALUES(name)");
$service = new PaymentService($db, array_replace($config, ['sales_enabled' => true]));
$gatewayCalls = 0;
$controller = new PageController($service, function (string $publicId) use (&$gatewayCalls): array { ++$gatewayCalls; return []; });
$session = [];
$checks = 0;
$check = function (bool $condition, string $message) use (&$checks): void { if (!$condition) throw new RuntimeException($message); ++$checks; };
$view = $controller->view(99401, [], 'GET', $session, true);
$check(count($view['catalog']) === 12, 'exact twelve packages');
$before = (int)$db->query('SELECT COUNT(*) FROM myaac_payment_orders WHERE account_id=99401')->fetchColumn();
$bad = $controller->view(99401, ['csrf' => 'invalid', 'product_id' => 'coins_100', 'idempotency_key' => $view['idempotency']], 'POST', $session, true);
$check($bad['error'] !== null && $gatewayCalls === 0, 'csrf rejection');
$check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_orders WHERE account_id=99401')->fetchColumn() === $before, 'csrf no order');
$post = ['csrf' => $view['csrf'], 'idempotency_key' => $view['idempotency'], 'product_id' => 'coins_100', 'account_id' => 99402, 'amount_cents' => 1, 'quantity' => 27500];
$created = $controller->view(99401, $post, 'POST', $session, true);
$order = $created['order'];
$check($order !== null && $order['account_id'] === 99401 && $order['amount_cents'] === 1000 && $order['quantity'] === 100, 'ignore client account price benefit');
$repeat = $controller->view(99401, $post, 'POST', $session, true);
$check($repeat['order']['public_id'] === $order['public_id'], 'double submit same order');
$check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_orders WHERE account_id=99401')->fetchColumn() === $before + 1, 'double submit no duplicate');
$foreign = $controller->view(99402, ['order' => $order['public_id']], 'GET', $session, true);
$check($foreign['order'] === null && $foreign['error'] !== null, 'other account cannot read order');
$anonymous = $controller->view(0, $post, 'POST', $session, true);
$check($anonymous['order'] === null && !$anonymous['logged'], 'session authentication required');
$fakeReturn = $controller->view(99401, ['order' => $order['public_id'], 'status' => 'approved', 'payment_id' => 'attacker'], 'GET', $session, true);
$check($fakeReturn['order']['delivery_status'] === 'not_ready', 'return cannot grant');
$check($created['redirect_url'] === null, 'unfinished checkout cannot redirect');
$checkoutUrl = 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=synthetic';
$readyController = new PageController($service, function (string $publicId) use ($db, $checkoutUrl): array {
    $q = $db->prepare("UPDATE myaac_payment_orders SET checkout_state='ready', checkout_url=? WHERE public_id=?");
    $q->execute([$checkoutUrl, $publicId]);
    return [];
});
$ready = $readyController->view(99401, $post, 'POST', $session, true);
$check($ready['redirect_url'] === $checkoutUrl && $ready['order']['public_id'] === $order['public_id'], 'successful checkout redirects using the existing order');
$check((int)$db->query('SELECT COUNT(*) FROM myaac_payment_orders WHERE account_id=99401')->fetchColumn() === $before + 1, 'ready checkout retry creates no duplicate order');
$consult = $readyController->view(99401, ['order' => $order['public_id']], 'GET', $session, true);
$check($consult['redirect_url'] === null, 'history consultation stays on the order page');
$q = $db->prepare("UPDATE myaac_payment_orders SET checkout_state='uncertain' WHERE public_id=?");
$q->execute([$order['public_id']]);
$check($controller->view(99401, $post, 'POST', $session, true)['redirect_url'] === null, 'uncertain checkout cannot redirect');

// Render with the bundled Twig runtime, without MyAAC production bootstrap.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Twig\\')) {
        $file = dirname(__DIR__, 2) . '/system/libs/' . str_replace('\\', '/', $class) . '.php';
        if (is_file($file)) require $file;
    }
});
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(dirname(__DIR__, 2) . '/system/templates'), ['strict_variables' => true]);
$render = function (array $state) use ($twig): string {
    return $twig->render('payments.html.twig', $state + ['payments_link' => '/?subtopic=payments', 'login_link' => '/?subtopic=accountmanagement']);
};
$disabled = $controller->view(99401, [], 'GET', $session, false);
$html = $render($disabled);
$document = new DOMDocument();
$previousErrors = libxml_use_internal_errors(true);
$document->loadHTML($html, LIBXML_NONET);
libxml_clear_errors(); libxml_use_internal_errors($previousErrors);
$xpath = new DOMXPath($document);
$cards = '//form[contains(concat(" ",normalize-space(@class)," ")," payment-card ")]';
$check($xpath->query($cards)->length === 12 && $xpath->query($cards . '//button[@disabled]')->length === 12, 'catalog and disabled state rendered');
$check(str_contains($html, 'minmax(180px,1fr)') && str_contains($html, 'overflow-x:auto'), 'responsive catalog/history layout');
$pending = $render($fakeReturn);
$check(str_contains($pending, '?subtopic=payments&amp;order=' . $order['public_id']), 'history and refresh links use the explicit payment route');
$check(str_contains($render($ready), htmlspecialchars($checkoutUrl, ENT_QUOTES)), 'checkout link remains available as fallback');
$check(str_contains($pending, 'Aguardando confirmação') && !str_contains($pending, 'Benefício entregue'), 'pending truthful render');
$fakeReturn['order']['financial_status'] = 'approved';
$check(str_contains($render($fakeReturn), 'entrega em processamento'), 'approved distinct delivery');
$fakeReturn['order']['delivery_status'] = 'delivered';
$check(str_contains($render($fakeReturn), 'Benefício entregue'), 'delivered render');
$fakeReturn['order']['checkout_state'] = 'manual_review';
$check(str_contains($render($fakeReturn), 'Benefício entregue'), 'late approval resolves checkout uncertainty');
$fakeReturn['order']['review_reason'] = 'financial_review';
$check(str_contains($render($fakeReturn), 'Em revisão'), 'review visible after delivered');
$fakeReturn['error'] = '<script>attack()</script>';
$check(!str_contains($render($fakeReturn), '<script>attack()'), 'escaped error output');
file_put_contents('/tmp/crystal-payments-test/catalog-preview.html', $html);
echo "Page checks: $checks passed; Twig HTML rendered.\n";
