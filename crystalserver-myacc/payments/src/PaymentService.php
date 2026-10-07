<?php
declare(strict_types=1);
namespace Crystal\Payments;

use PDO;

final class PaymentService
{
    private array $options;
    public function __construct(private PDO $db, array $options)
    {
        $this->options = $options + ['environment'=>'test','receiver_id'=>'','sales_enabled'=>false,'clock'=>static fn(): int => time()];
        if (!in_array($this->options['environment'],['test','production'],true)
            || !is_string($this->options['receiver_id'])
            || strlen($this->options['receiver_id']) > 128
            || ($this->options['receiver_id'] !== '' && !preg_match('/^[A-Za-z0-9_-]+$/D',$this->options['receiver_id']))
            || !is_callable($this->options['clock'])) throw new \DomainException('invalid_configuration');
        if ($this->options['sales_enabled'] === true && $this->options['receiver_id'] === '') throw new \DomainException('invalid_configuration');
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    }
    private function now(): int { return (int)($this->options['clock'])(); }
    private function execute(string $sql, array $values = []): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
    private function publicOrder(array $row): array
    {
        unset($row['idempotency_key'],$row['preference_id']);
        foreach (['id','account_id','quantity','amount_cents','catalog_version','created_at','expires_at','updated_at'] as $key) $row[$key] = (int)$row[$key];
        return $row;
    }
    public function createOrder(int $accountId, string $productId, string $idempotencyKey): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$idempotencyKey)) throw new \DomainException('invalid_idempotency_key');
        $product = Catalog::get($productId);
        return AccountWriter::transaction($this->db,function () use ($accountId,$product,$productId,$idempotencyKey) {
            // Serialize local idempotency and block unlimited VIP before checkout.
            $account = AccountWriter::lock($this->db,$accountId);
            $existing = $this->execute('SELECT * FROM myaac_payment_orders WHERE account_id=? AND environment=? AND idempotency_key=?',[$accountId,$this->options['environment'],$idempotencyKey])->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($existing['product_id'] !== $productId) throw new \DomainException('idempotency_conflict');
                return $this->publicOrder($existing);
            }
            if ($this->options['sales_enabled'] !== true) throw new \DomainException('sales_disabled');
            if ($product['product_type'] === 'vip' && (int)$account['premdays'] === AccountWriter::UNLIMITED) throw new \DomainException('unlimited_vip');
            $now = $this->now();
            $publicId = bin2hex(random_bytes(16));
            $this->execute('INSERT INTO myaac_payment_orders(public_id,account_id,environment,product_id,product_type,quantity,amount_cents,currency,catalog_version,idempotency_key,created_at,expires_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$publicId,$accountId,$this->options['environment'],$productId,$product['product_type'],$product['quantity'],$product['amount_cents'],$product['currency'],$product['catalog_version'],$idempotencyKey,$now,$now+86400,$now]);
            return $this->getOrder($accountId,$publicId);
        });
    }
    public function getOrder(int $accountId,string $publicId): ?array
    {
        $row = $this->execute('SELECT * FROM myaac_payment_orders WHERE account_id=? AND environment=? AND public_id=?',[$accountId,$this->options['environment'],$publicId])->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->publicOrder($row) : null;
    }
    public function listOrders(int $accountId,int $limit=20): array
    {
        $limit = max(1,min(100,$limit));
        return array_map(fn($row) => $this->publicOrder($row),$this->execute("SELECT * FROM myaac_payment_orders WHERE account_id=? AND environment=? ORDER BY id DESC LIMIT $limit",[$accountId,$this->options['environment']])->fetchAll(PDO::FETCH_ASSOC));
    }
    public function applyVerifiedPayment(array $payment): array
    {
        foreach (['provider','environment','external_id','order_public_id','receiver_id','amount_cents','currency','status','provider_updated_at'] as $key) if (!array_key_exists($key,$payment)) throw new \DomainException('invalid_payment');
        if ($payment['provider'] !== 'mercadopago' || $payment['environment'] !== $this->options['environment'] || !is_string($payment['external_id']) || !preg_match('/^[0-9]{1,128}$/D',$payment['external_id']) || !is_string($payment['order_public_id']) || !preg_match('/^[a-f0-9]{32}$/D',$payment['order_public_id'])) throw new \DomainException('invalid_payment_identity');
        if ((string)$payment['receiver_id'] !== (string)$this->options['receiver_id'] || $this->options['receiver_id'] === '') throw new \DomainException('receiver_mismatch');
        if (!is_int($payment['amount_cents']) || !is_int($payment['provider_updated_at']) || $payment['provider_updated_at'] < 0 || !in_array($payment['status'],['pending','approved','rejected','cancelled','refunded','charged_back'],true)) throw new \DomainException('invalid_payment');
        $payment['refunded_cents'] ??= 0;
        if (!is_int($payment['refunded_cents']) || $payment['refunded_cents'] < 0 || $payment['refunded_cents'] > $payment['amount_cents']) throw new \DomainException('invalid_refund');
        return AccountWriter::transaction($this->db,function () use ($payment) {
            $order = $this->execute('SELECT * FROM myaac_payment_orders WHERE public_id=? AND environment=? FOR UPDATE',[$payment['order_public_id'],$this->options['environment']])->fetch(PDO::FETCH_ASSOC);
            if (!$order) throw new \DomainException('order_not_found');
            if ((int)$order['amount_cents'] !== $payment['amount_cents'] || $order['currency'] !== $payment['currency']) throw new \DomainException('payment_amount_mismatch');
            $now = $this->now();
            $this->execute('INSERT INTO myaac_provider_payments(provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,refunded_cents,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$payment['provider'],$payment['environment'],$payment['external_id'],$order['id'],(string)$payment['receiver_id'],$payment['amount_cents'],$payment['currency'],$payment['status'],$payment['provider_updated_at'],$payment['refunded_cents'],$now,$now]);
            $stored = $this->execute('SELECT * FROM myaac_provider_payments WHERE provider=? AND environment=? AND external_id=? FOR UPDATE',[$payment['provider'],$payment['environment'],$payment['external_id']])->fetch(PDO::FETCH_ASSOC);
            if ((int)$stored['order_id'] !== (int)$order['id']) throw new \DomainException('payment_order_mismatch');
            if ($payment['provider_updated_at'] < (int)$stored['provider_updated_at'] || (in_array($stored['status'],['refunded','charged_back'],true) && !in_array($payment['status'],['refunded','charged_back'],true))) return $this->getOrder((int)$order['account_id'],$order['public_id']);
            if ($payment['provider_updated_at'] === (int)$stored['provider_updated_at'] && ($payment['status'] !== $stored['status'] || $payment['refunded_cents'] !== (int)$stored['refunded_cents'])) throw new \DomainException('payment_version_conflict');
            $this->execute('UPDATE myaac_provider_payments SET status=?,provider_updated_at=?,refunded_cents=?,updated_at=? WHERE id=?',[$payment['status'],$payment['provider_updated_at'],$payment['refunded_cents'],$now,$stored['id']]);
            $delivery = $this->execute('SELECT * FROM myaac_payment_deliveries WHERE order_id=?',[$order['id']])->fetch(PDO::FETCH_ASSOC);
            $review = $payment['refunded_cents'] > 0 || in_array($payment['status'],['refunded','charged_back'],true);
            if ($review) {
                $this->execute('UPDATE myaac_provider_payments SET review_reason=? WHERE id=?',['financial_review',$stored['id']]);
                $this->execute('UPDATE myaac_payment_orders SET financial_status=?,delivery_status=?,review_reason=?,updated_at=? WHERE id=?',[$delivery && (int)$delivery['payment_id'] !== (int)$stored['id'] ? $order['financial_status'] : $payment['status'],$delivery ? 'delivered':'manual_review','financial_review',$now,$order['id']]);
            } elseif ($payment['status'] === 'approved') {
                if ($delivery) {
                    if ((int)$delivery['payment_id'] !== (int)$stored['id']) {
                        $this->execute('UPDATE myaac_provider_payments SET review_reason=? WHERE id=?',['excess_payment',$stored['id']]);
                        $this->execute('UPDATE myaac_payment_orders SET review_reason=?,updated_at=? WHERE id=?',['excess_payment',$now,$order['id']]);
                    }
                } elseif ($order['review_reason'] !== null) {
                    $this->execute('UPDATE myaac_payment_orders SET delivery_status=?,updated_at=? WHERE id=?',['manual_review',$now,$order['id']]);
                } else {
                    try {
                        // Benefits, ledger and outbox commit in the same transaction.
                        [$before,$after] = $order['product_type'] === 'coins'
                            ? AccountWriter::changeCoins($this->db,(int)$order['account_id'],'coins_transferable',(int)$order['quantity'],'Payment ' . $order['public_id'])
                            : AccountWriter::addPremiumDays($this->db,(int)$order['account_id'],(int)$order['quantity'],$now);
                    } catch (\DomainException $error) {
                        if (!in_array($error->getMessage(),['unlimited_vip','coin_limit','premium_limit'],true)) throw $error;
                        $this->execute('UPDATE myaac_payment_orders SET financial_status=?,delivery_status=?,review_reason=?,updated_at=? WHERE id=?',['approved','manual_review',$error->getMessage(),$now,$order['id']]);
                        return $this->getOrder((int)$order['account_id'],$order['public_id']);
                    }
                    if (isset($this->options['after_benefit'])) ($this->options['after_benefit'])();
                    $this->execute('INSERT INTO myaac_payment_deliveries(order_id,payment_id,product_type,quantity,balance_before,balance_after,delivered_at) VALUES(?,?,?,?,?,?,?)',[$order['id'],$stored['id'],$order['product_type'],$order['quantity'],$before,$after,$now]);
                    $this->execute('INSERT INTO myaac_payment_outbox(account_id,order_id,created_at) VALUES(?,?,?)',[$order['account_id'],$order['id'],$now]);
                    $this->execute('UPDATE myaac_payment_orders SET financial_status=?,delivery_status=?,updated_at=? WHERE id=?',['approved','delivered',$now,$order['id']]);
                }
            } elseif (!$delivery && $order['review_reason'] === null && !($order['financial_status'] === 'expired' && $payment['status'] === 'pending')) {
                $this->execute('UPDATE myaac_payment_orders SET financial_status=?,updated_at=? WHERE id=?',[$payment['status'],$now,$order['id']]);
            }
            return $this->getOrder((int)$order['account_id'],$order['public_id']);
        });
    }
}
