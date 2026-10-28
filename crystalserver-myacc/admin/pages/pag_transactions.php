<?php
/** Payment order report. Access is restricted by the admin router. */
defined('MYAAC') or die('Direct access not allowed!');
global $db, $twig;

$title = 'Transações — Mercado Pago';
$environment = $_GET['environment'] ?? 'production';
if (!is_string($environment) || !in_array($environment, ['production', 'test', 'all'], true)) {
    $environment = 'production';
}
$requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$currentPage = $requestedPage === false ? 1 : $requestedPage;
$pageSize = 50;
$orders = [];
$total = 0;
$totalPages = 1;
$available = $db->hasTable('myaac_payment_orders');

if ($available) {
    $where = $environment === 'all' ? '' : ' WHERE o.environment = ?';
    $parameters = $environment === 'all' ? [] : [$environment];
    $countQuery = $db->prepare('SELECT COUNT(*) FROM myaac_payment_orders o' . $where);
    $countQuery->execute($parameters);
    $total = (int)$countQuery->fetchColumn();
    $totalPages = max(1, (int)ceil($total / $pageSize));
    $currentPage = min($currentPage, $totalPages);
    $offset = ($currentPage - 1) * $pageSize;

    $query = $db->prepare(
        'SELECT o.id, o.public_id, o.account_id, a.name AS account_name, o.environment,
                o.product_type, o.quantity, o.amount_cents, o.currency,
                o.financial_status, o.delivery_status, o.checkout_state, o.created_at
         FROM myaac_payment_orders o
         LEFT JOIN accounts a ON a.id = o.account_id' . $where .
        ' ORDER BY o.id DESC LIMIT ' . $pageSize . ' OFFSET ' . $offset
    );
    $query->execute($parameters);
    $orders = $query->fetchAll(PDO::FETCH_ASSOC);
}

$base = '?p=pag_transactions&environment=' . rawurlencode($environment);
$twig->display('admin.payment-transactions.html.twig', [
    'available' => $available,
    'orders' => $orders,
    'total' => $total,
    'environment' => $environment,
    'current_page' => $currentPage,
    'total_pages' => $totalPages,
    'previous_url' => $currentPage > 1 ? $base . '&page=' . ($currentPage - 1) : null,
    'next_url' => $currentPage < $totalPages ? $base . '&page=' . ($currentPage + 1) : null,
]);
