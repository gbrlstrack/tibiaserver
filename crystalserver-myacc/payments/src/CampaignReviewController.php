<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;

final class CampaignReviewController
{
    public function __construct(private PDO $db,private array $options) {}
    private static function text(array $input,string $key,int $max=1000): string
    {
        $value=$input[$key]??null;
        if(!is_string($value)||trim($value)===''||strlen($value)>$max)throw new \DomainException('invalid_review_input');
        return trim($value);
    }
    private static function number(mixed $value): int
    {
        if(!is_string($value)||!preg_match('/^[1-9][0-9]{0,9}$/D',$value)||(int)$value>4294967295)throw new \DomainException('invalid_review_input');
        return (int)$value;
    }
    public function handle(string $method,array $input,int $actorId,array &$session): array
    {
        $view=['available'=>false,'error'=>null,'success'=>null,'cases'=>[],'case'=>null,'operation'=>[],
            'operations_report'=>null,'case_count'=>0,'page'=>1,'has_previous'=>false,'has_next'=>false,'launch'=>null,'csrf'=>'','action_key'=>'','environment'=>$this->options['environment']??'test'];
        $admin=$this->options['campaign_admin_account_id']??null;
        if(!is_int($admin)||$admin<=0||$actorId!==$admin){$view['error']='Acesso restrito à conta de Strack configurada para revisão.';return $view;}
        if(!isset($session['campaign_review_csrf'])||!is_string($session['campaign_review_csrf']))$session['campaign_review_csrf']=bin2hex(random_bytes(32));
        $view['csrf']=$session['campaign_review_csrf'];$view['action_key']=bin2hex(random_bytes(32));
        try {
            $service=new EntitlementService($this->db,$this->options);
            $id=isset($input['id'])?self::number($input['id']):null;
            if($method==='POST') {
                if(!is_string($input['csrf']??null)||!hash_equals($view['csrf'],$input['csrf']))throw new \DomainException('invalid_csrf');
                if(($input['confirm_effect']??'')!=='1')throw new \DomainException('confirmation_required');
                $action=self::text($input,'action',48);$reason=self::text($input,'reason');$key=self::text($input,'action_key',128);
                if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \DomainException('invalid_action_key');
                if($action==='resolve'&&$id) {
                    $decision=self::text($input,'decision',48);$data=['evidence'=>self::text($input,'evidence',4000)];
                    if($decision==='compensate')$data+=['account_id'=>self::number($input['account_id']??null),'product_type'=>self::text($input,'product_type',8),'quantity'=>self::number($input['quantity']??null)];
                    $service->resolveCase($id,$decision,$data,$actorId,$reason,$key);
                } elseif($action==='phase') {
                    $phaseAction=self::text($input,'phase_action',48);$data=[];
                    if($phaseAction==='create_launch')$data=['public_id'=>self::text($input,'public_id',64),'name'=>self::text($input,'name',120)];
                    $service->phaseTransition($phaseAction,$data,$actorId,$reason,$key,self::number($input['expected_revision']??null));
                } else throw new \DomainException('invalid_review_input');
                $view['success']='Decisão registrada com auditoria. Confira o comprovante e as pendências abaixo.';
            } elseif($method!=='GET')throw new \DomainException('invalid_review_input');
            $requestedPage=self::number($input['page']??'1');
            $view['case_count']=$service->countCases($actorId);
            $view['page']=min($requestedPage,max(1,intdiv($view['case_count']+49,50)));
            $view['has_previous']=$view['page']>1;$view['has_next']=$view['page']*50<$view['case_count'];
            $view['cases']=$service->listCases($actorId,50,($view['page']-1)*50);
            $view['operations_report']=(new CampaignOperations($this->db,$this->options))->report($actorId);
            if($id){$view['case']=$service->getCase($id,$actorId);if(!$view['case'])throw new \DomainException('review_case_not_found');}
            $q=$this->db->prepare('SELECT * FROM myaac_payment_campaign_environments WHERE environment=?');$q->execute([$this->options['environment']]);$view['operation']=$q->fetch(PDO::FETCH_ASSOC)?:[];
            if($view['operation']['launch_id']??null){$q=$this->db->prepare('SELECT public_id,name,opened_at,reset_status FROM myaac_payment_launches WHERE id=? AND environment=?');$q->execute([$view['operation']['launch_id'],$this->options['environment']]);$view['launch']=$q->fetch(PDO::FETCH_ASSOC)?:null;}
            $view['available']=true;
        } catch(\Throwable $error) {
            $messages=['invalid_csrf'=>'Sua sessão expirou. Recarregue a página.','confirmation_required'=>'Confirme o efeito concreto da ação.',
                'evidence_required'=>'Informe a evidência consultada no provedor.','financial_review'=>'O estado financeiro impede cumprir o contrato automaticamente. Registre a decisão adequada para o caso.',
                'provider_refresh_required'=>'A consulta ao provedor está indisponível; o caso permanece pendente.','launch_not_ready'=>'A abertura exige reset concluído e conferido. Nenhum benefício foi concedido.',
                'case_already_resolved'=>'Este caso já tem decisão. Consulte seu comprovante.','action_conflict'=>'Esta chave já foi usada para outra decisão. Recarregue a página.',
                'delivery_paused'=>'As entregas estão suspensas. O caso permanece pendente.','invalid_review_input'=>'Confira os campos, motivo e evidência da decisão.',
                'campaign_revision_conflict'=>'A configuração mudou. Recarregue antes de confirmar.'];
            $view['error']=$messages[$error->getMessage()]??'Não foi possível concluir a ação. Recarregue para conferir o estado e o comprovante antes de tentar novamente.';
        }
        return $view;
    }
}
