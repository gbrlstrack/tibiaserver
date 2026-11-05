<?php
declare(strict_types=1);
namespace Crystal\Payments;

use PDO;

final class PaymentService
{
    private array $options;
    private bool $campaignSchemaReady = false;
    private bool $operationsSchemaReady = false;
    public function __construct(private PDO $db, array $options)
    {
        $this->options = $options + ['environment'=>'test','receiver_id'=>'','sales_enabled'=>false,'clock'=>static fn(): int => time()];
        if (!in_array($this->options['environment'],['test','production'],true)
            || !is_string($this->options['receiver_id'])
            || strlen($this->options['receiver_id']) > 128
            || ($this->options['receiver_id'] !== '' && !preg_match('/^[A-Za-z0-9_-]+$/D',$this->options['receiver_id']))
            || !is_callable($this->options['clock'])) throw new \DomainException('invalid_configuration');
        if (!is_bool($this->options['campaigns_enabled'] ?? false)) throw new \DomainException('invalid_configuration');
        if ($this->options['sales_enabled'] === true && $this->options['receiver_id'] === '') throw new \DomainException('invalid_configuration');
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        require_once dirname(__DIR__) . '/bootstrap.php';
        $exists = $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='myaac_payment_schema'")->fetchColumn();
        $version=$exists?(int)$db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn():0;
        $this->campaignSchemaReady=$version>=3;
        $this->operationsSchemaReady=$version>=4;
        if (($this->options['campaigns_enabled'] ?? false) === true && !$this->campaignSchemaReady) throw new \DomainException('campaigns_schema_missing');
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
        if ($this->campaignSchemaReady) {
            $snapshot = $this->snapshot((int)$row['id']);
            if ($snapshot) {
                foreach (['original_quantity','multiplier','bonus_quantity','total_quantity','approval_seconds','approval_deadline','policy_version'] as $key) $row[$key] = (int)$snapshot[$key];
                foreach (['campaign_id','campaign_revision','campaign_name','launch_id','offer_revision'] as $key) $row[$key] = $snapshot[$key];
                $row['restitution_enabled'] = (bool)$snapshot['restitution_enabled'];
                $row['timezone'] = 'UTC';
                if ($snapshot['campaign_id'] !== null) {
                    $zone = $this->execute('SELECT timezone FROM myaac_payment_campaign_revisions WHERE campaign_id=? AND revision=?',[$snapshot['campaign_id'],$snapshot['campaign_revision']])->fetchColumn();
                    if ($zone) $row['timezone'] = $zone;
                }
                $right = $this->execute('SELECT r.state,r.quantity,x.delivered_at,x.benefit_starts_at,x.benefit_expires_at FROM myaac_payment_rights r LEFT JOIN myaac_payment_restitutions x ON x.right_id=r.id WHERE r.order_id=?',[$row['id']])->fetch(PDO::FETCH_ASSOC);
                $row['restitution_state'] = $right['state'] ?? ($row['restitution_enabled'] ? 'awaiting_payment' : null);
                $row['restitution_quantity'] = (int)($right['quantity'] ?? ($row['restitution_enabled'] ? $row['total_quantity'] : 0));
                $row['restitution_delivered_at'] = isset($right['delivered_at']) ? (int)$right['delivered_at'] : null;
                $row['benefit_starts_at'] = isset($right['benefit_starts_at']) ? (int)$right['benefit_starts_at'] : null;
                $row['benefit_expires_at'] = isset($right['benefit_expires_at']) ? (int)$right['benefit_expires_at'] : null;
            }
            $case = $this->execute("SELECT id,state,resolution FROM myaac_payment_review_cases WHERE order_id=? ORDER BY (state='open') DESC,id DESC LIMIT 1",[$row['id']])->fetch(PDO::FETCH_ASSOC);
            $row['support_case_id'] = $case ? (int)$case['id'] : null;
            $row['support_case_state'] = $case['state'] ?? null;
            $row['support_case_resolution'] = $case['resolution'] ?? null;
        }
        return $row;
    }
    private function snapshot(int $orderId): array
    {
        if (!$this->campaignSchemaReady) return [];
        return $this->execute('SELECT * FROM myaac_payment_campaign_order_snapshots WHERE order_id=?',[$orderId])->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    private function lockEnvironment(): array
    {
        if (!$this->campaignSchemaReady) return [];
        $row = $this->execute('SELECT * FROM myaac_payment_campaign_environments WHERE environment=? FOR UPDATE',[$this->options['environment']])->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new \DomainException('campaigns_schema_missing');
        return $row;
    }
    private function entitlements(): EntitlementService
    {
        return new EntitlementService($this->db,$this->options + ['resume_original'=>fn(int $orderId,int $paymentId): array => $this->resumeOriginal($orderId,$paymentId)]);
    }
    public function setPaymentRefresher(callable $refresh): void
    {
        $this->options['refresh_payment'] = $refresh;
    }
    public function offers(): array
    {
        return ($this->options['campaigns_enabled'] ?? false) === true
            ? (new CampaignService($this->db,$this->options))->offers() : Catalog::all();
    }
    public function createOrder(int $accountId, string $productId, string $idempotencyKey, ?string $offerRevision = null): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$idempotencyKey)) throw new \DomainException('invalid_idempotency_key');
        $product = Catalog::get($productId);
        return AccountWriter::transaction($this->db,function () use ($accountId,$product,$productId,$idempotencyKey,$offerRevision) {
            $environment = $this->lockEnvironment();
            // The environment serializes all new creators on schema v3. On the
            // legacy schema retain the original per-account idempotency lock.
            $account = $this->campaignSchemaReady ? null : AccountWriter::lock($this->db,$accountId);
            $existing = $this->execute('SELECT * FROM myaac_payment_orders WHERE account_id=? AND environment=? AND idempotency_key=?',[$accountId,$this->options['environment'],$idempotencyKey])->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($existing['product_id'] !== $productId) throw new \DomainException('idempotency_conflict');
                return $this->publicOrder($existing);
            }
            if ($this->options['sales_enabled'] !== true || ($environment && (int)$environment['sales_enabled'] !== 1)) throw new \DomainException('sales_disabled');
            $offer = ($this->options['campaigns_enabled'] ?? false) === true
                ? (new CampaignService($this->db,$this->options))->selectForOrder($productId,$offerRevision) : null;
            $account ??= AccountWriter::lock($this->db,$accountId);
            if ($product['product_type'] === 'vip' && (int)$account['premdays'] === AccountWriter::UNLIMITED) throw new \DomainException('unlimited_vip');
            $now = $offer['created_at'] ?? $this->now();
            $deadline = $offer['approval_deadline'] ?? $now+86400;
            $quantity = $offer['total_quantity'] ?? $product['quantity'];
            $publicId = bin2hex(random_bytes(16));
            $this->execute('INSERT INTO myaac_payment_orders(public_id,account_id,environment,product_id,product_type,quantity,amount_cents,currency,catalog_version,idempotency_key,created_at,expires_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$publicId,$accountId,$this->options['environment'],$productId,$product['product_type'],$quantity,$product['amount_cents'],$product['currency'],$product['catalog_version'],$idempotencyKey,$now,$deadline,$now]);
            if ($offer) {
                $orderId = (int)$this->db->lastInsertId();
                $this->execute('INSERT INTO myaac_payment_campaign_order_snapshots(order_id,campaign_id,campaign_revision,campaign_name,offer_revision,original_quantity,multiplier,bonus_quantity,total_quantity,restitution_enabled,launch_id,approval_seconds,approval_deadline,policy_version,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$orderId,$offer['campaign_id'],$offer['campaign_revision'],$offer['campaign_name'],$offer['offer_revision'],$offer['original_quantity'],$offer['multiplier'],$offer['bonus_quantity'],$quantity,(int)$offer['restitution_enabled'],$offer['launch_id'],$offer['approval_seconds'],$deadline,$offer['policy_version'],$now]);
                (new CampaignAudit($this->db,$this->options['environment']))->event('order_created',['order_id'=>$orderId,'campaign_id'=>$offer['campaign_id'],'correlation_id'=>$publicId],[],['quantity'=>$quantity,'amount_cents'=>$product['amount_cents'],'offer_revision'=>$offer['offer_revision']],'contract_snapshot');
            }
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
        $started = hrtime(true);
        try {
            $result = $this->applyPayment($payment);
            $this->recordAttempt($payment,'processed',null,$started);
            return $result;
        } catch (\Throwable $error) {
            if ($this->operationsSchemaReady && $error instanceof \DomainException && $error->getMessage()==='payment_amount_mismatch') $this->quarantinePayment($payment);
            $code = $error instanceof \DomainException ? $error->getMessage() : ($error instanceof \PDOException ? 'database_failure' : 'infrastructure_failure');
            $this->recordAttempt($payment,'failed',$code,$started);
            throw $error;
        }
    }
    /** Re-query callbacks may retain a verified discrepancy for manual compensation. */
    public function refreshVerifiedPayment(array $payment): void
    {
        try { $this->applyVerifiedPayment($payment); }
        catch (\DomainException $error) {
            if (!$this->operationsSchemaReady || $error->getMessage()!=='payment_amount_mismatch') throw $error;
            // applyVerifiedPayment stored the observation and case atomically.
        }
    }
    private function quarantinePayment(array $payment): void
    {
        AccountWriter::transaction($this->db,function() use($payment): void {
            $this->lockEnvironment();
            $order=$this->execute('SELECT * FROM myaac_payment_orders WHERE public_id=? AND environment=? FOR UPDATE',[$payment['order_public_id'],$this->options['environment']])->fetch(PDO::FETCH_ASSOC);
            if (!$order) throw new \DomainException('order_not_found');
            $now=(int)$this->db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
            $evidence=array_intersect_key($payment,array_flip(['provider','environment','external_id','order_public_id','amount_cents','currency','status','provider_approved_at','provider_updated_at','refunded_cents']));
            $evidence+=['expected_amount_cents'=>(int)$order['amount_cents'],'expected_currency'=>$order['currency']];
            $json=CampaignAudit::json($evidence);$hash=hash('sha256',$json);
            if ($this->execute('SELECT id FROM myaac_payment_observations WHERE environment=? AND evidence_hash=?',[$this->options['environment'],$hash])->fetchColumn()) return;
            $this->execute('INSERT INTO myaac_provider_payments(provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,provider_approved_at,refunded_cents,review_reason,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$payment['provider'],$payment['environment'],$payment['external_id'],$order['id'],$payment['receiver_id'],$payment['amount_cents'],$payment['currency'],$payment['status'],$payment['provider_updated_at'],$payment['provider_approved_at']??null,$payment['refunded_cents']??0,'payment_amount_mismatch',$now,$now]);
            $stored=$this->execute('SELECT * FROM myaac_provider_payments WHERE provider=? AND environment=? AND external_id=? FOR UPDATE',[$payment['provider'],$payment['environment'],$payment['external_id']])->fetch(PDO::FETCH_ASSOC);
            $sameOrder=(int)$stored['order_id']===(int)$order['id'];
            if ($sameOrder && $payment['provider_updated_at']<(int)$stored['provider_updated_at']) {
                // Another worker may have persisted newer evidence after the
                // rejecting transaction rolled back. Preserve this old input
                // for investigation without turning it into a current block.
                $this->execute('INSERT INTO myaac_payment_observations(environment,provider,external_id,order_id,payment_id,reason,evidence_json,evidence_hash,observed_at) VALUES(?,?,?,?,?,?,?,?,?)',[$this->options['environment'],$payment['provider'],$payment['external_id'],$order['id'],$stored['id'],'stale_observation',$json,$hash,$now]);
                (new CampaignAudit($this->db,$this->options['environment']))->event('payment_observation_ignored',['order_id'=>(int)$order['id'],'payment_id'=>(int)$stored['id']],[],$evidence,'newer_evidence_already_stored');
                return;
            }
            if ($sameOrder && $stored['review_reason']==='payment_amount_mismatch' && $payment['provider_updated_at']>=(int)$stored['provider_updated_at'] && !(in_array($stored['status'],['refunded','charged_back'],true)&&!in_array($payment['status'],['refunded','charged_back'],true))) {
                $this->execute('UPDATE myaac_provider_payments SET status=?,provider_updated_at=?,provider_approved_at=COALESCE(provider_approved_at,?),refunded_cents=?,updated_at=? WHERE id=?',[$payment['status'],$payment['provider_updated_at'],$payment['provider_approved_at']??null,$payment['refunded_cents']??0,$now,$stored['id']]);
            }
            $reason=$sameOrder?'payment_amount_mismatch':'payment_order_mismatch';
            $this->execute('INSERT INTO myaac_payment_review_cases(environment,order_id,payment_id,reason,evidence_json,case_key,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',[$this->options['environment'],$order['id'],$stored['id'],$reason,$json,'payment:'.$stored['id'].':'.$reason,$now,$now]);
            $caseId=(int)$this->db->lastInsertId();
            $case=$this->execute('SELECT * FROM myaac_payment_review_cases WHERE id=? FOR UPDATE',[$caseId])->fetch(PDO::FETCH_ASSOC);
            $previous=json_decode($case['evidence_json'],true,512,JSON_THROW_ON_ERROR);
            $financialKeys=array_flip(['amount_cents','currency','status','refunded_cents','provider_approved_at','order_public_id']);
            $changed=array_intersect_key($previous,$financialKeys)!==array_intersect_key($evidence,$financialKeys);
            $newer=$payment['provider_updated_at']>(int)($previous['provider_updated_at']??0);
            if ($case['state']==='resolved' && $changed && $newer) {
                $this->execute("UPDATE myaac_payment_review_cases SET state='open',resolution=NULL,resolved_by=NULL,resolved_at=NULL,evidence_json=?,updated_at=? WHERE id=?",[$json,$now,$caseId]);
                (new CampaignAudit($this->db,$this->options['environment']))->event('review_reopened',['order_id'=>(int)$order['id'],'payment_id'=>(int)$stored['id'],'case_id'=>$caseId],$case,$evidence,'new_financial_observation');
            } elseif ($case['state']==='open' && $newer) {
                $this->execute('UPDATE myaac_payment_review_cases SET evidence_json=?,updated_at=? WHERE id=?',[$json,$now,$caseId]);
            }
            $this->execute('INSERT INTO myaac_payment_observations(environment,provider,external_id,order_id,payment_id,case_id,reason,evidence_json,evidence_hash,observed_at) VALUES(?,?,?,?,?,?,?,?,?,?)',[$this->options['environment'],$payment['provider'],$payment['external_id'],$order['id'],$stored['id'],$caseId,$reason,$json,$hash,$now]);
            if ($sameOrder) {
                $this->execute('UPDATE myaac_provider_payments SET review_reason=? WHERE id=?',[$reason,$stored['id']]);
                $this->execute("UPDATE myaac_payment_rights SET state=IF(state='delivered','delivered','blocked'),review_reason=?,updated_at=? WHERE order_id=? AND payment_id=?",[$reason,$now,$order['id'],$stored['id']]);
                $original=$this->execute('SELECT payment_id FROM myaac_payment_deliveries WHERE order_id=?',[$order['id']])->fetchColumn();
                $right=$this->execute('SELECT payment_id,state FROM myaac_payment_rights WHERE order_id=?',[$order['id']])->fetch(PDO::FETCH_ASSOC);
                $delivered=$original || ($right && $right['state']==='delivered');
                $canonical=(int)$original===(int)$stored['id'] || ($right && (int)$right['payment_id']===(int)$stored['id']);
                // A second payment with a wrong amount needs its own decision;
                // it must not invalidate a different legitimate purchase payment.
                $this->execute('UPDATE myaac_payment_orders SET review_reason=?,delivery_status=?,updated_at=? WHERE id=?',[$canonical?$reason:$order['review_reason'],$delivered?'delivered':($canonical||!$right?'manual_review':$order['delivery_status']),$now,$order['id']]);
            }
            (new CampaignAudit($this->db,$this->options['environment']))->event('payment_quarantined',['order_id'=>(int)$order['id'],'payment_id'=>(int)$stored['id'],'case_id'=>$caseId],[],$evidence,$reason);
        });
    }
    private function recordAttempt(array $payment,string $result,?string $code,int $started): void
    {
        if (!$this->campaignSchemaReady) return;
        try {
            $attemptDb = $this->options['attempt_db'] ?? null;
            if ($this->db->inTransaction() && !$attemptDb) return; // The outer operation owns final reporting.
            $order = $payment['order_public_id'] ?? null;
            $external = $payment['external_id'] ?? null;
            if (!is_string($order) || !preg_match('/^[a-f0-9]{32}$/D',$order)) $order=null;
            if (!is_string($external) || !preg_match('/^[0-9]{1,128}$/D',$external)) $external=null;
            (new CampaignAudit($this->db,$this->options['environment'],$attemptDb))->attempt('verified_payment',bin2hex(random_bytes(16)),$result,$code,(int)((hrtime(true)-$started)/1000000),$order,$external);
        } catch (\Throwable $auditUnavailable) {
            error_log('payment_attempt_record_failed');
        }
    }
    private function applyPayment(array $payment): array
    {
        foreach (['provider','environment','external_id','order_public_id','receiver_id','amount_cents','currency','status','provider_updated_at'] as $key) if (!array_key_exists($key,$payment)) throw new \DomainException('invalid_payment');
        if ($payment['provider'] !== 'mercadopago' || $payment['environment'] !== $this->options['environment'] || !is_string($payment['external_id']) || !preg_match('/^[0-9]{1,128}$/D',$payment['external_id']) || !is_string($payment['order_public_id']) || !preg_match('/^[a-f0-9]{32}$/D',$payment['order_public_id'])) throw new \DomainException('invalid_payment_identity');
        if ((string)$payment['receiver_id'] !== (string)$this->options['receiver_id'] || $this->options['receiver_id'] === '') throw new \DomainException('receiver_mismatch');
        if (!is_int($payment['amount_cents']) || $payment['amount_cents']<0 || $payment['amount_cents']>AccountWriter::UINT32_MAX || !is_string($payment['currency']) || !preg_match('/^[A-Z]{3}$/D',$payment['currency']) || !is_int($payment['provider_updated_at']) || $payment['provider_updated_at'] < 0 || !in_array($payment['status'],['pending','approved','rejected','cancelled','refunded','charged_back'],true)) throw new \DomainException('invalid_payment');
        $payment['provider_approved_at'] ??= null;
        if ($payment['provider_approved_at'] !== null && (!is_int($payment['provider_approved_at']) || $payment['provider_approved_at'] < 0)) throw new \DomainException('invalid_approval_date');
        $payment['refunded_cents'] ??= 0;
        if (!is_int($payment['refunded_cents']) || $payment['refunded_cents'] < 0 || $payment['refunded_cents'] > $payment['amount_cents']) throw new \DomainException('invalid_refund');
        return AccountWriter::transaction($this->db,function () use ($payment) {
            $this->lockEnvironment();
            $order = $this->execute('SELECT * FROM myaac_payment_orders WHERE public_id=? AND environment=? FOR UPDATE',[$payment['order_public_id'],$this->options['environment']])->fetch(PDO::FETCH_ASSOC);
            if (!$order) throw new \DomainException('order_not_found');
            if ((int)$order['amount_cents'] !== $payment['amount_cents'] || $order['currency'] !== $payment['currency']) {
                $known=$this->execute('SELECT order_id,provider_updated_at,status FROM myaac_provider_payments WHERE provider=? AND environment=? AND external_id=? FOR UPDATE',[$payment['provider'],$payment['environment'],$payment['external_id']])->fetch(PDO::FETCH_ASSOC);
                if ($known && (int)$known['order_id']===(int)$order['id'] && ($payment['provider_updated_at']<(int)$known['provider_updated_at'] || (in_array($known['status'],['refunded','charged_back'],true)&&!in_array($payment['status'],['refunded','charged_back'],true)))) return $this->getOrder((int)$order['account_id'],$order['public_id']);
                throw new \DomainException('payment_amount_mismatch');
            }
            $snapshot = $this->snapshot((int)$order['id']);
            $now = $snapshot ? (int)$this->db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn() : $this->now();
            $this->execute('INSERT INTO myaac_provider_payments(provider,environment,external_id,order_id,receiver_id,amount_cents,currency,status,provider_updated_at,refunded_cents,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$payment['provider'],$payment['environment'],$payment['external_id'],$order['id'],(string)$payment['receiver_id'],$payment['amount_cents'],$payment['currency'],$payment['status'],$payment['provider_updated_at'],$payment['refunded_cents'],$now,$now]);
            $stored = $this->execute('SELECT * FROM myaac_provider_payments WHERE provider=? AND environment=? AND external_id=? FOR UPDATE',[$payment['provider'],$payment['environment'],$payment['external_id']])->fetch(PDO::FETCH_ASSOC);
            if ((int)$stored['order_id'] !== (int)$order['id']) throw new \DomainException('payment_order_mismatch');
            if ($payment['provider_updated_at'] < (int)$stored['provider_updated_at'] || (in_array($stored['status'],['refunded','charged_back'],true) && !in_array($payment['status'],['refunded','charged_back'],true))) return $this->getOrder((int)$order['account_id'],$order['public_id']);
            if ($payment['provider_updated_at'] === (int)$stored['provider_updated_at'] && ($payment['status'] !== $stored['status'] || $payment['refunded_cents'] !== (int)$stored['refunded_cents'])) throw new \DomainException('payment_version_conflict');
            if (($stored['review_reason'] ?? null)==='payment_amount_mismatch') {
                // Retain immutable evidence in observations; the canonical row
                // reflects the newly verified amount, still requiring review.
                $this->execute('UPDATE myaac_provider_payments SET amount_cents=?,currency=? WHERE id=?',[$payment['amount_cents'],$payment['currency'],$stored['id']]);
            }
            $this->execute('UPDATE myaac_provider_payments SET status=?,provider_updated_at=?,refunded_cents=?,updated_at=? WHERE id=?',[$payment['status'],$payment['provider_updated_at'],$payment['refunded_cents'],$now,$stored['id']]);
            if ($this->campaignSchemaReady) {
                $originalApproval = $stored['provider_approved_at'];
                $payment['approval_conflict'] = $originalApproval !== null && $payment['provider_approved_at'] !== null && (int)$originalApproval !== $payment['provider_approved_at'];
                $payment['provider_approved_at'] = $originalApproval !== null ? (int)$originalApproval : $payment['provider_approved_at'];
                $this->execute('UPDATE myaac_provider_payments SET provider_approved_at=COALESCE(provider_approved_at,?) WHERE id=?',[$payment['provider_approved_at'],$stored['id']]);
            }
            // Input may be an internal SQL snapshot with id/order_id/review fields.
            // Only the locked database row defines those identities and decisions.
            $stored = $this->execute('SELECT * FROM myaac_provider_payments WHERE id=? FOR UPDATE',[(int)$stored['id']])->fetch(PDO::FETCH_ASSOC);
            if (!$stored) throw new \DomainException('payment_not_found');
            $delivery = $this->execute('SELECT * FROM myaac_payment_deliveries WHERE order_id=?',[$order['id']])->fetch(PDO::FETCH_ASSOC);
            if ($this->campaignSchemaReady) {
                $decision = $this->entitlements()->observe($order,$payment,$stored,$snapshot,$delivery ?: null,$now);
                if (!$decision['allow_original']) {
                    $this->execute('UPDATE myaac_payment_orders SET financial_status=?,delivery_status=?,review_reason=?,updated_at=? WHERE id=?',[$decision['financial_status'] ?? $order['financial_status'],$decision['delivery_status'] ?? $order['delivery_status'],$decision['review_reason'] ?? null,$now,$order['id']]);
                    return $this->getOrder((int)$order['account_id'],$order['public_id']);
                }
            }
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
                    $this->deliverOriginalLocked($order,(int)$stored['id'],$now);
                }
            } elseif (!$delivery && $order['review_reason'] === null && !($order['financial_status'] === 'expired' && $payment['status'] === 'pending')) {
                $this->execute('UPDATE myaac_payment_orders SET financial_status=?,updated_at=? WHERE id=?',[$payment['status'],$now,$order['id']]);
            }
            return $this->getOrder((int)$order['account_id'],$order['public_id']);
        });
    }
    private function deliverOriginalLocked(array $order,int $paymentId,int $now): void
    {
        try {
            [$before,$after] = $order['product_type'] === 'coins'
                ? AccountWriter::changeCoins($this->db,(int)$order['account_id'],'coins_transferable',(int)$order['quantity'],'Payment ' . $order['public_id'])
                : AccountWriter::addPremiumDays($this->db,(int)$order['account_id'],(int)$order['quantity'],$now);
        } catch (\DomainException $error) {
            if (!in_array($error->getMessage(),['unlimited_vip','coin_limit','premium_limit'],true)) throw $error;
            $this->execute('UPDATE myaac_payment_orders SET financial_status=?,delivery_status=?,review_reason=?,updated_at=? WHERE id=?',['approved','manual_review',$error->getMessage(),$now,$order['id']]);
            if ($this->campaignSchemaReady) $this->entitlements()->recordFailure($order,$paymentId,$error->getMessage(),$now);
            return;
        }
        if (isset($this->options['after_benefit'])) ($this->options['after_benefit'])();
        $this->execute('INSERT INTO myaac_payment_deliveries(order_id,payment_id,product_type,quantity,balance_before,balance_after,delivered_at) VALUES(?,?,?,?,?,?,?)',[$order['id'],$paymentId,$order['product_type'],$order['quantity'],$before,$after,$now]);
        $deliveryId = (int)$this->db->lastInsertId();
        $this->execute('INSERT INTO myaac_payment_outbox(account_id,order_id,created_at) VALUES(?,?,?)',[$order['account_id'],$order['id'],$now]);
        $this->execute('UPDATE myaac_payment_orders SET financial_status=?,delivery_status=?,review_reason=NULL,updated_at=? WHERE id=?',['approved','delivered',$now,$order['id']]);
        if ($this->campaignSchemaReady) $this->entitlements()->afterOriginal($order,$paymentId,['id'=>$deliveryId,'quantity'=>(int)$order['quantity'],'balance_before'=>$before,'balance_after'=>$after],$now);
    }
    /** Only verified, persisted payments can resume an original delivery. */
    public function resumeOriginal(int $orderId,int $paymentId): array
    {
        $stored = $this->execute('SELECT p.*,o.public_id AS order_public_id FROM myaac_provider_payments p JOIN myaac_payment_orders o ON o.id=p.order_id WHERE o.id=? AND p.id=? AND o.environment=?',[$orderId,$paymentId,$this->options['environment']])->fetch(PDO::FETCH_ASSOC);
        if (!$stored || $stored['status'] !== 'approved' || (int)$stored['refunded_cents'] !== 0) throw new \DomainException('financial_review');
        foreach (['amount_cents','provider_updated_at','refunded_cents'] as $field) $stored[$field]=(int)$stored[$field];
        if (isset($stored['provider_approved_at'])) $stored['provider_approved_at']=(int)$stored['provider_approved_at'];
        return $this->applyVerifiedPayment($stored);
    }
    public function resumePending(int $limit=50): array
    {
        return $this->campaignSchemaReady ? $this->entitlements()->resumePending($limit) : [];
    }
}
