<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;

/** All publication and selection serialize on the same environment row. */
final class CampaignService
{
    private array $options;
    public function __construct(private PDO $db,array $options)
    {
        $this->options=$options+['environment'=>'test','campaigns_enabled'=>false,'campaign_admin_account_id'=>null,'allow_internal_offer'=>false];
        if (!in_array($this->options['environment'],['test','production'],true)
            || !is_bool($this->options['campaigns_enabled']) || !is_bool($this->options['allow_internal_offer'])) throw new \DomainException('invalid_configuration');
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    }
    private function query(string $sql,array $values=[]): \PDOStatement
    {
        $q=$this->db->prepare($sql);$q->execute($values);return $q;
    }
    private function authorize(int $actor): void
    {
        $configured=$this->options['campaign_admin_account_id'];
        if (!is_int($configured) || $configured<=0 || $actor!==$configured) throw new \DomainException('campaign_admin_forbidden');
    }
    /** Public for shared financial operations; the caller owns the transaction. */
    public function lockEnvironment(): array
    {
        if (!$this->db->inTransaction()) throw new \LogicException('transaction_required');
        $row=$this->query('SELECT * FROM myaac_payment_campaign_environments WHERE environment=? FOR UPDATE',[$this->options['environment']])->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new \DomainException('invalid_configuration');
        $row['revision']=(int)$row['revision'];return $row;
    }
    private function now(): int { return (int)$this->db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn(); }
    private function load(int $id): ?array
    {
        $row=$this->query('SELECT c.*,r.starts_at,r.ends_at,r.timezone,r.multiplier,r.restitution_enabled,r.launch_id,r.approval_seconds FROM myaac_payment_campaigns c JOIN myaac_payment_campaign_revisions r ON r.campaign_id=c.id AND r.revision=c.current_revision WHERE c.id=? AND c.environment=?',[$id,$this->options['environment']])->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        foreach (['id','current_revision','created_by','created_at','updated_at','starts_at','multiplier','approval_seconds'] as $key) $row[$key]=(int)$row[$key];
        foreach (['ends_at','closed_at','launch_id'] as $key) $row[$key]=$row[$key]===null?null:(int)$row[$key];
        $row['restitution_enabled']=(bool)$row['restitution_enabled'];
        $row['products']=$this->query('SELECT product_id FROM myaac_payment_campaign_products WHERE campaign_id=? AND revision=? ORDER BY product_id',[$id,$row['current_revision']])->fetchAll(PDO::FETCH_COLUMN);
        return $row;
    }
    private function decorate(array $row,int $now): array
    {
        $row['effective_state']=CampaignMath::effective($row['state'],$row['starts_at'],$row['ends_at'],$now);
        $row['order_count']=(int)$this->query('SELECT COUNT(*) FROM myaac_payment_campaign_order_snapshots WHERE campaign_id=?',[$row['id']])->fetchColumn();
        $row['preview']=$this->quantities($row['products'],$row['multiplier']);return $row;
    }
    private function quantities(array $products,int $multiplier): array
    {
        $result=[];
        foreach($products as $id) {
            $product=Catalog::get($id);
            try {$result[]=array_merge($product,CampaignMath::quantity($product['quantity'],$multiplier,$product['product_type']),['valid'=>true]);}
            catch(\DomainException $error) {
                if ($error->getMessage()!=='fractional_coins') throw $error;
                $result[]=array_merge($product,['original_quantity'=>$product['quantity'],'multiplier'=>$product['product_type']==='coins'?$multiplier:100,'bonus_quantity'=>null,'total_quantity'=>null,'valid'=>false,'error'=>'fractional_coins']);
            }
        }
        return $result;
    }
    public function list(int $actorId): array
    {
        $this->authorize($actorId);
        return AccountWriter::transaction($this->db,function() {
            $this->lockEnvironment();$now=$this->now();$rows=[];
            foreach($this->query('SELECT id FROM myaac_payment_campaigns WHERE environment=? ORDER BY id DESC',[$this->options['environment']])->fetchAll(PDO::FETCH_COLUMN) as $id) $rows[]=$this->decorate($this->load((int)$id),$now);
            return $rows;
        });
    }
    public function get(int $id,int $actorId): ?array
    {
        $this->authorize($actorId);
        return AccountWriter::transaction($this->db,function() use($id) {
            $this->lockEnvironment();$row=$this->load($id);return $row?$this->decorate($row,$this->now()):null;
        });
    }
    public function history(int $id,int $actorId): array
    {
        $this->authorize($actorId);
        return AccountWriter::transaction($this->db,function() use($id) {
            $this->lockEnvironment();if (!$this->load($id)) throw new \DomainException('campaign_not_found');
            $rows=$this->query('SELECT * FROM myaac_payment_campaign_revisions WHERE campaign_id=? ORDER BY revision DESC',[$id])->fetchAll(PDO::FETCH_ASSOC);
            foreach($rows as &$row) {
                foreach(['campaign_id','revision','starts_at','multiplier','approval_seconds','created_by','created_at'] as $key) $row[$key]=(int)$row[$key];
                foreach(['ends_at','launch_id'] as $key) $row[$key]=$row[$key]===null?null:(int)$row[$key];
                $row['restitution_enabled']=(bool)$row['restitution_enabled'];
                $row['products']=$this->query('SELECT product_id FROM myaac_payment_campaign_products WHERE campaign_id=? AND revision=? ORDER BY product_id',[$id,$row['revision']])->fetchAll(PDO::FETCH_COLUMN);
            }
            unset($row);return $rows;
        });
    }
    public function listLaunches(int $actorId): array
    {
        $this->authorize($actorId);
        $rows=$this->query('SELECT * FROM myaac_payment_launches WHERE environment=? ORDER BY id',[$this->options['environment']])->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as &$row) { $row['id']=(int)$row['id'];$row['opened_at']=$row['opened_at']===null?null:(int)$row['opened_at']; }
        unset($row);return $rows;
    }
    public function preview(array $input,int $actorId): array
    {
        $this->authorize($actorId);$clean=$this->validate($input);return $this->quantities($clean['products'],$clean['multiplier']);
    }
    public function offers(): array
    {
        return AccountWriter::transaction($this->db,function() {
            $env=$this->lockEnvironment();$now=$this->now();$rows=[];
            foreach(Catalog::all() as $product) $rows[]=$this->select($product['product_id'],$env,$now);
            return $rows;
        });
    }
    public function offer(string $productId): array
    {
        return AccountWriter::transaction($this->db,function() use($productId) {
            $env=$this->lockEnvironment();return $this->select($productId,$env,$this->now());
        });
    }
    public function selectForOrder(string $productId,?string $expectedRevision): array
    {
        if ($this->options['campaigns_enabled']!==true) throw new \DomainException('campaigns_disabled');
        $env=$this->lockEnvironment();$now=$this->now();
        if ($expectedRevision===null && $this->options['allow_internal_offer']!==true) throw new \DomainException('offer_revision_required');
        $offer=$this->select($productId,$env,$now);
        if ($expectedRevision!==null && !hash_equals($offer['offer_revision'],$expectedRevision)) throw new \DomainException('offer_outdated');
        if (!(bool)$env['sales_enabled']) throw new \DomainException('sales_disabled');
        return $offer+['created_at'=>$now,'approval_deadline'=>$now+86400];
    }
    private function select(string $productId,array $env,int $now): array
    {
        $product=Catalog::get($productId);$campaign=null;
        if ($this->options['campaigns_enabled']===true) {
            $rows=$this->query("SELECT c.id,c.state FROM myaac_payment_campaigns c JOIN myaac_payment_campaign_revisions r ON r.campaign_id=c.id AND r.revision=c.current_revision JOIN myaac_payment_campaign_products p ON p.campaign_id=c.id AND p.revision=c.current_revision WHERE c.environment=? AND c.state IN ('enabled','paused') AND p.product_id=? AND r.starts_at<=? AND (r.ends_at IS NULL OR r.ends_at>?) ORDER BY c.id",[$this->options['environment'],$productId,$now,$now])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)>1) throw new \DomainException('campaign_selection_conflict');
            if ($rows && $rows[0]['state']==='enabled') $campaign=$this->load((int)$rows[0]['id']);
        }
        $math=CampaignMath::quantity($product['quantity'],$campaign?$campaign['multiplier']:100,$product['product_type']);
        $offer=array_merge($product,$math,[
            'campaign_id'=>$campaign?$campaign['id']:null,'campaign_revision'=>$campaign?$campaign['current_revision']:null,
            'campaign_name'=>$campaign?$campaign['name']:null,'restitution_enabled'=>$campaign?$campaign['restitution_enabled']:false,
            'launch_id'=>$campaign?$campaign['launch_id']:null,'approval_seconds'=>86400,'policy_version'=>1,
            'starts_at'=>$campaign?$campaign['starts_at']:null,'ends_at'=>$campaign?$campaign['ends_at']:null,
            'timezone'=>$campaign?$campaign['timezone']:'UTC',
        ]);
        // The interval result is represented by the selected campaign/null. A
        // clock-only start/end change therefore invalidates an old offer too.
        $offer['offer_revision']=hash('sha256',json_encode([$this->options['environment'],$this->options['campaigns_enabled'],$env['revision'],$offer],JSON_THROW_ON_ERROR));
        return $offer;
    }
    private function validate(array $input): array
    {
        $clean=[];
        $public=$input['public_id']??null;$name=$input['name']??null;
        if (!is_string($public) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$public) || !is_string($name) || trim($name)==='' || mb_strlen($name)>120) throw new \DomainException('invalid_campaign');
        $clean['public_id']=$public;$clean['name']=trim($name);
        if (($input['environment']??$this->options['environment'])!==$this->options['environment']) throw new \DomainException('campaign_contract_locked');
        $clean['environment']=$this->options['environment'];
        $start=$input['starts_at']??null;$end=$input['ends_at']??null;
        if (!is_int($start) || $start<0 || $start>4294967295 || ($end!==null && (!is_int($end) || $end<=$start || $end>4294967295))) throw new \DomainException('invalid_period');
        $clean['starts_at']=$start;$clean['ends_at']=$end;
        $zone=$input['timezone']??null;
        if (!is_string($zone) || !in_array($zone,\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC),true)) throw new \DomainException('invalid_timezone');
        $clean['timezone']=$zone;
        $multiplier=$input['multiplier']??null;
        if (!is_int($multiplier) || $multiplier<100 || $multiplier>1000) throw new \DomainException('invalid_multiplier');
        $clean['multiplier']=$multiplier;
        $restitution=$input['restitution_enabled']??false;$launch=$input['launch_id']??null;
        if (!is_bool($restitution) || ($launch!==null && (!is_int($launch) || $launch<=0)) || ($restitution && $launch===null) || (!$restitution && $launch!==null)) throw new \DomainException('invalid_campaign');
        $clean['restitution_enabled']=$restitution;$clean['launch_id']=$launch;
        if (isset($input['approval_seconds']) && $input['approval_seconds']!==86400) throw new \DomainException('invalid_campaign');
        $clean['approval_seconds']=86400;
        $products=$input['products']??null;
        if (!is_array($products) || !$products || !array_is_list($products)) throw new \DomainException('invalid_campaign');
        foreach($products as $product) { if(!is_string($product)) throw new \DomainException('unknown_product'); Catalog::get($product); }
        $products=array_values(array_unique($products));sort($products,SORT_STRING);$clean['products']=$products;return $clean;
    }
    private function launch(array $input): void
    {
        if ($input['launch_id']===null) return;
        $row=$this->query('SELECT id FROM myaac_payment_launches WHERE id=? AND environment=? FOR UPDATE',[$input['launch_id'],$this->options['environment']])->fetchColumn();
        if (!$row) throw new \DomainException('invalid_campaign');
    }
    private function assertQuantities(array $row): void
    {
        foreach($row['products'] as $id) { $p=Catalog::get($id);CampaignMath::quantity($p['quantity'],$row['multiplier'],$p['product_type']); }
    }
    private function assertNoOverlap(array $row,?int $id): void
    {
        $rows=$this->query("SELECT c.id,r.starts_at,r.ends_at,p.product_id FROM myaac_payment_campaigns c JOIN myaac_payment_campaign_revisions r ON r.campaign_id=c.id AND r.revision=c.current_revision JOIN myaac_payment_campaign_products p ON p.campaign_id=c.id AND p.revision=c.current_revision WHERE c.environment=? AND c.state IN ('enabled','paused') ORDER BY c.id",[$this->options['environment']])->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as $other) {
            if ((int)$other['id']===$id || !in_array($other['product_id'],$row['products'],true)) continue;
            if(CampaignMath::overlaps($row['starts_at'],$row['ends_at'],(int)$other['starts_at'],$other['ends_at']===null?null:(int)$other['ends_at'])) throw new \DomainException('campaign_overlap');
        }
    }
    private function insertRevision(int $id,int $revision,array $row,int $actor,string $reason,int $now): void
    {
        $this->query('INSERT INTO myaac_payment_campaign_revisions(campaign_id,revision,starts_at,ends_at,timezone,multiplier,restitution_enabled,launch_id,approval_seconds,created_by,reason,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$revision,$row['starts_at'],$row['ends_at'],$row['timezone'],$row['multiplier'],(int)$row['restitution_enabled'],$row['launch_id'],86400,$actor,$reason,$now]);
        foreach($row['products'] as $product) $this->query('INSERT INTO myaac_payment_campaign_products(campaign_id,revision,product_id) VALUES(?,?,?)',[$id,$revision,$product]);
    }
    private function mutate(string $action,array $payload,int $actor,string $reason,string $key,callable $callback): array
    {
        $this->authorize($actor);
        if(trim($reason)==='' || mb_strlen($reason)>1000) throw new \DomainException('reason_required');
        if(!preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$key)) throw new \DomainException('invalid_action_key');
        $hash=hash('sha256',json_encode([$action,$actor,$reason,$payload],JSON_THROW_ON_ERROR));
        return AccountWriter::transaction($this->db,function() use($action,$payload,$actor,$reason,$key,$hash,$callback) {
            $this->lockEnvironment();$now=$this->now();
            $previous=$this->query('SELECT * FROM myaac_payment_actions WHERE environment=? AND action_key=?',[$this->options['environment'],$key])->fetch(PDO::FETCH_ASSOC);
            if($previous) {
                if(!hash_equals($previous['request_hash'],$hash) || (int)$previous['actor_id']!==$actor || $previous['action']!==$action) throw new \DomainException('action_conflict');
                return json_decode($previous['result_json'],true,512,JSON_THROW_ON_ERROR);
            }
            [$before,$id]=$callback($now);
            $this->query('UPDATE myaac_payment_campaign_environments SET revision=revision+1,updated_at=? WHERE environment=?',[$now,$this->options['environment']]);
            $result=$this->decorate($this->load($id),$now);
            $this->query('INSERT INTO myaac_payment_audit(environment,event_type,actor_type,actor_id,campaign_id,correlation_id,reason,before_json,after_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)',[$this->options['environment'],'campaign_'.$action,'admin',$actor,$id,$key,$reason,$before===null?null:json_encode($before,JSON_THROW_ON_ERROR),json_encode($result,JSON_THROW_ON_ERROR),$now]);
            $this->query('INSERT INTO myaac_payment_actions(environment,action_key,actor_id,action,request_hash,result_json,created_at) VALUES(?,?,?,?,?,?,?)',[$this->options['environment'],$key,$actor,$action,$hash,json_encode($result,JSON_THROW_ON_ERROR),$now]);
            return $result;
        });
    }
    public function save(?int $id,array $input,int $actorId,string $reason,string $actionKey,?int $expectedRevision): array
    {
        $this->authorize($actorId);
        // Normalize keys so equivalent form submissions have a stable action hash.
        $row=$this->validate($input);
        return $this->mutate('save',[$id,$row,$expectedRevision],$actorId,$reason,$actionKey,function(int $now) use($id,$row,$actorId,$reason,$expectedRevision) {
            $before=$id===null?null:$this->load($id);
            if ($id!==null && !$before) throw new \DomainException('campaign_not_found');
            if ($before && $expectedRevision!==$before['current_revision']) throw new \DomainException('campaign_revision_conflict');
            if ($before && $before['state']==='closed') throw new \DomainException('campaign_closed');
            if ($before && $before['state']!=='draft' && $before['ends_at']!==null && $now>=$before['ends_at']) throw new \DomainException('campaign_expired');
            if ($before && $row['public_id']!==$before['public_id']) throw new \DomainException('campaign_contract_locked');
            if ($before) {
                $hasOrders=(int)$this->query('SELECT COUNT(*) FROM myaac_payment_campaign_order_snapshots WHERE campaign_id=?',[$id])->fetchColumn()>0;
                if ($hasOrders && ($row['restitution_enabled']!==$before['restitution_enabled'] || $row['launch_id']!==$before['launch_id'])) throw new \DomainException('campaign_contract_locked');
                // An edit cannot backdate the end or move an accepted start into
                // the future; purchases already contracted retain their terms.
                if ($before['state']!=='draft' && (($row['ends_at']!==null && $row['ends_at']<=$now) || ($before['starts_at']<=$now && $row['starts_at']!==$before['starts_at']))) throw new \DomainException('invalid_period');
            }
            $this->launch($row);
            if ($before && in_array($before['state'],['enabled','paused'],true)) { $this->assertQuantities($row);$this->assertNoOverlap($row,$id); }
            if ($id===null) {
                if($expectedRevision!==null) throw new \DomainException('campaign_revision_conflict');
                if($this->query('SELECT id FROM myaac_payment_campaigns WHERE environment=? AND public_id=?',[$this->options['environment'],$row['public_id']])->fetchColumn()) throw new \DomainException('invalid_campaign');
                $this->query('INSERT INTO myaac_payment_campaigns(public_id,name,environment,state,current_revision,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)',[$row['public_id'],$row['name'],$this->options['environment'],'draft',1,$actorId,$now,$now]);
                $id=(int)$this->db->lastInsertId();$revision=1;
            } else {
                $revision=$before['current_revision']+1;
                $this->query('UPDATE myaac_payment_campaigns SET name=?,current_revision=?,updated_at=? WHERE id=?',[$row['name'],$revision,$now,$id]);
            }
            $this->insertRevision($id,$revision,$row,$actorId,$reason,$now);return [$before,$id];
        });
    }
    public function transition(int $id,string $action,int $actorId,string $reason,string $actionKey,int $expectedRevision): array
    {
        if(!in_array($action,['enable','pause','resume','close'],true)) throw new \DomainException('invalid_campaign');
        return $this->mutate($action,[$id,$expectedRevision],$actorId,$reason,$actionKey,function(int $now) use($id,$action,$actorId,$reason,$expectedRevision) {
            $before=$this->load($id);
            if(!$before) throw new \DomainException('campaign_not_found');
            if($before['current_revision']!==$expectedRevision) throw new \DomainException('campaign_revision_conflict');
            if($before['state']==='closed') throw new \DomainException('campaign_closed');
            if($action!=='close' && $before['ends_at']!==null && $now>=$before['ends_at']) throw new \DomainException('campaign_expired');
            $valid=['enable'=>'draft','pause'=>'enabled','resume'=>'paused'];
            if($action!=='close' && $before['state']!==$valid[$action]) throw new \DomainException('invalid_campaign');
            $state=['enable'=>'enabled','pause'=>'paused','resume'=>'enabled','close'=>'closed'][$action];
            if(in_array($state,['enabled','paused'],true)) { $this->launch($before);$this->assertQuantities($before);$this->assertNoOverlap($before,$id); }
            $revision=$before['current_revision']+1;
            $this->insertRevision($id,$revision,$before,$actorId,$reason,$now);
            $this->query('UPDATE myaac_payment_campaigns SET state=?,current_revision=?,closed_at=?,updated_at=? WHERE id=?',[$state,$revision,$action==='close'?$now:null,$now,$id]);
            return [$before,$id];
        });
    }
}
