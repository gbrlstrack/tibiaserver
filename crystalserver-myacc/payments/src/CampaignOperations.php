<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;

/** Read-only operational and entitlement reconciliation, scoped to one environment. */
final class CampaignOperations
{
    public function __construct(private PDO $db,private array $options) {}
    private function query(string $sql,array $values=[]): \PDOStatement
    {
        $q=$this->db->prepare($sql);$q->execute($values);return $q;
    }
    private function exists(string $table): bool
    {
        return (bool)$this->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])->fetchColumn();
    }
    public function report(int $actorId): array
    {
        $admin=$this->options['campaign_admin_account_id']??null;$environment=$this->options['environment']??'';
        if(!is_int($admin)||$admin<=0||$actorId!==$admin)throw new \DomainException('campaign_admin_forbidden');
        if(!in_array($environment,['test','production'],true))throw new \DomainException('invalid_configuration');
        return AccountWriter::transaction($this->db,function()use($environment):array {
            $now=(int)$this->db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
            $result=['environment'=>$environment,'observed_at'=>$now,'alerts'=>[],'rights'=>[],'accounts'=>[],'archive'=>[],
                'operation'=>$this->query('SELECT * FROM myaac_payment_campaign_environments WHERE environment=?',[$environment])->fetch(PDO::FETCH_ASSOC)];
            $cases=$this->query("SELECT COUNT(*) AS total,COALESCE(SUM(state='open'),0) AS open_cases,COALESCE(SUM(state='open' AND created_at<?),0) AS overdue,MIN(IF(state='open',created_at,NULL)) AS oldest FROM myaac_payment_review_cases WHERE environment=?",[$now-86400,$environment])->fetch(PDO::FETCH_ASSOC);
            foreach(['total','open_cases','overdue']as $key)$cases[$key]=(int)$cases[$key];$result['cases']=$cases;
            $events=$this->query("SELECT COALESCE(SUM(status='manual_review'),0) AS review,COALESCE(SUM(status IN ('pending','processing')),0) AS pending,MIN(IF(status IN ('pending','processing'),created_at,NULL)) AS oldest FROM myaac_payment_events WHERE environment=?",[$environment])->fetch(PDO::FETCH_ASSOC);$result['events']=$events;
            $result['finance']=$this->query('SELECT status,COUNT(*) AS payments,COALESCE(SUM(amount_cents),0) AS gross_cents,COALESCE(SUM(refunded_cents),0) AS refunded_cents FROM myaac_provider_payments WHERE environment=? GROUP BY status ORDER BY status',[$environment])->fetchAll(PDO::FETCH_ASSOC);
            $result['rights']=$this->query("SELECT r.product_type,COUNT(*) AS purchases,SUM(r.quantity) AS contracted,COALESCE(SUM(IF(r.state='delivered',r.quantity,0)),0) AS delivered,COALESCE(SUM(IF(r.state='pending',r.quantity,0)),0) AS pending,COALESCE(SUM(IF(r.state='blocked',r.quantity,0)),0) AS blocked FROM myaac_payment_rights r JOIN myaac_payment_orders o ON o.id=r.order_id WHERE o.environment=? GROUP BY r.product_type",[$environment])->fetchAll(PDO::FETCH_ASSOC);
            $result['accounts']=$this->query("SELECT r.account_id,r.product_type,SUM(r.quantity) AS contracted,COALESCE(SUM(IF(r.state='delivered',r.quantity,0)),0) AS delivered,COALESCE(SUM(IF(r.state='pending',r.quantity,0)),0) AS pending,COALESCE(SUM(IF(r.state='blocked',r.quantity,0)),0) AS blocked FROM myaac_payment_rights r JOIN myaac_payment_orders o ON o.id=r.order_id WHERE o.environment=? GROUP BY r.account_id,r.product_type ORDER BY r.account_id,r.product_type LIMIT 101",[$environment])->fetchAll(PDO::FETCH_ASSOC);
            $result['accounts_has_more']=count($result['accounts'])>100;$result['accounts']=array_slice($result['accounts'],0,100);
            $broken=(int)$this->query("SELECT COUNT(*) FROM myaac_payment_rights r JOIN myaac_payment_orders o ON o.id=r.order_id LEFT JOIN myaac_payment_restitutions x ON x.right_id=r.id WHERE o.environment=? AND ((r.state='delivered' AND x.id IS NULL) OR (x.id IS NOT NULL AND (r.state<>'delivered' OR x.quantity<>r.quantity OR x.account_id<>r.account_id OR x.product_type<>r.product_type)))",[$environment])->fetchColumn();
            $missing=(int)$this->query("SELECT COUNT(DISTINCT o.id) FROM myaac_payment_orders o JOIN myaac_payment_campaign_order_snapshots s ON s.order_id=o.id JOIN myaac_provider_payments p ON p.order_id=o.id LEFT JOIN myaac_payment_rights r ON r.order_id=o.id WHERE o.environment=? AND s.restitution_enabled=1 AND p.status='approved' AND p.refunded_cents=0 AND p.amount_cents=o.amount_cents AND p.currency=o.currency AND p.environment=o.environment AND p.receiver_id=? AND p.provider='mercadopago' AND p.provider_approved_at BETWEEN o.created_at*1000 AND s.approval_deadline*1000 AND r.id IS NULL",[$environment,(string)($this->options['receiver_id']??'')])->fetchColumn();
            $contractMismatch=(int)$this->query("SELECT COUNT(*) FROM myaac_payment_rights r JOIN myaac_payment_orders o ON o.id=r.order_id LEFT JOIN myaac_payment_campaign_order_snapshots s ON s.order_id=o.id LEFT JOIN myaac_provider_payments p ON p.id=r.payment_id LEFT JOIN myaac_payment_launches l ON l.id=r.launch_id WHERE o.environment=? AND (s.order_id IS NULL OR s.restitution_enabled<>1 OR r.quantity<>s.total_quantity OR r.quantity<>o.quantity OR r.account_id<>o.account_id OR r.product_type<>o.product_type OR s.launch_id IS NULL OR r.launch_id<>s.launch_id OR l.environment<>o.environment OR p.order_id<>o.id OR p.environment<>o.environment)",[$environment])->fetchColumn();
            $result['invariants']=['inconsistent_rights'=>$broken,'approved_without_right'=>$missing,'right_contract_mismatch'=>$contractMismatch];
            $alert=static function(string $code,string $title,int $count,string $severity='warning',string $link='?p=payment_reviews')use(&$result):void{if($count>0)$result['alerts'][]=['code'=>$code,'title'=>$title,'count'=>$count,'severity'=>$severity,'link'=>$link];};
            $alert('right_contract_mismatch','Direito diverge do contrato, conta ou pagamento',$contractMismatch,'critical');
            $alert('inconsistent_rights','Direitos e comprovantes divergentes',$broken,'critical');
            $alert('approved_without_right','Compra elegível aprovada sem direito registrado',$missing,'critical');
            $oldest=$this->query("SELECT id FROM myaac_payment_review_cases WHERE environment=? AND state='open' ORDER BY created_at,id LIMIT 1",[$environment])->fetchColumn();
            $alert('open_cases','Casos financeiros aguardando decisão',$cases['open_cases'],'warning',$oldest?'?p=payment_reviews&id='.(int)$oldest:'?p=payment_reviews');
            $alert('cases_overdue','Casos ultrapassaram 24 horas de atendimento',$cases['overdue'],'critical',$oldest?'?p=payment_reviews&id='.(int)$oldest:'?p=payment_reviews');
            $alert('verification_review','Notificações que exigem conferência',(int)$events['review']);
            $infrastructure=$this->query("SELECT error_code,COUNT(*) AS failures FROM myaac_payment_attempts WHERE environment=? AND result='failed' AND created_at>=? AND (error_code LIKE 'provider_%' OR error_code LIKE 'database_%' OR error_code='archive_failure') GROUP BY error_code",[$environment,$now-300])->fetchAll(PDO::FETCH_ASSOC);
            $result['recent_failures']=$infrastructure;
            foreach($infrastructure as $failure)$alert('operation_failure','Falhas operacionais registradas nos últimos 5 minutos: '.$failure['error_code'],(int)$failure['failures'],'critical');
            $pendingAge=$events['oldest']===null?0:max(0,$now-(int)$events['oldest']);
            $result['events']['oldest_age_seconds']=$pendingAge;
            $alert('old_notification','Notificações pendentes há mais de 60 segundos',$pendingAge>60?(int)$events['pending']:0);
            $rightsOld=(int)$this->query("SELECT COUNT(*) FROM myaac_payment_rights r JOIN myaac_payment_orders o ON o.id=r.order_id WHERE o.environment=? AND r.state='pending' AND r.updated_at<?",[$environment,$now-60])->fetchColumn();
            if(($result['operation']['phase']??null)==='lancamento')$alert('old_rights','Restituições aguardando entrega há mais de 60 segundos',$rightsOld);
            if($this->exists('myaac_payment_recovery_queue')){
                $result['recovery']=$this->query('SELECT stream,state,COUNT(*) AS items,MIN(updated_at) AS oldest_update FROM myaac_payment_recovery_queue WHERE environment=? GROUP BY stream,state',[$environment])->fetchAll(PDO::FETCH_ASSOC);
                foreach($result['recovery']as $group) {
                    if(in_array($group['state'],['review','manual_review'],true))$alert('retries_exhausted','Recuperações encaminhadas à revisão',(int)$group['items']);
                    elseif(in_array($group['state'],['pending','processing'],true)&&$now-(int)$group['oldest_update']>3600)$alert('recovery_stalled','Fila de recuperação sem avanço há mais de uma hora',(int)$group['items']);
                }
            }
            $result['verification_queue']=$this->query("SELECT id,external_id,status,last_error,attempts,created_at FROM myaac_payment_events WHERE environment=? AND status='manual_review' ORDER BY created_at,id LIMIT 50",[$environment])->fetchAll(PDO::FETCH_ASSOC);
            foreach(['archive_backup_created','archive_audit_created']as $event){
                $latest=$this->query('SELECT created_at,after_json FROM myaac_payment_audit WHERE environment=? AND event_type=? ORDER BY id DESC LIMIT 1',[$environment,$event])->fetch(PDO::FETCH_ASSOC);
                $result['archive'][$event]=$latest?['created_at'=>(int)$latest['created_at'],'metadata'=>json_decode($latest['after_json'],true,512,JSON_THROW_ON_ERROR)]:null;
                $alert($event.'_missing',$event==='archive_backup_created'?'Backup local ausente ou com mais de 24 horas':'Exportação da auditoria ausente ou com mais de 24 horas',!$latest||$now-(int)$latest['created_at']>86400?1:0);
            }
            return $result;
        });
    }
}
