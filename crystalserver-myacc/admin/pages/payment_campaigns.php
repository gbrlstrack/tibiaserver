<?php
defined('MYAAC') or die('Direct access not allowed!');
global $twig, $account_logged;
$title = 'Campanhas de compras';
require_once dirname(__DIR__, 2) . '/payments/bootstrap.php';
try {
    $campaignConfig = \Crystal\Payments\Runtime::config();
    $actorId = isset($account_logged) ? (int)$account_logged->getId() : 0;
    // Authorize before connecting or reading campaign data, including GET requests.
    if (!is_int($campaignConfig['campaign_admin_account_id'] ?? null) || $campaignConfig['campaign_admin_account_id'] <= 0) {
        http_response_code(503);
        echo 'O acesso administrativo às campanhas ainda não foi configurado. É necessário vincular o ID da conta autorizada na configuração privada.';
        return;
    }
    if (!is_int($campaignConfig['campaign_admin_account_id'] ?? null) || $actorId <= 0 || $actorId !== $campaignConfig['campaign_admin_account_id']) {
        http_response_code(403);
        echo 'Acesso restrito à conta de Strack configurada para campanhas.';
        return;
    }
    $controller = new \Crystal\Payments\CampaignAdminController(\Crystal\Payments\Runtime::database($campaignConfig), $campaignConfig);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $view = $controller->handle($method, $method === 'POST' ? $_POST : $_GET, $actorId, $_SESSION);
    // Production Twig does not refresh compiled templates. Keep this admin view current
    // without changing the shared cache policy for the rest of the site.
    $campaignTwig = clone $twig;
    $campaignTwig->setCache(false);
    $campaignTwig->display('admin.payment-campaigns.html.twig', $view);
} catch (\Throwable $error) {
    echo 'Campanhas indisponíveis. Verifique a configuração e a instalação.';
}
