<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;

/** Durable, bounded discovery and retry. Contains no balance-writing code. */
final class CampaignRecoveryQueue
{
    private ?bool $available = null;
    public function __construct(private PDO $db, private string $environment)
    {
        if (!in_array($environment,['test','production'],true)) throw new \DomainException('invalid_configuration');
    }
    private function query(string $sql,array $values=[]): \PDOStatement
    {
        $q=$this->db->prepare($sql);$q->execute($values);return $q;
    }
    public function available(): bool
    {
        if ($this->available===null) {
            $tables=(int)$this->db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('myaac_payment_recovery_cursors','myaac_payment_recovery_queue')")->fetchColumn()===2;
            $this->available=$tables && (int)$this->db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn()>=4;
        }
        return $this->available;
    }
    public static function errorCode(\Throwable $error): string
    {
        if($error instanceof \PDOException) {
            $number=(int)($error->errorInfo[1]??0);
            return $number===1213?'database_deadlock_retry':($number===1205?'database_lock_timeout':'database_failure');
        }
        $code=$error->getMessage();
        return preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$code)?$code:'infrastructure_failure';
    }
    public static function retryDelay(int $attempt): int { return min(3600,5*(2**max(0,min(10,$attempt-1)))); }
    private function stream(string $stream): void
    {
        if(!in_array($stream,['right','original'],true))throw new \DomainException('invalid_recovery_stream');
    }
    private function lockEnvironment(): array
    {
        if(!$this->db->inTransaction())throw new \LogicException('transaction_required');
        $row=$this->query('SELECT * FROM myaac_payment_campaign_environments WHERE environment=? FOR UPDATE',[$this->environment])->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new \DomainException('campaign_environment_missing');return $row;
    }
    private function now(): int { return (int)$this->db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn(); }
    private function discover(string $stream,int $limit,array $environment,int $now): void
    {
        $this->stream($stream);
        $this->query('INSERT IGNORE INTO myaac_payment_recovery_cursors(environment,stream,cursor_id,updated_at) VALUES(?,?,0,?)',[$this->environment,$stream,$now]);
        $cursor=(int)$this->query('SELECT cursor_id FROM myaac_payment_recovery_cursors WHERE environment=? AND stream=? FOR UPDATE',[$this->environment,$stream])->fetchColumn();
        if($stream==='right') {
            $ids=$this->query("SELECT r.id FROM myaac_payment_rights r JOIN myaac_payment_orders o ON o.id=r.order_id WHERE o.environment=? AND r.id>? AND r.state='pending' AND r.review_reason IS NULL ORDER BY r.id LIMIT $limit",[$this->environment,$cursor])->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $ids=$this->query("SELECT p.id FROM myaac_provider_payments p JOIN myaac_payment_orders o ON o.id=p.order_id LEFT JOIN myaac_payment_deliveries d ON d.order_id=o.id LEFT JOIN myaac_payment_campaign_order_snapshots s ON s.order_id=o.id WHERE o.environment=? AND p.id>? AND p.status='approved' AND p.refunded_cents=0 AND p.amount_cents=o.amount_cents AND p.currency=o.currency AND (p.review_reason IS NULL OR p.review_reason NOT IN ('payment_amount_mismatch','payment_order_mismatch')) AND d.id IS NULL AND o.review_reason IS NULL AND (s.order_id IS NULL OR s.restitution_enabled=0 OR ?='beta') ORDER BY p.id LIMIT $limit",[$this->environment,$cursor,$environment['phase']])->fetchAll(PDO::FETCH_COLUMN);
        }
        foreach($ids as $id) {
            // A formerly resolved job can become eligible again after an explicit
            // human decision during maintenance. Exhaustion itself blocks the
            // source in the same transaction, so it cannot silently re-enqueue.
            $this->query("INSERT INTO myaac_payment_recovery_queue(environment,stream,item_id,created_at,updated_at) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE attempts=IF(state IN ('done','manual_review'),0,attempts),next_attempt_at=IF(state IN ('done','manual_review'),0,next_attempt_at),lease_until=IF(state IN ('done','manual_review'),0,lease_until),state=IF(state IN ('done','manual_review'),'pending',state)",[$this->environment,$stream,$id,$now,$now]);
        }
        $next=count($ids)<$limit?0:(int)end($ids);
        $this->query('UPDATE myaac_payment_recovery_cursors SET cursor_id=?,updated_at=? WHERE environment=? AND stream=?',[$next,$now,$this->environment,$stream]);
    }
    /** Advances discovery even when a previous item will fail again. */
    public function claim(int $limit): array
    {
        $limit=max(1,min(100,$limit));
        return AccountWriter::transaction($this->db,function()use($limit) {
            $environment=$this->lockEnvironment();$now=$this->now();
            if($environment['phase']==='reset_em_manutencao'||(int)$environment['deliveries_enabled']!==1)return [];
            $streams=$environment['phase']==='lancamento'?['right','original']:['original'];
            foreach($streams as $stream)$this->discover($stream,$limit,$environment,$now);
            $placeholders=implode(',',array_fill(0,count($streams),'?'));
            $rows=$this->query("SELECT * FROM myaac_payment_recovery_queue WHERE environment=? AND stream IN ($placeholders) AND state IN ('pending','processing') AND next_attempt_at<=? AND lease_until<=? ORDER BY next_attempt_at,updated_at,created_at,item_id,stream LIMIT $limit FOR UPDATE",array_merge([$this->environment],$streams,[$now,$now]))->fetchAll(PDO::FETCH_ASSOC);
            foreach($rows as &$row) {
                $row['force_exhausted']=(int)$row['attempts']>=12;
                $row['attempts']=min(12,(int)$row['attempts']+1);$row['lease_until']=$now+60;$row['item_id']=(int)$row['item_id'];
                $this->query("UPDATE myaac_payment_recovery_queue SET state='processing',attempts=?,lease_until=?,updated_at=? WHERE environment=? AND stream=? AND item_id=?",[$row['attempts'],$row['lease_until'],$now,$this->environment,$row['stream'],$row['item_id']]);
            }
            unset($row);return $rows;
        });
    }
    /** Caller can wrap this with the human-case transition in the same commit. */
    public function finish(array $job,?string $error,?callable $onExhausted=null): array
    {
        $this->stream($job['stream']);
        return AccountWriter::transaction($this->db,function()use($job,$error,$onExhausted) {
            $this->lockEnvironment();$now=$this->now();
            $row=$this->query('SELECT * FROM myaac_payment_recovery_queue WHERE environment=? AND stream=? AND item_id=? FOR UPDATE',[$this->environment,$job['stream'],$job['item_id']])->fetch(PDO::FETCH_ASSOC);
            if(!$row||(int)$row['attempts']!==$job['attempts']||(int)$row['lease_until']!==$job['lease_until']||$row['state']!=='processing')return ['lost_lease'=>true,'exhausted'=>false];
            if($error!==null&&!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$error))$error='infrastructure_failure';
            $exhausted=$error!==null&&(int)$row['attempts']>=12;
            if($exhausted && $onExhausted!==null && !$onExhausted()) {$exhausted=false;$error=null;}
            $state=$error===null?'done':($exhausted?'manual_review':'pending');
            $this->query('UPDATE myaac_payment_recovery_queue SET state=?,last_error=?,next_attempt_at=?,lease_until=0,updated_at=? WHERE environment=? AND stream=? AND item_id=?',[$state,$error,$error===null?$now:$now+self::retryDelay((int)$row['attempts']),$now,$this->environment,$job['stream'],$job['item_id']]);
            return ['lost_lease'=>false,'exhausted'=>$exhausted,'state'=>$state,'attempts'=>(int)$row['attempts']];
        });
    }
}
