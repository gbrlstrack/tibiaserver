<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;

/** One explicitly authorized bonus correction. Never changes the original contract. */
final class CampaignBonusCompensation
{
    private string $environment;
    public function __construct(private PDO $db,private array $options,private $providerPayment)
    {
        $this->environment=$options['environment']??'';
        if(!in_array($this->environment,['production','test'],true)||!is_callable($providerPayment))throw new \DomainException('invalid_configuration');
    }
    private function query(string $sql,array $values=[]): \PDOStatement{$q=$this->db->prepare($sql);$q->execute($values);return $q;}
    private function authorize(int $actor):void{
        if(!is_int($this->options['campaign_admin_account_id']??null)||$actor<=0||$actor!==$this->options['campaign_admin_account_id'])throw new \DomainException('campaign_admin_forbidden');
    }
    public static function request(array $input):array
    {
        $out=[];
        foreach(['order_public_id','external_id','reason']as$key){if(!is_string($input[$key]??null))throw new \DomainException('invalid_bonus_request');$out[$key]=trim($input[$key]);}
        if(!preg_match('/^[a-f0-9]{32}$/D',$out['order_public_id'])||!preg_match('/^[0-9]{1,128}$/D',$out['external_id'])||$out['reason']===''||strlen($out['reason'])>1000)throw new \DomainException('invalid_bonus_request');
        foreach(['payment_id','account_id','original_quantity','bonus_quantity','amount_cents']as$key){if(!is_int($input[$key]??null)||$input[$key]<=0||$input[$key]>($key==='payment_id'?PHP_INT_MAX:AccountWriter::UINT32_MAX))throw new \DomainException('invalid_bonus_request');$out[$key]=$input[$key];}
        return $out;
    }
    private function hash(array $request,int $actor):string{return hash('sha256',json_encode([$this->environment,$actor,$request],JSON_THROW_ON_ERROR));}
    private function actionKey(string $hash):string{return 'manual-campaign-bonus-'.$hash;}
    private function caseFor(array $request,bool $lock=false):?array
    {
        return $this->query("SELECT * FROM myaac_payment_review_cases WHERE environment=? AND payment_id=? AND reason='manual_campaign_bonus'".($lock?' FOR UPDATE':''),[$this->environment,$request['payment_id']])->fetch(PDO::FETCH_ASSOC)?:null;
    }
    private function ownedCase(array $case,string $hash,array $request):void
    {
        $evidence=json_decode($case['evidence_json'],true,32,JSON_THROW_ON_ERROR);
        if(($evidence['request_hash']??null)!==$hash||($evidence['request']??null)!==$request)throw new \DomainException('bonus_request_conflict');
    }
    private function remote(array $request):array
    {
        if($this->db->inTransaction())throw new \LogicException('provider_call_inside_transaction');
        $payment=($this->providerPayment)($request['external_id']);
        if(!is_array($payment))throw new \DomainException('bonus_provider_invalid');
        $this->verified($request,$payment);return $payment;
    }
    private function verified(array $request,array $payment):void
    {
        $this->providerIdentity($request,$payment);
        if(($payment['status']??null)!=='approved'||($payment['refunded_cents']??null)!==0||($payment['amount_cents']??null)!==$request['amount_cents']||($payment['currency']??null)!=='BRL'||!is_int($payment['provider_updated_at']??null)||!is_int($payment['provider_approved_at']??null))throw new \DomainException('bonus_provider_invalid');
    }
    private function providerIdentity(array $request,array $payment):void
    {
        if(($payment['provider']??null)!=='mercadopago'||($payment['environment']??null)!==$this->environment||($payment['external_id']??null)!==$request['external_id']||($payment['order_public_id']??null)!==$request['order_public_id']||($payment['receiver_id']??null)!==($this->options['receiver_id']??null)||($this->options['receiver_id']??'')==='')throw new \DomainException('bonus_provider_invalid');
    }
    private function inspect(array $request,array $verified,?int $ownCase=null,bool $lock=false,bool $allowOlderLocal=false):array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $order=$this->query('SELECT * FROM myaac_payment_orders WHERE public_id=? AND environment=?'.$suffix,[$request['order_public_id'],$this->environment])->fetch(PDO::FETCH_ASSOC);
        if(!$order)throw new \DomainException('bonus_order_not_found');
        $payment=$this->query('SELECT * FROM myaac_provider_payments WHERE id=?'.$suffix,[$request['payment_id']])->fetch(PDO::FETCH_ASSOC);
        $delivery=$this->query('SELECT * FROM myaac_payment_deliveries WHERE order_id=?'.$suffix,[$order['id']])->fetch(PDO::FETCH_ASSOC);
        if((int)$order['account_id']!==$request['account_id']||$order['product_type']!=='coins'||(int)$order['quantity']!==$request['original_quantity']||(int)$order['amount_cents']!==$request['amount_cents']||$order['currency']!=='BRL'||$order['financial_status']!=='approved'||$order['delivery_status']!=='delivered'||$order['review_reason']!==null||!$delivery||$delivery['product_type']!=='coins'||(int)$delivery['quantity']!==$request['original_quantity']||(int)$delivery['payment_id']!==$request['payment_id'])throw new \DomainException('bonus_original_contract_mismatch');
        if(!$payment||(int)$payment['order_id']!==(int)$order['id']||$payment['provider']!=='mercadopago'||$payment['environment']!==$this->environment||$payment['external_id']!==$request['external_id']||$payment['receiver_id']!==$this->options['receiver_id']||$payment['status']!=='approved'||(int)$payment['refunded_cents']!==0||(int)$payment['amount_cents']!==$request['amount_cents']||$payment['currency']!=='BRL'||$payment['review_reason']!==null)throw new \DomainException('bonus_payment_not_clean');
        if((int)$payment['provider_updated_at']>$verified['provider_updated_at']||(!$allowOlderLocal&&(int)$payment['provider_updated_at']!==$verified['provider_updated_at'])||($payment['provider_approved_at']!==null&&(int)$payment['provider_approved_at']!==$verified['provider_approved_at']))throw new \DomainException('bonus_provider_version_changed');
        if($this->query('SELECT order_id FROM myaac_payment_campaign_order_snapshots WHERE order_id=?'.$suffix,[$order['id']])->fetchColumn()||$this->query('SELECT id FROM myaac_payment_rights WHERE order_id=?'.$suffix,[$order['id']])->fetchColumn())throw new \DomainException('bonus_order_has_campaign_contract');
        if($this->query('SELECT id FROM myaac_payment_review_cases WHERE order_id=? AND id<>? LIMIT 1'.$suffix,[$order['id'],$ownCase??0])->fetchColumn())throw new \DomainException('bonus_order_has_other_case');
        if($this->query('SELECT x.id FROM myaac_payment_compensations x JOIN myaac_payment_review_cases c ON c.id=x.case_id WHERE c.order_id=? LIMIT 1'.$suffix,[$order['id']])->fetchColumn())throw new \DomainException('bonus_already_compensated');
        return ['order'=>$order,'payment'=>$payment,'delivery'=>$delivery];
    }
    private function lockEnvironment():array
    {
        if(!$this->db->inTransaction())throw new \LogicException('transaction_required');
        $environment=$this->query('SELECT * FROM myaac_payment_campaign_environments WHERE environment=? FOR UPDATE',[$this->environment])->fetch(PDO::FETCH_ASSOC);
        if(!$environment)throw new \DomainException('campaign_environment_missing');
        if($environment['phase']==='reset_em_manutencao'||(int)$environment['deliveries_enabled']!==1)throw new \DomainException('delivery_paused');
        return $environment;
    }
    public function check(array $input,int $actor):array
    {
        $this->authorize($actor);
        if($this->db->inTransaction())throw new \LogicException('provider_call_inside_transaction');
        $request=self::request($input);$hash=$this->hash($request,$actor);$case=$this->caseFor($request);
        if($case)$this->ownedCase($case,$hash,$request);
        // GET only: no observations, cases, audit, balance writes or migrations.
        if($case&&$case['state']==='resolved'){
            $current=($this->providerPayment)($request['external_id']);
            if(!is_array($current))throw new \DomainException('bonus_provider_invalid');
            $this->providerIdentity($request,$current);
            $receipt=$this->query('SELECT id FROM myaac_payment_compensations WHERE case_id=?',[$case['id']])->fetchColumn();
            return ['eligible'=>false,'already_compensated'=>(bool)$receipt,'case_id'=>(int)$case['id'],'request'=>$request,'current_provider_status'=>$current['status']??'unknown','current_refunded_cents'=>(int)($current['refunded_cents']??0)];
        }
        $verified=$this->remote($request);
        $environment=$this->query('SELECT phase,deliveries_enabled FROM myaac_payment_campaign_environments WHERE environment=?',[$this->environment])->fetch(PDO::FETCH_ASSOC);
        if(!$environment||$environment['phase']==='reset_em_manutencao'||(int)$environment['deliveries_enabled']!==1)throw new \DomainException('delivery_paused');
        $rows=$this->inspect($request,$verified,$case?(int)$case['id']:null,false,true);
        $refreshRequired=(int)$rows['payment']['provider_updated_at']!==$verified['provider_updated_at'];
        return ['eligible'=>!$refreshRequired,'local_refresh_required'=>$refreshRequired,'environment'=>$this->environment,'actor_id'=>$actor,'request'=>$request,'order_id'=>(int)$rows['order']['id'],'case_id'=>$case?(int)$case['id']:null,'original_delivered'=>$request['original_quantity'],'additional_coins'=>$request['bonus_quantity'],'price_unchanged'=>true,'contract_unchanged'=>true,'provider_updated_at'=>$verified['provider_updated_at'],'action_key'=>$this->actionKey($hash)];
    }
    public function apply(array $input,int $actor):array
    {
        $this->authorize($actor);
        if($this->db->inTransaction())throw new \LogicException('provider_call_inside_transaction');
        $request=self::request($input);$hash=$this->hash($request,$actor);$latest=[];
        $resolveInput=static fn(array $case):array=>['evidence'=>$case['evidence_json'],'account_id'=>$request['account_id'],'product_type'=>'coins','quantity'=>$request['bonus_quantity']];
        $service=new EntitlementService($this->db,array_replace($this->options,[
            'refresh_payment'=>function(string $external)use($request,&$latest):void{
                if($external!==$request['external_id'])throw new \DomainException('bonus_payment_not_clean');
                $latest=$this->remote($request);
                (new PaymentService($this->db,$this->options))->refreshVerifiedPayment($latest);
            },
            'compensation_guard'=>function(array $order,?array $payment,?array $right,array $case,array $data)use($request,$hash,&$latest):void{
                $this->ownedCase($case,$hash,$request);
                if($case['reason']!=='manual_campaign_bonus'||(int)$case['payment_id']!==$request['payment_id']||(int)$case['order_id']!==(int)$order['id']||$right!==null||!$payment||$data['account_id']!==$request['account_id']||$data['product_type']!=='coins'||$data['quantity']!==$request['bonus_quantity'])throw new \DomainException('bonus_original_contract_mismatch');
                $this->verified($request,$latest);
                $this->inspect($request,$latest,(int)$case['id'],true);
                (new CampaignAudit($this->db,$this->environment))->event('manual_bonus_verified',['order_id'=>(int)$order['id'],'payment_id'=>(int)$payment['id'],'case_id'=>(int)$case['id']],[],['request_hash'=>$hash,'provider_updated_at'=>$latest['provider_updated_at'],'additional_coins'=>$request['bonus_quantity']],'Verified original purchase; contract remains unchanged');
            },
        ]));
        $existing=$this->caseFor($request);
        if($existing){$this->ownedCase($existing,$hash,$request);if($existing['state']==='resolved')return $service->resolveCase((int)$existing['id'],'compensate',$resolveInput($existing),$actor,$request['reason'],$this->actionKey($hash));}
        $latest=$this->remote($request);
        (new PaymentService($this->db,$this->options))->refreshVerifiedPayment($latest);
        $case=AccountWriter::transaction($this->db,function()use($request,$hash,$actor,&$latest):array{
            $this->lockEnvironment();
            $case=$this->caseFor($request);
            if($case){$this->ownedCase($case,$hash,$request);if($case['state']==='resolved')return $case;}
            $rows=$this->inspect($request,$latest,$case?(int)$case['id']:null,true);
            if($case)return $this->caseFor($request,true);
            $now=(int)$this->db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
            $evidence=CampaignAudit::json(['request_hash'=>$hash,'request'=>$request,'verified_payment'=>array_intersect_key($latest,array_flip(['provider','environment','external_id','order_public_id','receiver_id','amount_cents','currency','status','refunded_cents','provider_updated_at','provider_approved_at']))]);
            $this->query("INSERT INTO myaac_payment_review_cases(environment,order_id,payment_id,reason,evidence_json,case_key,created_at,updated_at) VALUES(?,?,?,'manual_campaign_bonus',?,?,?,?)",[$this->environment,$rows['order']['id'],$request['payment_id'],$evidence,'payment:'.$request['payment_id'].':manual_campaign_bonus',$now,$now]);
            $id=(int)$this->db->lastInsertId();
            (new CampaignAudit($this->db,$this->environment))->event('manual_bonus_requested',['order_id'=>(int)$rows['order']['id'],'payment_id'=>$request['payment_id'],'case_id'=>$id],[],['request_hash'=>$hash,'original_quantity'=>$request['original_quantity'],'additional_coins'=>$request['bonus_quantity']],$request['reason'],$actor);
            return $this->query('SELECT * FROM myaac_payment_review_cases WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        });
        return $service->resolveCase((int)$case['id'],'compensate',$resolveInput($case),$actor,$request['reason'],$this->actionKey($hash));
    }
}
