<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$reference = $argv[1] ?? '';
if (!preg_match('/^(?:[a-f0-9]{32}|[0-9]{1,64})$/D', $reference)) {
    fwrite(STDERR, "Uso: php payments/bin/inspect-campaign-order.php CODIGO_DO_PEDIDO_OU_ID_DO_PAGAMENTO\nConsulta somente leitura; não concede benefícios nem ativa campanhas.\n");
    exit(2);
}
require dirname(__DIR__).'/bootstrap.php';
use Crystal\Payments\{Runtime, CampaignMath};
if (!getenv('PAYMENT_CONFIG_FILE')) putenv('PAYMENT_CONFIG_FILE=/home/tibiaserver/payments.php');
try {
    $options = Runtime::config();
    if (!is_int($options['campaign_admin_account_id'] ?? null) || $options['campaign_admin_account_id'] <= 0) throw new DomainException('administrator_not_configured');
    $db = Runtime::database($options);
    $db->exec('SET TRANSACTION READ ONLY');
    $db->beginTransaction();
    $read = static function(string $sql, array $values = []) use ($db): array {
        $q = $db->prepare($sql); $q->execute($values); return $q->fetchAll(PDO::FETCH_ASSOC);
    };
    $orders = $read('SELECT o.id,o.public_id,o.account_id,o.product_id,o.product_type,o.quantity,o.amount_cents,o.currency,o.financial_status,o.delivery_status,o.review_reason,o.created_at,o.expires_at FROM myaac_payment_orders o WHERE o.environment=? AND (o.public_id=? OR EXISTS (SELECT 1 FROM myaac_provider_payments p WHERE p.order_id=o.id AND p.environment=o.environment AND p.external_id=?)) LIMIT 2', [$options['environment'],$reference,$reference]);
    if (count($orders) !== 1) throw new DomainException(count($orders) ? 'ambiguous_reference' : 'order_not_found');
    $order = $orders[0]; $id = $order['id'];
    $snapshot = $read('SELECT campaign_id,campaign_revision,campaign_name,original_quantity,multiplier,bonus_quantity,total_quantity,restitution_enabled,launch_id,approval_deadline,created_at FROM myaac_payment_campaign_order_snapshots WHERE order_id=?', [$id]);
    $payments = $read('SELECT id,external_id,status,amount_cents,refunded_cents,provider_approved_at,created_at FROM myaac_provider_payments WHERE order_id=? AND environment=? ORDER BY id', [$id,$options['environment']]);
    $deliveries = $read('SELECT payment_id,product_type,quantity,delivered_at FROM myaac_payment_deliveries WHERE order_id=? ORDER BY id', [$id]);
    $rights = $read('SELECT id,launch_id,product_type,quantity,state,review_reason FROM myaac_payment_rights WHERE order_id=? ORDER BY id', [$id]);
    $compensations = $read('SELECT c.id,c.case_id,c.account_id,c.product_type,c.quantity,c.created_at FROM myaac_payment_compensations c JOIN myaac_payment_review_cases r ON r.id=c.case_id WHERE r.order_id=? AND r.environment=? ORDER BY c.id', [$id,$options['environment']]);
    $reviews = $read('SELECT id,reason,state,resolution FROM myaac_payment_review_cases WHERE order_id=? AND environment=? ORDER BY id', [$id,$options['environment']]);
    $campaigns = $read('SELECT c.public_id,c.name,c.state,c.current_revision,r.starts_at,r.ends_at,r.timezone,r.multiplier,r.restitution_enabled,r.launch_id FROM myaac_payment_campaigns c JOIN myaac_payment_campaign_revisions r ON r.campaign_id=c.id AND r.revision=c.current_revision JOIN myaac_payment_campaign_products p ON p.campaign_id=c.id AND p.revision=c.current_revision WHERE c.environment=? AND p.product_id=? ORDER BY c.id DESC LIMIT 50', [$options['environment'],$order['product_id']]);
    $now = (int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
    foreach ($campaigns as &$campaign) $campaign['effective_state'] = CampaignMath::effective($campaign['state'],(int)$campaign['starts_at'],$campaign['ends_at'] === null ? null : (int)$campaign['ends_at'],$now);
    unset($campaign);
    $report = ['read_only'=>true,'observed_at'=>$now,'current_configuration'=>['environment'=>$options['environment'],'campaigns_enabled'=>$options['campaigns_enabled']??false,'sales_enabled'=>$options['sales_enabled']??false],
        'order'=>$order,'contract_snapshot'=>$snapshot[0]??null,'payments'=>$payments,'original_deliveries'=>$deliveries,'launch_rights'=>$rights,'compensations'=>$compensations,'review_cases'=>$reviews,'current_campaigns_for_product'=>$campaigns];
    $db->rollBack();
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    $code = $error instanceof DomainException ? $error->getMessage() : 'database_inspection_unavailable';
    fwrite(STDERR, 'Strack, consulta não concluída: '.$code.'. Nenhuma alteração foi executada.'.PHP_EOL); exit(1);
}
