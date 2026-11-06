<?php
declare(strict_types=1);
namespace Crystal\Payments;

use PDO;

/** Financial rights survive offer shutdown, maintenance and failed original delivery. */
final class EntitlementService
{
    private string $environment;
    private CampaignAudit $audit;

    public function __construct(private PDO $db, private array $options)
    {
        $this->environment = $options['environment'] ?? 'test';
        if (!in_array($this->environment, ['test', 'production'], true)) throw new \DomainException('invalid_configuration');
        $this->audit = new CampaignAudit($db, $this->environment, $options['attempt_db'] ?? null);
    }

    private function query(string $sql, array $values = []): \PDOStatement
    {
        $q = $this->db->prepare($sql); $q->execute($values); return $q;
    }

    private function transactionRequired(): void
    {
        if (!$this->db->inTransaction()) throw new \LogicException('transaction_required');
    }

    private function admin(int $actorId): void
    {
        $configured = $this->options['campaign_admin_account_id'] ?? null;
        if (!is_int($configured) || $configured <= 0 || $actorId !== $configured) throw new \DomainException('campaign_admin_forbidden');
    }

    private function environment(bool $lock = true): array
    {
        if ($lock) $this->transactionRequired();
        $row = $this->query('SELECT * FROM myaac_payment_campaign_environments WHERE environment=?' . ($lock ? ' FOR UPDATE' : ''), [$this->environment])->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new \DomainException('campaign_environment_missing');
        return $row;
    }

    private function now(): int { return (int)$this->db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn(); }

    private function identity(array $order, array $payment): void
    {
        if (($order['environment'] ?? null) !== $this->environment || ($payment['environment'] ?? null) !== $this->environment || (int)($payment['order_id'] ?? 0) !== (int)$order['id']) throw new \DomainException('payment_order_mismatch');
    }

    private function cleanPayment(array $order, array $payment): bool
    {
        return $payment['status'] === 'approved' && (int)$payment['refunded_cents'] === 0
            && (int)$payment['amount_cents'] === (int)$order['amount_cents'] && $payment['currency'] === $order['currency']
            && (string)$payment['receiver_id'] === (string)($this->options['receiver_id'] ?? '')
            && ($payment['provider'] ?? '') === 'mercadopago';
    }

    private function context(array $order, ?int $paymentId = null, ?int $rightId = null, ?int $caseId = null): array
    {
        return ['campaign_id' => $order['campaign_id'] ?? null, 'order_id' => (int)$order['id'], 'payment_id' => $paymentId, 'right_id' => $rightId, 'case_id' => $caseId];
    }

    private function authorizedCase(int $paymentId, string $reason): bool
    {
        return (bool)$this->query("SELECT id FROM myaac_payment_review_cases WHERE environment=? AND payment_id=? AND reason=? AND state='resolved' AND resolution='fulfill_contract'", [$this->environment, $paymentId, $reason])->fetchColumn();
    }

    private function openCase(array $order, array $payment, string $reason, ?int $rightId, int $now, bool $reopen = false, array $extraEvidence = []): int
    {
        $this->transactionRequired();
        $evidence = ['provider' => $payment['provider'], 'external_id' => $payment['external_id'], 'status' => $payment['status'], 'amount_cents' => (int)$payment['amount_cents'], 'refunded_cents' => (int)$payment['refunded_cents'], 'provider_approved_at' => $payment['provider_approved_at'] ?? null, 'provider_updated_at' => (int)$payment['provider_updated_at'], 'observed_at' => $now];
        $evidence += $extraEvidence;
        $key = 'payment:' . $payment['id'] . ':' . $reason;
        $this->query('INSERT INTO myaac_payment_review_cases(environment,order_id,payment_id,right_id,reason,evidence_json,case_key,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)', [$this->environment, $order['id'], $payment['id'], $rightId, $reason, CampaignAudit::json($evidence), $key, $now, $now]);
        $case = $this->query('SELECT * FROM myaac_payment_review_cases WHERE environment=? AND case_key=? FOR UPDATE', [$this->environment, $key])->fetch(PDO::FETCH_ASSOC);
        $previous = json_decode($case['evidence_json'], true, 512, JSON_THROW_ON_ERROR);
        if ($reopen && $case['state'] === 'resolved' && ($reason === 'recovery_retries_exhausted' || (int)($previous['provider_updated_at'] ?? 0) !== (int)$payment['provider_updated_at'])) {
            $this->query("UPDATE myaac_payment_review_cases SET state='open',resolution=NULL,resolved_by=NULL,resolved_at=NULL,evidence_json=?,updated_at=? WHERE id=?", [CampaignAudit::json($evidence), $now, $case['id']]);
            $this->audit->event('review_reopened', $this->context($order, (int)$payment['id'], $rightId, (int)$case['id']), $case, $evidence, $reason);
        } elseif ((int)$case['created_at'] === $now && $previous === CampaignAudit::filtered($evidence)) {
            // Repeated observations remain harmless; the case itself has a durable identity.
            $this->audit->event('review_observed', $this->context($order, (int)$payment['id'], $rightId, (int)$case['id']), [], $evidence, $reason);
        }
        return (int)$case['id'];
    }

    /** The caller holds environment -> order -> payment locks and persisted provider evidence. */
    public function observe(array $order, array $payment, array $stored, array $snapshot, ?array $originalDelivery, int $now): array
    {
        $this->transactionRequired();
        $this->identity($order, $stored);
        $environment = $this->environment();
        $this->audit->event('payment_observed',$this->context($order,(int)$stored['id']),[],[
            'status'=>$stored['status'],'provider_updated_at'=>(int)$stored['provider_updated_at'],
            'provider_approved_at'=>$stored['provider_approved_at'] ?? null,'refunded_cents'=>(int)$stored['refunded_cents']
        ],'verified_provider_observation');
        $out = ['allow_original' => true, 'financial_status' => null, 'delivery_status' => null, 'review_reason' => null, 'right_id' => null];
        $paid = $stored['status'] === 'approved' || (int)$stored['refunded_cents'] > 0 || in_array($stored['status'], ['refunded', 'charged_back'], true);
        $right = $this->query('SELECT * FROM myaac_payment_rights WHERE order_id=? ORDER BY id LIMIT 1 FOR UPDATE', [$order['id']])->fetch(PDO::FETCH_ASSOC);
        $alreadyDelivered = $originalDelivery || ($right && $right['state'] === 'delivered');
        $first = $this->query("SELECT MIN(id) FROM myaac_provider_payments WHERE order_id=? AND (review_reason IS NULL OR review_reason NOT IN ('payment_amount_mismatch','payment_order_mismatch')) AND (status IN ('approved','refunded','charged_back') OR refunded_cents>0)", [$order['id']])->fetchColumn();
        $excess = $paid && (($right && (int)$right['payment_id'] !== (int)$stored['id']) || ($originalDelivery && (int)$originalDelivery['payment_id'] !== (int)$stored['id']) || ($first && (int)$first !== (int)$stored['id']));
        if ($excess) {
            $this->openCase($order, $stored, 'excess_payment', null, $now);
            return array_replace($out, ['allow_original' => false, 'review_reason' => 'excess_payment', 'delivery_status' => $alreadyDelivered ? 'delivered' : 'manual_review']);
        }
        $reason = null;
        if ((int)$stored['refunded_cents'] > 0 || in_array($stored['status'], ['refunded', 'charged_back'], true)) $reason = 'financial_review';
        elseif (($stored['review_reason'] ?? null) === 'payment_amount_mismatch' && !$this->authorizedCase((int)$stored['id'], 'payment_amount_mismatch')) $reason = 'payment_amount_mismatch';
        elseif ($stored['status'] === 'approved' && !empty($payment['approval_conflict']) && !$this->authorizedCase((int)$stored['id'], 'approval_date_conflict')) $reason = 'approval_date_conflict';
        elseif ($stored['status'] === 'approved' && $snapshot) {
            $approved = $stored['provider_approved_at'] ?? null;
            if ($approved === null && !$this->authorizedCase((int)$stored['id'], 'approval_date_missing')) $reason = 'approval_date_missing';
            elseif ($approved !== null && ((int)$approved < (int)$order['created_at']*1000 || (int)$approved > (int)$stored['provider_updated_at']) && !$this->authorizedCase((int)$stored['id'], 'approval_date_invalid')) $reason = 'approval_date_invalid';
            elseif ($approved !== null && (int)$approved > (int)$snapshot['approval_deadline'] * 1000 && !$this->authorizedCase((int)$stored['id'], 'approval_after_deadline')) $reason = 'approval_after_deadline';
        }
        if ($snapshot && (int)$snapshot['restitution_enabled'] === 1 && $paid) {
            $launch = $this->query('SELECT * FROM myaac_payment_launches WHERE id=? AND environment=?', [$snapshot['launch_id'], $this->environment])->fetch(PDO::FETCH_ASSOC);
            if (!$launch) throw new \DomainException('launch_environment_mismatch');
            if (!$right) {
                $this->query('INSERT INTO myaac_payment_rights(order_id,payment_id,account_id,launch_id,product_type,quantity,state,review_reason,provider_approved_at,financial_version,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', [$order['id'], $stored['id'], $order['account_id'], $launch['id'], $order['product_type'], $snapshot['total_quantity'], $reason ? 'blocked' : 'pending', $reason, $stored['provider_approved_at'] ?? null, $stored['provider_updated_at'], $now, $now]);
                $right = $this->query('SELECT * FROM myaac_payment_rights WHERE id=?', [(int)$this->db->lastInsertId()])->fetch(PDO::FETCH_ASSOC);
                $this->audit->event('right_recorded', $this->context($order, (int)$stored['id'], (int)$right['id']), [], $right, $reason ?? 'paid_contract');
            } elseif ((int)$right['launch_id'] !== (int)$snapshot['launch_id'] || (int)$right['quantity'] !== (int)$snapshot['total_quantity'] || (int)$right['account_id'] !== (int)$order['account_id']) throw new \DomainException('right_contract_mismatch');
            $out['right_id'] = (int)$right['id'];
            $this->query('UPDATE myaac_payment_rights SET provider_approved_at=COALESCE(provider_approved_at,?),financial_version=?,updated_at=? WHERE id=?', [$stored['provider_approved_at'] ?? null, $stored['provider_updated_at'], $now, $right['id']]);
        }
        if ($reason !== null) {
            if ($right) $this->query("UPDATE myaac_payment_rights SET state=IF(state='delivered','delivered','blocked'),review_reason=?,updated_at=? WHERE id=?", [$reason, $now, $right['id']]);
            $this->openCase($order, $stored, $reason, $right ? (int)$right['id'] : null, $now, $reason === 'financial_review');
            return array_replace($out, ['allow_original' => false, 'financial_status' => $stored['status'], 'delivery_status' => $alreadyDelivered ? 'delivered' : 'manual_review', 'review_reason' => $reason]);
        }
        if ($right && $right['state'] === 'blocked') {
            return array_replace($out, ['allow_original' => false, 'delivery_status' => $alreadyDelivered ? 'delivered' : 'manual_review', 'review_reason' => $right['review_reason'] ?? 'financial_review']);
        }
        if ($originalDelivery) return $out;
        if ((int)$environment['deliveries_enabled'] !== 1 || $environment['phase'] === 'reset_em_manutencao') return array_replace($out, ['allow_original' => false, 'financial_status' => $stored['status'], 'delivery_status' => $stored['status'] === 'approved' ? 'pending' : null]);
        if ($right && $environment['phase'] === 'lancamento') return array_replace($out, ['allow_original' => false, 'financial_status' => $stored['status'], 'delivery_status' => $right['state'] === 'delivered' ? 'delivered' : 'launch_pending']);
        if (!in_array($environment['phase'], ['beta', 'lancamento'], true)) throw new \DomainException('invalid_game_phase');
        return $out;
    }

    public function afterOriginal(array $order, int $paymentId, array $delivery, int $now): void
    {
        $this->transactionRequired();
        $this->audit->event('original_delivered', $this->context($order, $paymentId), [], $delivery + ['delivered_at' => $now], 'contract_delivery');
    }

    public function recordFailure(array $order, int $paymentId, string $code, int $now): void
    {
        $this->transactionRequired();
        if (!in_array($code, ['unlimited_vip', 'coin_limit', 'premium_limit', 'account_not_found', 'delivery_failed'], true)) $code = 'delivery_failed';
        $payment = $this->query('SELECT * FROM myaac_provider_payments WHERE id=? AND order_id=?', [$paymentId, $order['id']])->fetch(PDO::FETCH_ASSOC);
        if (!$payment) throw new \DomainException('payment_order_mismatch');
        $right = $this->query('SELECT * FROM myaac_payment_rights WHERE order_id=? FOR UPDATE', [$order['id']])->fetch(PDO::FETCH_ASSOC);
        if ($right && $right['state'] !== 'delivered') $this->query("UPDATE myaac_payment_rights SET state='blocked',review_reason=?,updated_at=? WHERE id=?", [$code, $now, $right['id']]);
        $this->openCase($order, $payment, $code, $right ? (int)$right['id'] : null, $now);
        $this->audit->event('delivery_failed', $this->context($order, $paymentId, $right ? (int)$right['id'] : null), [], ['error_code' => $code], $code);
    }

    private function reason(string $reason): void
    {
        if (trim($reason) === '' || strlen($reason) > 1000) throw new \DomainException('reason_required');
    }

    private function actionHash(string $action, array $input, int $actorId, string $reason): string
    {
        $this->reason($reason);
        return hash('sha256', json_encode([$action, $input, $actorId, $reason], JSON_THROW_ON_ERROR));
    }

    private function action(string $key, string $action, string $hash, int $actorId): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key)) throw new \DomainException('invalid_action_key');
        $row = $this->query('SELECT * FROM myaac_payment_actions WHERE environment=? AND action_key=?' . ($this->db->inTransaction() ? ' FOR UPDATE' : ''), [$this->environment, $key])->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        if ((int)$row['actor_id'] !== $actorId || $row['action'] !== $action || !hash_equals($row['request_hash'], $hash)) throw new \DomainException('action_conflict');
        return json_decode($row['result_json'], true, 512, JSON_THROW_ON_ERROR);
    }

    private function saveAction(string $key, string $action, string $hash, int $actorId, array $result): array
    {
        $this->query('INSERT INTO myaac_payment_actions(environment,action_key,actor_id,action,request_hash,result_json,created_at) VALUES(?,?,?,?,?,?,UNIX_TIMESTAMP())', [$this->environment, $key, $actorId, $action, $hash, CampaignAudit::json($result)]);
        return $result;
    }

    private function refresh(string $externalId): void
    {
        if ($this->db->inTransaction()) throw new \LogicException('provider_call_inside_transaction');
        if (!is_callable($this->options['refresh_payment'] ?? null)) throw new \DomainException('provider_refresh_required');
        ($this->options['refresh_payment'])($externalId);
    }

    private function rightIdentity(int $rightId): array
    {
        $row = $this->query('SELECT r.*,p.external_id,o.environment FROM myaac_payment_rights r JOIN myaac_payment_orders o ON o.id=r.order_id JOIN myaac_provider_payments p ON p.id=r.payment_id WHERE r.id=? AND o.environment=?', [$rightId, $this->environment])->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new \DomainException('right_not_found');
        return $row;
    }

    private function lockedRight(int $rightId): array
    {
        // Serialize before any consistent read can establish an older InnoDB
        // snapshot. A waiter must see the previous owner's committed receipt.
        $environment = $this->environment();
        $identity = $this->rightIdentity($rightId);
        $launch = $this->query('SELECT * FROM myaac_payment_launches WHERE id=? AND environment=? FOR UPDATE', [$identity['launch_id'], $this->environment])->fetch(PDO::FETCH_ASSOC);
        if (!$launch) throw new \DomainException('launch_environment_mismatch');
        $order = $this->query('SELECT * FROM myaac_payment_orders WHERE id=? AND environment=? FOR UPDATE', [$identity['order_id'], $this->environment])->fetch(PDO::FETCH_ASSOC);
        $payment = $this->query('SELECT * FROM myaac_provider_payments WHERE id=? AND order_id=? FOR UPDATE', [$identity['payment_id'], $identity['order_id']])->fetch(PDO::FETCH_ASSOC);
        $right = $this->query('SELECT * FROM myaac_payment_rights WHERE id=? FOR UPDATE', [$rightId])->fetch(PDO::FETCH_ASSOC);
        if (!$order || !$payment || !$right) throw new \DomainException('right_not_found');
        $this->identity($order, $payment);
        return [$environment, $launch, $order, $payment, $right];
    }

    private function grant(array $order, int $accountId, string $type, int $quantity, int $now, string $description): array
    {
        $beforeAccount = AccountWriter::lock($this->db, $accountId);
        [$before, $after] = $type === 'coins'
            ? AccountWriter::changeCoins($this->db, $accountId, 'coins_transferable', $quantity, $description)
            : AccountWriter::addPremiumDays($this->db, $accountId, $quantity, $now);
        $afterAccount = AccountWriter::lock($this->db, $accountId);
        $premium = static fn(array $account): array => array_intersect_key($account, array_flip(['premdays', 'lastday', 'premdays_purchased']));
        return ['balance_before' => $before, 'balance_after' => $after, 'premium_before_json' => $type === 'vip' ? CampaignAudit::json($premium($beforeAccount)) : null, 'premium_after_json' => $type === 'vip' ? CampaignAudit::json($premium($afterAccount)) : null, 'benefit_starts_at' => $type === 'vip' ? max((int)$beforeAccount['lastday'], $now) : null, 'benefit_expires_at' => $type === 'vip' ? $after : null];
    }

    /** Called only with environment, launch, order, payment and right already locked. */
    private function deliverLocked(array $environment, array $launch, array $order, array $payment, array $right, ?int $actorId, string $reason): array
    {
        // Use a current read even if an enclosing transaction already has a read view.
        $existing = $this->query('SELECT * FROM myaac_payment_restitutions WHERE right_id=? FOR UPDATE', [$right['id']])->fetch(PDO::FETCH_ASSOC);
        if ($existing) return $existing;
        $now = $this->now();
        if ($environment['phase'] !== 'lancamento' || (int)$environment['deliveries_enabled'] !== 1 || (int)$environment['launch_id'] !== (int)$launch['id'] || $launch['reset_status'] !== 'completed' || $launch['reset_completed_at'] === null || $launch['opened_at'] === null || (int)$launch['opened_at'] > $now) throw new \DomainException('launch_not_ready');
        if ($right['state'] !== 'pending' || $right['review_reason'] !== null) throw new \DomainException('right_blocked');
        if (!$this->cleanPayment($order, $payment)) throw new \DomainException('financial_review');
        $snapshot = $this->query('SELECT * FROM myaac_payment_campaign_order_snapshots WHERE order_id=?', [$order['id']])->fetch(PDO::FETCH_ASSOC);
        if (!$snapshot || (int)$snapshot['restitution_enabled'] !== 1 || (int)$snapshot['launch_id'] !== (int)$right['launch_id'] || (int)$snapshot['total_quantity'] !== (int)$right['quantity']) throw new \DomainException('right_contract_mismatch');
        $grant = $this->grant($order, (int)$right['account_id'], $right['product_type'], (int)$right['quantity'], $now, 'Launch restitution ' . $order['public_id']);
        if (is_callable($this->options['after_restitution_benefit'] ?? null)) ($this->options['after_restitution_benefit'])();
        $this->query('INSERT INTO myaac_payment_restitutions(right_id,account_id,product_type,quantity,balance_before,balance_after,premium_before_json,premium_after_json,benefit_starts_at,benefit_expires_at,actor_type,actor_id,delivered_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)', [$right['id'], $right['account_id'], $right['product_type'], $right['quantity'], $grant['balance_before'], $grant['balance_after'], $grant['premium_before_json'], $grant['premium_after_json'], $grant['benefit_starts_at'], $grant['benefit_expires_at'], $actorId === null ? 'service' : 'admin', $actorId, $now]);
        $id = (int)$this->db->lastInsertId();
        $this->query('INSERT INTO myaac_payment_restitution_outbox(restitution_id,account_id,created_at) VALUES(?,?,?)', [$id, $right['account_id'], $now]);
        $this->query("UPDATE myaac_payment_rights SET state='delivered',updated_at=? WHERE id=?", [$now, $right['id']]);
        $this->query("UPDATE myaac_payment_orders SET delivery_status='delivered',updated_at=? WHERE id=?", [$now, $order['id']]);
        $receipt = $this->query('SELECT * FROM myaac_payment_restitutions WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC);
        $this->audit->event('restitution_delivered', $this->context($order, (int)$payment['id'], (int)$right['id']), [], $receipt, $reason, $actorId);
        return $receipt;
    }

    private function logged(string $origin,?string $correlation,callable $operation): array
    {
        $started=hrtime(true);$result='failed';$code=null;
        try { $value=$operation();$result='processed';return $value; }
        catch (\Throwable $error) {$code=$error instanceof \DomainException?$error->getMessage():'infrastructure_failure';throw $error;}
        finally {
            if (!$this->db->inTransaction() || isset($this->options['attempt_db'])) {
                try {$this->audit->attempt($origin,is_string($correlation)&&strlen($correlation)<=128?$correlation:bin2hex(random_bytes(16)),$result,$code,(int)((hrtime(true)-$started)/1000000));}
                catch (\Throwable $unavailable) {error_log('payment_attempt_record_failed');}
            }
        }
    }
    public function deliverRight(int $rightId,?int $actorId=null,string $reason='automatic',?string $actionKey=null): array
    {
        return $this->logged('restitution',$actionKey,fn():array=>$this->deliverRightOperation($rightId,$actorId,$reason,$actionKey));
    }
    private function deliverRightOperation(int $rightId, ?int $actorId = null, string $reason = 'automatic', ?string $actionKey = null): array
    {
        if ($actorId !== null) $this->admin($actorId);
        $this->reason($reason);
        $hash = $this->actionHash('restitute', ['right_id' => $rightId], $actorId ?? 0, $reason);
        if ($actorId !== null) {
            if ($actionKey === null) throw new \DomainException('invalid_action_key');
            if ($cached = $this->action($actionKey, 'restitute', $hash, $actorId)) return $cached;
        }
        $identity = $this->rightIdentity($rightId);
        $existing = $this->query('SELECT * FROM myaac_payment_restitutions WHERE right_id=?', [$rightId])->fetch(PDO::FETCH_ASSOC);
        if ($existing && $actorId === null) return $existing;
        // A receipt is already financial evidence of a committed delivery.
        // Admin requests still persist their action identity under the lock.
        if (!$existing) $this->refresh($identity['external_id']);
        try {
        return AccountWriter::transaction($this->db, function () use ($rightId, $actorId, $reason, $actionKey, $hash): array {
            [$environment, $launch, $order, $payment, $right] = $this->lockedRight($rightId);
            if ($actorId !== null) {
                if ($actionKey === null) throw new \DomainException('invalid_action_key');
                if ($cached = $this->action($actionKey, 'restitute', $hash, $actorId)) return $cached;
            }
            $receipt = $this->deliverLocked($environment, $launch, $order, $payment, $right, $actorId, $reason);
            if ($actorId !== null) $this->audit->event('restitution_confirmed',$this->context($order,(int)$payment['id'],(int)$right['id']),[],['receipt_id'=>(int)$receipt['id']],$reason,$actorId);
            return $actorId === null ? $receipt : $this->saveAction($actionKey, 'restitute', $hash, $actorId, $receipt);
        });
        } catch (\DomainException $error) {
            if (in_array($error->getMessage(),['unlimited_vip','coin_limit','premium_limit'],true) && !$this->db->inTransaction()) {
                AccountWriter::transaction($this->db,function() use($rightId,$error): void {
                    [,,$order,$payment] = $this->lockedRight($rightId);
                    $this->recordFailure($order,(int)$payment['id'],$error->getMessage(),$this->now());
                });
            }
            throw $error;
        }
    }

    public function listCases(int $actorId, int $limit = 50, int $offset = 0): array
    {
        $this->admin($actorId); $limit = max(1, min(100, $limit)); $offset = max(0,$offset);
        return $this->query('SELECT c.*,o.public_id AS order_public_id,o.account_id,o.product_type,o.quantity,o.amount_cents,o.currency,p.external_id,p.status AS payment_status FROM myaac_payment_review_cases c JOIN myaac_payment_orders o ON o.id=c.order_id LEFT JOIN myaac_provider_payments p ON p.id=c.payment_id WHERE c.environment=? ORDER BY (c.state=\'open\') DESC,c.created_at ASC,c.id ASC LIMIT ' . $limit . ' OFFSET ' . $offset, [$this->environment])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countCases(int $actorId): int
    {
        $this->admin($actorId);
        return (int)$this->query('SELECT COUNT(*) FROM myaac_payment_review_cases WHERE environment=?',[$this->environment])->fetchColumn();
    }

    public function getCase(int $id, int $actorId): ?array
    {
        $this->admin($actorId);
        $case = $this->query('SELECT c.*,o.public_id AS order_public_id,o.account_id,o.product_type,o.quantity,o.amount_cents,o.currency,p.external_id,p.status AS payment_status FROM myaac_payment_review_cases c JOIN myaac_payment_orders o ON o.id=c.order_id LEFT JOIN myaac_provider_payments p ON p.id=c.payment_id WHERE c.id=? AND c.environment=?', [$id, $this->environment])->fetch(PDO::FETCH_ASSOC);
        if (!$case) return null;
        $case['snapshot']=$this->query('SELECT * FROM myaac_payment_campaign_order_snapshots WHERE order_id=?',[$case['order_id']])->fetch(PDO::FETCH_ASSOC)?:null;
        $case['audit'] = $this->query('SELECT * FROM myaac_payment_audit WHERE environment=? AND (case_id=? OR order_id=?) ORDER BY id', [$this->environment, $id, $case['order_id']])->fetchAll(PDO::FETCH_ASSOC);
        $case['original_delivery'] = $this->query('SELECT * FROM myaac_payment_deliveries WHERE order_id=?', [$case['order_id']])->fetch(PDO::FETCH_ASSOC) ?: null;
        $case['right'] = $this->query('SELECT * FROM myaac_payment_rights WHERE order_id=?', [$case['order_id']])->fetch(PDO::FETCH_ASSOC) ?: null;
        $case['restitution'] = $case['right'] ? ($this->query('SELECT * FROM myaac_payment_restitutions WHERE right_id=?', [$case['right']['id']])->fetch(PDO::FETCH_ASSOC) ?: null) : null;
        $case['compensation'] = $this->query('SELECT * FROM myaac_payment_compensations WHERE case_id=?', [$id])->fetch(PDO::FETCH_ASSOC) ?: null;
        return $case;
    }

    public function resolveCase(int $id,string $decision,array $input,int $actorId,string $reason,string $actionKey): array
    {
        return $this->logged('manual_review',$actionKey,fn():array=>$this->resolveCaseOperation($id,$decision,$input,$actorId,$reason,$actionKey));
    }
    private function resolveCaseOperation(int $id, string $decision, array $input, int $actorId, string $reason, string $actionKey): array
    {
        $this->admin($actorId); $this->reason($reason);
        if (!in_array($decision, ['fulfill_contract', 'keep_blocked', 'compensate', 'external_resolution'], true)) throw new \DomainException('invalid_case_decision');
        $evidence = $input['evidence'] ?? null;
        if (!is_string($evidence) || trim($evidence) === '' || strlen($evidence) > 4000) throw new \DomainException('evidence_required');
        $hash = $this->actionHash('resolve_case', [$id, $decision, $input], $actorId, $reason);
        if ($cached = $this->action($actionKey, 'resolve_case', $hash, $actorId)) return $cached;
        $identity = $this->getCase($id, $actorId);
        if (!$identity) throw new \DomainException('review_case_not_found');
        if (in_array($decision, ['fulfill_contract', 'compensate'], true)) {
            if (!$identity['external_id']) throw new \DomainException('payment_not_found');
            $this->refresh($identity['external_id']);
        }
        return AccountWriter::transaction($this->db, function () use ($id, $decision, $input, $actorId, $reason, $actionKey, $hash, $identity): array {
            $environment = $this->environment();
            if ($cached = $this->action($actionKey, 'resolve_case', $hash, $actorId)) return $cached;
            $rightIdentity = $this->query('SELECT * FROM myaac_payment_rights WHERE order_id=?', [$identity['order_id']])->fetch(PDO::FETCH_ASSOC);
            $launch = $rightIdentity ? $this->query('SELECT * FROM myaac_payment_launches WHERE id=? AND environment=? FOR UPDATE', [$rightIdentity['launch_id'], $this->environment])->fetch(PDO::FETCH_ASSOC) : null;
            $order = $this->query('SELECT * FROM myaac_payment_orders WHERE id=? AND environment=? FOR UPDATE', [$identity['order_id'], $this->environment])->fetch(PDO::FETCH_ASSOC);
            $payment = $this->query('SELECT * FROM myaac_provider_payments WHERE id=? AND order_id=? FOR UPDATE', [$identity['payment_id'], $order['id']])->fetch(PDO::FETCH_ASSOC);
            $right = $rightIdentity ? $this->query('SELECT * FROM myaac_payment_rights WHERE id=? FOR UPDATE', [$rightIdentity['id']])->fetch(PDO::FETCH_ASSOC) : null;
            $case = $this->query('SELECT * FROM myaac_payment_review_cases WHERE id=? AND environment=? FOR UPDATE', [$id, $this->environment])->fetch(PDO::FETCH_ASSOC);
            if (!$case || $case['state'] !== 'open') throw new \DomainException('case_already_resolved');
            $now = $this->now(); $result = ['case_id' => $id, 'state' => $decision === 'keep_blocked' ? 'open' : 'resolved', 'decision' => $decision];
            if ($decision === 'fulfill_contract') {
                if (!$payment || !$this->cleanPayment($order, $payment)) throw new \DomainException('financial_review');
                if ($case['reason'] === 'excess_payment' || ($right && (int)$right['payment_id'] !== (int)$payment['id'])) throw new \DomainException('excess_payment');
            }
            if ($decision !== 'keep_blocked') $this->query("UPDATE myaac_payment_review_cases SET state='resolved',resolution=?,resolved_by=?,resolved_at=?,updated_at=? WHERE id=?", [$decision, $actorId, $now, $now, $id]);
            $this->audit->event('review_decided', $this->context($order, $payment ? (int)$payment['id'] : null, $right ? (int)$right['id'] : null, $id), $case, ['decision' => $decision, 'evidence' => $input['evidence']], $reason, $actorId);
            if ($decision === 'fulfill_contract') {
                $remaining = (int)$this->query("SELECT COUNT(*) FROM myaac_payment_review_cases WHERE order_id=? AND (state='open' OR resolution='external_resolution')", [$order['id']])->fetchColumn();
                $result['remaining_cases'] = $remaining;
                if ($remaining === 0) {
                    if ($right && $right['state'] !== 'delivered') {
                        $this->query("UPDATE myaac_payment_rights SET state='pending',review_reason=NULL,updated_at=? WHERE id=?", [$now, $right['id']]);
                        $right['state'] = 'pending'; $right['review_reason'] = null;
                    }
                    $this->query('UPDATE myaac_payment_orders SET review_reason=NULL,updated_at=? WHERE id=?', [$now, $order['id']]);
                    if ($right && $environment['phase'] === 'lancamento') {
                        $result['receipt'] = $this->deliverLocked($environment, $launch, $order, $payment, $right, $actorId, $reason);
                    } elseif ($environment['phase'] !== 'reset_em_manutencao' && (int)$environment['deliveries_enabled'] === 1) {
                        if (!is_callable($this->options['resume_original'] ?? null)) throw new \DomainException('original_delivery_unavailable');
                        $result['order'] = ($this->options['resume_original'])((int)$order['id'], (int)$payment['id']);
                    } else $result['pending'] = true;
                }
            } elseif ($decision === 'compensate') {
                if ($environment['phase'] === 'reset_em_manutencao' || (int)$environment['deliveries_enabled'] !== 1) throw new \DomainException('delivery_paused');
                $accountId = $input['account_id'] ?? null; $type = $input['product_type'] ?? null; $quantity = $input['quantity'] ?? null;
                if (!is_int($accountId) || $accountId <= 0 || !in_array($type, ['coins', 'vip'], true) || !is_int($quantity) || $quantity <= 0 || $quantity > AccountWriter::UINT32_MAX) throw new \DomainException('invalid_compensation');
                if ($environment['phase'] === 'lancamento' && $launch && ($launch['opened_at'] === null || (int)$launch['opened_at'] > $now)) throw new \DomainException('launch_not_ready');
                if (isset($this->options['compensation_guard'])) {
                    if (!is_callable($this->options['compensation_guard'])) throw new \DomainException('invalid_compensation_guard');
                    ($this->options['compensation_guard'])($order,$payment,$right?:null,$case,$input);
                }
                $grant = $this->grant($order, $accountId, $type, $quantity, $now, 'Manual compensation case ' . $id);
                $this->query('INSERT INTO myaac_payment_compensations(case_id,account_id,product_type,quantity,balance_before,balance_after,premium_before_json,premium_after_json,benefit_starts_at,benefit_expires_at,actor_id,reason,evidence_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$id, $accountId, $type, $quantity, $grant['balance_before'], $grant['balance_after'], $grant['premium_before_json'], $grant['premium_after_json'], $grant['benefit_starts_at'], $grant['benefit_expires_at'], $actorId, $reason, CampaignAudit::json(['evidence' => $input['evidence']]), $now]);
                $compensationId = (int)$this->db->lastInsertId();
                $this->query('INSERT INTO myaac_payment_compensation_outbox(compensation_id,account_id,created_at) VALUES(?,?,?)', [$compensationId, $accountId, $now]);
                $result['compensation'] = $this->query('SELECT * FROM myaac_payment_compensations WHERE id=?', [$compensationId])->fetch(PDO::FETCH_ASSOC);
                $this->audit->event('compensation_delivered', $this->context($order, $payment ? (int)$payment['id'] : null, $right ? (int)$right['id'] : null, $id), [], $result['compensation'], $reason, $actorId);
            }
            if (in_array($decision,['compensate','external_resolution'],true) && $case['reason']==='excess_payment') {
                $open=(int)$this->query("SELECT COUNT(*) FROM myaac_payment_review_cases WHERE order_id=? AND state='open'",[$order['id']])->fetchColumn();
                if ($open===0 && (!$right || $right['review_reason']===null)) $this->query('UPDATE myaac_payment_orders SET review_reason=NULL,updated_at=? WHERE id=?',[$now,$order['id']]);
            }
            return $this->saveAction($actionKey, 'resolve_case', $hash, $actorId, $result);
        });
    }

    /** Durable scans recover maintenance approvals even after webhook work is marked done. */
    public function resumePending(int $limit = 50): array
    {
        $queue = new CampaignRecoveryQueue($this->db,$this->environment);
        return $queue->available() ? $this->resumeQueued($queue,$limit) : $this->resumeLegacy($limit);
    }

    private function resumeLegacy(int $limit): array
    {
        $limit = max(1, min(100, $limit)); $environment = $this->environment(false);
        $result = ['original' => 0, 'restituted' => 0, 'pending' => 0, 'review' => 0];
        if ($environment['phase'] === 'reset_em_manutencao' || (int)$environment['deliveries_enabled'] !== 1) return $result;
        $rights = $this->query("SELECT r.id,r.order_id FROM myaac_payment_rights r JOIN myaac_payment_orders o ON o.id=r.order_id WHERE o.environment=? AND r.state='pending' AND r.review_reason IS NULL ORDER BY r.id LIMIT $limit", [$this->environment])->fetchAll(PDO::FETCH_ASSOC);
        if ($environment['phase'] === 'lancamento') foreach ($rights as $right) {
            try { $this->deliverRight((int)$right['id']); ++$result['restituted']; }
            catch (\DomainException $error) { ++$result[in_array($error->getMessage(), ['launch_not_ready', 'delivery_paused'], true) ? 'pending' : 'review']; }
            catch (\Throwable $error) { ++$result['pending']; }
        }
        $rows = $this->query("SELECT o.id,p.id AS payment_id,p.external_id FROM myaac_payment_orders o JOIN myaac_provider_payments p ON p.order_id=o.id LEFT JOIN myaac_payment_deliveries d ON d.order_id=o.id LEFT JOIN myaac_payment_campaign_order_snapshots s ON s.order_id=o.id WHERE o.environment=? AND p.status='approved' AND p.refunded_cents=0 AND p.amount_cents=o.amount_cents AND p.currency=o.currency AND (p.review_reason IS NULL OR p.review_reason NOT IN ('payment_amount_mismatch','payment_order_mismatch')) AND d.id IS NULL AND o.review_reason IS NULL AND (s.order_id IS NULL OR s.restitution_enabled=0 OR ?='beta') ORDER BY o.id,p.id LIMIT $limit", [$this->environment, $environment['phase']])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            try {
                $this->refresh($row['external_id']);
                if (!is_callable($this->options['resume_original'] ?? null)) throw new \DomainException('original_delivery_unavailable');
                ($this->options['resume_original'])((int)$row['id'], (int)$row['payment_id']); ++$result['original'];
            } catch (\DomainException $error) { ++$result['review']; }
            catch (\Throwable $error) { ++$result['pending']; }
        }
        return $result;
    }

    private function recoveryExhausted(array $job,string $code): bool
    {
        $this->transactionRequired();$this->environment();$now=$this->now();
        if ($job['stream']==='right') {
            [,,$order,$payment,$right]=$this->lockedRight($job['item_id']);
        } else {
            $identity=$this->query('SELECT order_id FROM myaac_provider_payments WHERE id=?',[$job['item_id']])->fetchColumn();
            if (!$identity) throw new \DomainException('payment_not_found');
            $rightIdentity=$this->query('SELECT id,launch_id FROM myaac_payment_rights WHERE order_id=?',[$identity])->fetch(PDO::FETCH_ASSOC);
            if ($rightIdentity) $this->query('SELECT id FROM myaac_payment_launches WHERE id=? FOR UPDATE',[$rightIdentity['launch_id']])->fetchColumn();
            $order=$this->query('SELECT * FROM myaac_payment_orders WHERE id=? AND environment=? FOR UPDATE',[$identity,$this->environment])->fetch(PDO::FETCH_ASSOC);
            $payment=$this->query('SELECT * FROM myaac_provider_payments WHERE id=? AND order_id=? FOR UPDATE',[$job['item_id'],$identity])->fetch(PDO::FETCH_ASSOC);
            $right=$rightIdentity?$this->query('SELECT * FROM myaac_payment_rights WHERE id=? FOR UPDATE',[$rightIdentity['id']])->fetch(PDO::FETCH_ASSOC):null;
            if (!$order || !$payment) throw new \DomainException('payment_not_found');
        }
        $originalDelivered=(bool)$this->query('SELECT id FROM myaac_payment_deliveries WHERE order_id=? FOR UPDATE',[$order['id']])->fetchColumn();
        $delivered=($right&&$right['state']==='delivered') || ($job['stream']==='original'&&$originalDelivered);
        // A late failed worker must not turn a concurrently completed benefit
        // into an unresolved financial case after its lease was reclaimed.
        if ($delivered) return false;
        if ($right) $this->query("UPDATE myaac_payment_rights SET state='blocked',review_reason='recovery_retries_exhausted',updated_at=? WHERE id=?",[$now,$right['id']]);
        $this->query("UPDATE myaac_payment_orders SET delivery_status=?,review_reason='recovery_retries_exhausted',updated_at=? WHERE id=?",[$originalDelivered?'delivered':'manual_review',$now,$order['id']]);
        $caseId=$this->openCase($order,$payment,'recovery_retries_exhausted',$right?(int)$right['id']:null,$now,true,[
            'recovery_stream'=>$job['stream'],'recovery_item_id'=>$job['item_id'],'recovery_attempts'=>$job['attempts'],'error_code'=>$code
        ]);
        $this->audit->event('recovery_exhausted',$this->context($order,(int)$payment['id'],$right?(int)$right['id']:null,$caseId),[],['error_code'=>$code,'attempts'=>$job['attempts']],'recovery_retries_exhausted');
        return true;
    }

    private function resumeQueued(CampaignRecoveryQueue $queue,int $limit): array
    {
        if ($this->db->inTransaction()) throw new \LogicException('provider_call_inside_transaction');
        $result=['original'=>0,'restituted'=>0,'pending'=>0,'review'=>0];
        foreach($queue->claim($limit) as $job) {
            $code=null;
            try {
                if(!empty($job['force_exhausted']))throw new \DomainException('recovery_lease_expired');
                if($job['stream']==='right') {
                    $this->deliverRight($job['item_id']);++$result['restituted'];
                } else {
                    $identity=$this->query('SELECT p.order_id,p.external_id FROM myaac_provider_payments p JOIN myaac_payment_orders o ON o.id=p.order_id WHERE p.id=? AND o.environment=?',[$job['item_id'],$this->environment])->fetch(PDO::FETCH_ASSOC);
                    if(!$identity)throw new \DomainException('payment_not_found');
                    $this->refresh($identity['external_id']);
                    if(!is_callable($this->options['resume_original']??null))throw new \DomainException('original_delivery_unavailable');
                    $order=($this->options['resume_original'])((int)$identity['order_id'],$job['item_id']);
                    if(($order['delivery_status']??null)==='delivered')++$result['original'];
                    elseif(!empty($order['review_reason']))++$result['review'];
                    else throw new \DomainException('delivery_paused');
                }
            } catch(\Throwable $error) {
                $code=CampaignRecoveryQueue::errorCode($error);
                if($code==='right_blocked') {++$result['review'];$code=null;}
                else ++$result['pending'];
            }
            AccountWriter::transaction($this->db,function()use($queue,$job,$code,&$result):void {
                $this->environment();
                $finished=$queue->finish($job,$code,$code===null?null:fn():bool=>$this->recoveryExhausted($job,$code));
                if($finished['exhausted']) ++$result['review'];
            });
            try {$this->audit->attempt('recovery_'.$job['stream'],$job['stream'].':'.$job['item_id'].':'.$job['attempts'],$code===null?'processed':'failed',$code,0);}
            catch(\Throwable $unavailable) {error_log('payment_recovery_attempt_record_failed');}
        }
        return $result;
    }

    public function phaseTransition(string $action, array $input, int $actorId, string $reason, string $key, int $expectedRevision): array
    {
        $this->admin($actorId); $this->reason($reason);
        if (!in_array($action, ['maintenance', 'pause_sales', 'resume_sales', 'pause_deliveries', 'resume_deliveries', 'open_launch', 'create_launch'], true)) throw new \DomainException('invalid_phase_action');
        $hash = $this->actionHash('phase_transition', [$action, $input, $expectedRevision], $actorId, $reason);
        return AccountWriter::transaction($this->db, function () use ($action, $input, $actorId, $reason, $key, $expectedRevision, $hash): array {
            $environment = $this->environment();
            if ($cached = $this->action($key, 'phase_transition', $hash, $actorId)) return $cached;
            if ((int)$environment['revision'] !== $expectedRevision) throw new \DomainException('campaign_revision_conflict');
            $now = $this->now(); $after = $environment;
            if ($action === 'create_launch') {
                if ($environment['phase'] !== 'beta' || $environment['launch_id'] !== null) throw new \DomainException('launch_already_configured');
                $public = $input['public_id'] ?? null; $name = $input['name'] ?? null; $opened = $input['opened_at'] ?? null;
                if (!is_string($public) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $public) || !is_string($name) || trim($name) === '' || strlen($name) > 120 || ($opened !== null && (!is_int($opened) || $opened <= 0))) throw new \DomainException('invalid_launch');
                $this->query('INSERT INTO myaac_payment_launches(public_id,name,environment,opened_at,created_at,updated_at) VALUES(?,?,?,?,?,?)', [$public, $name, $this->environment, $opened, $now, $now]);
                $after['launch_id'] = (int)$this->db->lastInsertId();
            } elseif ($action === 'maintenance') {
                if ($environment['phase'] !== 'beta') throw new \DomainException('invalid_game_phase');
                $after['phase'] = 'reset_em_manutencao'; $after['deliveries_enabled'] = 0; $after['sales_enabled'] = 0; }
            elseif ($action === 'pause_sales') $after['sales_enabled'] = 0;
            elseif ($action === 'resume_sales') {
                if ($environment['phase'] === 'reset_em_manutencao') throw new \DomainException('delivery_paused');
                $after['sales_enabled'] = 1;
            } elseif ($action === 'pause_deliveries') $after['deliveries_enabled'] = 0;
            elseif ($action === 'resume_deliveries') {
                if ($environment['phase'] === 'reset_em_manutencao') throw new \DomainException('launch_not_ready');
                $after['deliveries_enabled'] = 1;
            } elseif ($action === 'open_launch') {
                if ($environment['phase'] !== 'reset_em_manutencao') throw new \DomainException('invalid_game_phase');
                $launch = $this->query('SELECT * FROM myaac_payment_launches WHERE id=? AND environment=? FOR UPDATE', [$environment['launch_id'], $this->environment])->fetch(PDO::FETCH_ASSOC);
                $steps = $launch ? $this->query('SELECT * FROM myaac_payment_reset_steps WHERE launch_id=? ORDER BY id', [$launch['id']])->fetchAll(PDO::FETCH_ASSOC) : [];
                if (!$launch || $launch['reset_status'] !== 'completed' || $launch['reset_completed_at'] === null || !$steps) throw new \DomainException('launch_not_ready');
                foreach ($steps as $step) if ($step['state'] !== 'completed' || $step['completed_at'] === null || !preg_match('/^[a-f0-9]{64}$/D', $step['manifest_hash'])) throw new \DomainException('launch_not_ready');
                if ($launch['opened_at'] === null) {
                    $this->query('UPDATE myaac_payment_launches SET opened_at=?,revision=revision+1,updated_at=? WHERE id=?', [$now, $now, $launch['id']]);
                } elseif ((int)$launch['opened_at'] > $now) throw new \DomainException('launch_not_ready');
                $after['phase'] = 'lancamento'; $after['deliveries_enabled'] = 1;
            }
            $after['revision'] = (int)$environment['revision'] + 1;
            $this->query('UPDATE myaac_payment_campaign_environments SET phase=?,launch_id=?,sales_enabled=?,deliveries_enabled=?,revision=?,updated_at=? WHERE environment=?', [$after['phase'], $after['launch_id'], $after['sales_enabled'], $after['deliveries_enabled'], $after['revision'], $now, $this->environment]);
            $this->audit->event('phase_transition', [], $environment, $after + ['action' => $action], $reason, $actorId);
            return $this->saveAction($key, 'phase_transition', $hash, $actorId, $after);
        });
    }
}
