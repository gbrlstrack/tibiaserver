<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;

/** One reviewed beta configuration; never opens a launch or changes balances/sales. */
final class CampaignActivation
{
    public const CAMPAIGN='beta-2026';
    public const LAUNCH='lancamento-oficial';
    public const LAUNCH_NAME='Lançamento oficial';
    private int $actor;
    private string $environment;
    public function __construct(private PDO $db,private array $options,private ?int $launchId=null)
    {
        $this->actor=$options['campaign_admin_account_id']??0;$this->environment=$options['environment']??'';
        if($this->actor<=0||!is_int($options['campaign_admin_account_id']??null)||!in_array($this->environment,['test','production'],true)||!is_bool($options['campaigns_enabled']??false))throw new \DomainException('invalid_configuration');
        if(isset($options['before_activation_publish'])&&($this->environment!=='test'||!is_callable($options['before_activation_publish'])))throw new \DomainException('invalid_configuration');
        if($this->launchId!==null&&$this->launchId<=0)throw new \DomainException('invalid_activation_request');
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    }
    private function query(string $sql,array $values=[]): \PDOStatement
    {
        $q=$this->db->prepare($sql);$q->execute($values);return $q;
    }
    private function inspect(array $options): array
    {
        $version=(int)$this->db->query('SELECT MAX(version) FROM myaac_payment_schema')->fetchColumn();
        if($version!==4)throw new \DomainException('campaign_schema_not_ready');
        if(!$this->query('SELECT id FROM accounts WHERE id=?',[$this->actor])->fetchColumn())throw new \DomainException('campaign_admin_forbidden');
        $service=new CampaignService($this->db,$options);
        $env=$service->lockEnvironment();$campaigns=$service->list($this->actor);$target=null;$others=[];
        foreach($campaigns as $campaign){
            if($campaign['public_id']===self::CAMPAIGN)$target=$campaign;
            elseif(in_array($campaign['state'],['enabled','paused'],true))$others[]=['id'=>$campaign['id'],'public_id'=>$campaign['public_id'],'state'=>$campaign['state']];
        }
        if(!$target)throw new \DomainException('beta_campaign_missing');
        $blockers=[];
        if($env['phase']!=='beta'||(int)$env['sales_enabled']!==1||(int)$env['deliveries_enabled']!==1||($options['sales_enabled']??false)!==true)$blockers[]='beta_operation_not_ready';
        if($others)$blockers[]='other_reserved_campaigns';
        if(!in_array('coins_100',$target['products'],true))$blockers[]='required_product_missing';
        if(!in_array($target['state'],['draft','enabled','paused'],true)||$target['starts_at']>(int)$this->db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn()||$target['ends_at']!==null)$blockers[]='beta_period_or_state_changed';
        $launches=$service->listLaunches($this->actor);$launch=null;$configuredLaunch=null;
        foreach($launches as $row){
            if($this->launchId!==null?(int)$row['id']===$this->launchId:$row['public_id']===self::LAUNCH)$launch=$row;
            if($env['launch_id']!==null&&(int)$row['id']===(int)$env['launch_id'])$configuredLaunch=$row;
        }
        if($configuredLaunch){
            $configuredLaunch['rights_count']=(int)$this->query('SELECT COUNT(*) FROM myaac_payment_rights WHERE launch_id=?',[$configuredLaunch['id']])->fetchColumn();
            $configuredLaunch['reset_steps_count']=(int)$this->query('SELECT COUNT(*) FROM myaac_payment_reset_steps WHERE launch_id=?',[$configuredLaunch['id']])->fetchColumn();
        }
        if($this->launchId!==null&&!$launch)$blockers[]='selected_launch_missing';
        if($launch&&(($this->launchId===null&&$launch['name']!==self::LAUNCH_NAME)||$launch['opened_at']!==null||$launch['reset_status']!=='not_started'||$launch['reset_completed_at']!==null))$blockers[]='launch_contract_changed';
        if($env['launch_id']!==null&&(!$launch||(int)$env['launch_id']!==(int)$launch['id']))$blockers[]='other_launch_configured';
        if($launch&&$env['launch_id']===null)$blockers[]='launch_not_linked_to_environment';
        if($launch&&(int)$this->query('SELECT COUNT(*) FROM myaac_payment_reset_steps WHERE launch_id=?',[$launch['id']])->fetchColumn()>0)$blockers[]='reset_already_prepared';
        $promiseChanges=!$target['restitution_enabled']||!$launch||(int)$target['launch_id']!==(int)$launch['id'];
        if($promiseChanges&&$target['order_count']>0)$blockers[]='campaign_contract_locked';
        $ready=$launch&&$target['multiplier']===200&&$target['restitution_enabled']&&(int)$target['launch_id']===(int)$launch['id']&&$target['state']==='enabled'&&$target['effective_state']==='active';
        if(($options['campaigns_enabled']??false)===true&&!$ready)$blockers[]='enabled_configuration_inconsistent';
        $packages=[];
        foreach(Catalog::all() as $p){$selected=in_array($p['product_id'],$target['products'],true);$math=CampaignMath::quantity($p['quantity'],$selected?200:100,$p['product_type']);$packages[]=$p+$math+['selected'=>$selected,'restitution_enabled'=>$selected];}
        return ['environment'=>$this->environment,'campaigns_enabled'=>($options['campaigns_enabled']??false)===true,'operation'=>$env,'campaign'=>$target,
            'proposed'=>['multiplier'=>200,'restitution_enabled'=>true,'launch_id'=>$launch['id']??$this->launchId,'launch_public_id'=>$launch['public_id']??($this->launchId===null?self::LAUNCH:null),'launch_name'=>$launch['name']??($this->launchId===null?self::LAUNCH_NAME:null),'products'=>$target['products']],
            'launch'=>$launch,'configured_launch'=>$configuredLaunch,'available_launches'=>$launches,'other_reserved_campaigns'=>$others,'packages'=>$packages,'blockers'=>array_values(array_unique($blockers)),
            'database_ready'=>(bool)$ready,'ready_to_apply'=>!$blockers,'active'=>(bool)$ready&&!$blockers&&($options['campaigns_enabled']??false)===true,'reset'=>false,'opens_launch'=>false];
    }
    public function check(): array
    {
        return AccountWriter::transaction($this->db,fn():array=>$this->inspect($this->options));
    }
    private function sameCampaign(array $a,array $b): bool
    {
        foreach(['id','public_id','name','environment','state','current_revision','starts_at','ends_at','timezone','multiplier','restitution_enabled','launch_id','products'] as $key)if(($a[$key]??null)!==($b[$key]??null))return false;
        return true;
    }
    public function apply(string $path,string $expectedHash,int $expectedRevision): array
    {
        if($expectedRevision<=0||!preg_match('/^[a-f0-9]{64}$/D',$expectedHash))throw new \DomainException('invalid_activation_request');
        $lock='campaign-activation-'.substr(hash('sha256',(string)$this->db->query('SELECT DATABASE()')->fetchColumn().$this->environment),0,32);
        if((int)$this->query('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)throw new \DomainException('activation_already_running');
        try{
            return CampaignAccessConfig::enableCampaigns($path,$this->actor,$expectedHash,function(array $config,callable $publish)use($expectedHash,$expectedRevision):array{
                foreach(['db_dsn','db_user','db_password','environment','campaign_admin_account_id','sales_enabled','campaigns_enabled'] as $field)if(($config[$field]??null)!==($this->options[$field]??null))throw new \DomainException('configuration_changed');
                $prefix='activate-beta-2026-'.$expectedRevision.'-'.substr($expectedHash,0,16);
                $prepared=AccountWriter::transaction($this->db,function()use($config,$prefix,$expectedRevision):array{
                    $report=$this->inspect($config);if($report['blockers'])throw new \DomainException($report['blockers'][0]);
                    $current=$report['campaign'];$service=new CampaignService($this->db,$config);
                    if($current['current_revision']!==$expectedRevision){
                        $prior=null;
                        foreach(['-enable','-resume','-save'] as $suffix){$row=$this->query('SELECT actor_id,result_json FROM myaac_payment_actions WHERE environment=? AND action_key=?',[$this->environment,$prefix.$suffix])->fetch(PDO::FETCH_ASSOC);if($row&&(int)$row['actor_id']===$this->actor){$prior=json_decode($row['result_json'],true,32,JSON_THROW_ON_ERROR);break;}}
                        if(!$prior||!$this->sameCampaign($current,$prior)||!$report['database_ready'])throw new \DomainException('campaign_revision_conflict');
                    }
                    $launch=$report['launch'];
                    if(!$launch){
                        if($this->launchId!==null)throw new \DomainException('selected_launch_missing');
                        (new EntitlementService($this->db,$config))->phaseTransition('create_launch',['public_id'=>self::LAUNCH,'name'=>self::LAUNCH_NAME],$this->actor,'Configure official restitution destination only; do not open or reset',$prefix.'-launch',(int)$report['operation']['revision']);
                        $report=$this->inspect($config);$launch=$report['launch'];
                    }
                    if($current['multiplier']!==200||!$current['restitution_enabled']||(int)$current['launch_id']!==(int)$launch['id']){
                        $input=array_intersect_key($current,array_flip(['public_id','name','environment','starts_at','ends_at','timezone','products']));
                        $input+=['multiplier'=>200,'restitution_enabled'=>true,'launch_id'=>(int)$launch['id']];
                        $current=$service->save((int)$current['id'],$input,$this->actor,'Beta coins total 2.00x and restitution at official launch for new orders',$prefix.'-save',(int)$current['current_revision']);
                    }
                    if($current['state']!=='enabled'){
                        $action=$current['state']==='draft'?'enable':'resume';
                        $current=$service->transition((int)$current['id'],$action,$this->actor,'Enable reviewed beta offer for new orders',$prefix.'-'.$action,(int)$current['current_revision']);
                    }
                    $verified=$this->inspect($config);if($verified['blockers']||!$verified['database_ready'])throw new \DomainException('activation_verification_failed');
                    return $current;
                });
                // Preparation is committed before publication. Re-lock the environment so
                // no administrator can change any affected offer while the flag is written.
                return AccountWriter::transaction($this->db,function()use($config,$publish,$prepared):array{
                    $report=$this->inspect($config);
                    if($report['blockers']||!$report['database_ready']||!$this->sameCampaign($report['campaign'],$prepared))throw new \DomainException('activation_verification_failed');
                    $service=new CampaignService($this->db,array_replace($config,['campaigns_enabled'=>true]));$offers=$service->offers();
                    foreach($offers as $offer){
                        $selected=in_array($offer['product_id'],$prepared['products'],true);
                        if($selected&&((int)$offer['campaign_id']!==(int)$prepared['id']||!$offer['restitution_enabled']||(int)$offer['launch_id']!==(int)$prepared['launch_id']||$offer['multiplier']!==($offer['product_type']==='coins'?200:100)))throw new \DomainException('activation_verification_failed');
                        if(!$selected&&($offer['campaign_id']!==null||$offer['restitution_enabled']))throw new \DomainException('activation_verification_failed');
                    }
                    (new CampaignAudit($this->db,$this->environment))->event('campaign_activation_checked',['campaign_id'=>(int)$prepared['id']],[],['revision'=>$prepared['current_revision'],'multiplier'=>200,'restitution_enabled'=>true,'launch_id'=>$prepared['launch_id']],'Validated immediately before publishing the global campaign flag',$this->actor);
                    if(isset($this->options['before_activation_publish']))($this->options['before_activation_publish'])();
                    $publish();
                    return ['campaign_id'=>$prepared['id'],'campaign_revision'=>$prepared['current_revision'],'launch_id'=>$prepared['launch_id'],'packages'=>$report['packages'],'active'=>true,'reset'=>false,'opens_launch'=>false];
                });
            });
        }finally{$this->query('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
}
