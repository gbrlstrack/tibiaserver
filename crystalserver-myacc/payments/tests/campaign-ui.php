<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../bootstrap.php';
use Crystal\Payments\{CampaignAdminController, Catalog};
$checks = 0;
$check = static function(bool $condition, string $name) use (&$checks): void {
    if (!$condition) throw new RuntimeException($name);
    ++$checks;
};
$reject = static function(callable $operation, string $code) use ($check): void {
    try { $operation(); } catch (DomainException $e) { $check($e->getMessage() === $code, $code); return; }
    throw new RuntimeException('expected ' . $code);
};
foreach (['1'=>100,'1.5'=>150,'1,50'=>150,'10.00'=>1000] as $raw=>$expected) $check(CampaignAdminController::multiplier((string)$raw)===$expected,'exact multiplier');
foreach (['0','-1','10.01','1,500','1.2,3','1e2','01.50','1.',' 1.5','NaN'] as $raw) $reject(fn()=>CampaignAdminController::multiplier($raw),'invalid_multiplier');
$check(CampaignAdminController::localTime('2026-11-05T12:30','UTC') === 1793881800, 'UTC local time');
$check(CampaignAdminController::localTime('2026-11-05T09:30','America/Sao_Paulo') === 1793881800, 'IANA conversion');
$reject(fn()=>CampaignAdminController::localTime('2026-03-08T02:30','America/New_York'),'invalid_period');
$reject(fn()=>CampaignAdminController::localTime('2026-11-01T01:30','America/New_York'),'invalid_period');
$reject(fn()=>CampaignAdminController::localTime('2026-02-30T12:00','UTC'),'invalid_period');
$reject(fn()=>CampaignAdminController::localTime('2026-11-05T12:00','invalid'),'invalid_timezone');
// A PDO double that cannot open a connection or execute SQL: denial must happen first.
$db = new class extends PDO { public function __construct() {} public function setAttribute(int $attribute, mixed $value): bool { return true; } };
$session = [];
$controller = new CampaignAdminController($db,['environment'=>'test','campaigns_enabled'=>true,'campaign_admin_account_id'=>99]);
$check($controller->handle('GET',[],1,$session)['available'] === false && $session === [], 'unauthorized GET denied before SQL/session');
$check($controller->handle('POST',['action'=>'close'],1,$session)['available'] === false && $session === [], 'unauthorized POST denied');
$disabled = new CampaignAdminController($db,['environment'=>'test','campaigns_enabled'=>'true','campaign_admin_account_id'=>99]);
$check($disabled->handle('GET',[],99,$session)['available'] === false, 'strict feature flag');
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class,'Twig\\')) {
        $file = dirname(__DIR__,2).'/system/libs/'.str_replace('\\','/',$class).'.php';
        if (is_file($file)) require $file;
    }
});
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(dirname(__DIR__,2).'/system/templates'),['strict_variables'=>true]);
$base = ['catalog'=>Catalog::all(),'csrf'=>'synthetic','idempotency'=>'synthetic','sales_enabled'=>true,'logged'=>true,'order'=>null,'orders'=>[],'error'=>null,'payments_link'=>'/?payments','login_link'=>'/?accountmanagement'];
$legacy = $twig->render('payments.html.twig',$base);
$check(substr_count($legacy,'class="payment-card"')===12 && !str_contains($legacy,'Restituição contratada'), 'legacy catalog without invented terms');
$catalog = Catalog::all();
foreach ($catalog as &$product) $product += ['original_quantity'=>$product['quantity'],'total_quantity'=>$product['product_type']==='coins' ? intdiv($product['quantity']*150,100) : $product['quantity'],
    'bonus_quantity'=>$product['product_type']==='coins' ? intdiv($product['quantity'],2) : 0,'multiplier'=>150,'campaign_name'=>'Beta <script>','restitution_enabled'=>true,'approval_seconds'=>86400,'offer_revision'=>'abc','timezone'=>'UTC'];
unset($product);
$order = ['public_id'=>'synthetic','product_type'=>'coins','quantity'=>150,'amount_cents'=>1000,'financial_status'=>'approved','delivery_status'=>'delivered','review_reason'=>null,'checkout_state'=>'ready','checkout_url'=>null,
    'original_quantity'=>100,'total_quantity'=>150,'bonus_quantity'=>50,'campaign_name'=>'Beta','restitution_enabled'=>true,'approval_deadline'=>1793881800,'restitution_state'=>'pending','support_case_id'=>123];
$html = $twig->render('payments.html.twig',array_replace($base,['catalog'=>$catalog,'order'=>$order,'orders'=>[$order]]));
$check(substr_count($html,'name="offer_revision"')===12,'offer revisions submitted');
$check(str_contains($html,'Pacote original: 100') && str_contains($html,'bônus: 50') && str_contains($html,'total contratado: 150'),'contract quantities rendered');
$check(str_contains($html,'Direito à restituição registrado') && !str_contains($html,'Restituição entregue:'),'pending truthful');
$check(str_contains($html,'Atendimento nº 123') && str_contains($html,'(UTC)'),'support and deadline timezone');
$check(!str_contains($html,'Beta <script>'),'campaign escaped');
$order['restitution_state']='delivered'; $order['restitution_quantity']=150; $order['restitution_delivered_at']=1793881800;
$html=$twig->render('payments.html.twig',array_replace($base,['order'=>$order]));
$check(str_contains($html,'Restituição entregue: 150'),'receipt visible');
$order['product_type']='vip'; $order['quantity']=30; $order['total_quantity']=30;
$html=$twig->render('payments.html.twig',array_replace($base,['order'=>$order]));
$check(str_contains($html,'Dias VIP começam na abertura oficial ou na entrega') && !str_contains($html,'total contratado: 30 coins'),'VIP distinct');
$admin = $controller->handle('GET',[],1,$session);
$html=$twig->render('admin.payment-campaigns.html.twig',$admin);
$check(str_contains($html,'Acesso restrito') && !str_contains($html,'name="action"'),'denied admin has no forms');
$campaign=['id'=>1,'public_id'=>'beta','name'=>'Beta <script>','current_revision'=>1,'state'=>'draft','effective_state'=>'draft','starts_at'=>1793881800,'ends_at'=>null,'timezone'=>'UTC','multiplier'=>150,'restitution_enabled'=>true,'order_count'=>0];
$admin=array_replace($admin,['available'=>true,'error'=>null,'campaign'=>$campaign,'campaigns'=>[$campaign],
    'form'=>['id'=>1,'public_id'=>'beta','name'=>'Beta','timezone'=>'UTC','starts_at'=>'2026-11-05T12:30','ends_at'=>'','multiplier'=>'1,50','expected_revision'=>1,'products'=>['coins_100'],'restitution_enabled'=>true,'launch_id'=>1],
    'launches'=>[['id'=>1,'public_id'=>'official','name'=>'Official']], 'action_keys'=>['save'=>'key1','enable'=>'key2','close'=>'key3'],'preview'=>[]]);
$html=$twig->render('admin.payment-campaigns.html.twig',$admin);
$check(str_contains($html,'name="confirm_effect"') && str_contains($html,'name="expected_revision"'),'admin action confirmation/revision');
$check(str_contains($html,'Salvar e conferir prévia') && !str_contains($html,'Beta <script>'),'admin draft and escaping');
$check(str_contains($html,'Datas e horários de Brasília.') && !str_contains($html,'name="timezone"'), 'fixed Brasilia notice without timezone input');
$check(str_contains($html,'05/11/2026 09:30 até'), 'existing UTC campaign displayed in Brasilia without shifting instant');
$missingLaunchSession = ['campaign_admin_csrf'=>'synthetic-csrf'];
$missingLaunch = $controller->handle('POST',['action'=>'save','csrf'=>'synthetic-csrf','action_key'=>str_repeat('a',64),'reason'=>'Synthetic beta','products'=>['coins_100'],'restitution_enabled'=>'1','launch_id'=>''],99,$missingLaunchSession);
$check(str_contains($missingLaunch['error'],'Para restituir as compras, selecione um lançamento de destino.'), 'missing restitution launch has actionable message');
$emptyLaunchHtml=$twig->render('admin.payment-campaigns.html.twig',array_replace($admin,['launches'=>[]]));
$check(str_contains($emptyLaunchHtml,'?p=payment_reviews#payment-operation') && str_contains($emptyLaunchHtml,'Ainda não há lançamento'), 'empty destination list points to registration');
$check(str_contains($emptyLaunchHtml,'launch.required = restitution.checked') && str_contains($emptyLaunchHtml,'setCustomValidity'), 'browser requires destination only for restitution');
$admin['campaign']['effective_state']='active';
$disabledCampaignHtml=$twig->render('admin.payment-campaigns.html.twig',array_replace($admin,['campaigns'=>[$admin['campaign']],'campaigns_enabled'=>false]));
$check(str_contains($disabledCampaignHtml,'Bônus e restituição de novos pedidos estão DESATIVADOS.') && str_contains($disabledCampaignHtml,'Preparada — aplicação às compras desativada') && !str_contains($disabledCampaignHtml,'<td>active</td>'), 'global disable cannot present campaign as applying to purchases');
$check(str_contains($disabledCampaignHtml,'Esta ação prepara a campanha, mas bônus e restituição continuarão desativados'), 'activation explains global disable');
$enabledCampaignHtml=$twig->render('admin.payment-campaigns.html.twig',array_replace($admin,['campaigns'=>[$admin['campaign']],'campaigns_enabled'=>true]));
$check(str_contains($enabledCampaignHtml,'<td>active</td>') && !str_contains($enabledCampaignHtml,'estão DESATIVADOS.'), 'enabled feature retains active campaign presentation');
echo "Campaign UI pure checks: $checks passed; no database connection.\n";
