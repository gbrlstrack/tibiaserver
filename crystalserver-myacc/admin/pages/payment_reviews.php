<?php
defined('MYAAC') or die('Direct access not allowed!');
global $twig,$account_logged;
$title='Revisão financeira e operação';
require_once dirname(__DIR__,2).'/payments/bootstrap.php';
try {
    $options=\Crystal\Payments\Runtime::config();
    $actor=isset($account_logged)?(int)$account_logged->getId():0;
    if(!is_int($options['campaign_admin_account_id']??null)||$options['campaign_admin_account_id']<=0){http_response_code(503);echo 'O acesso à revisão financeira ainda não foi configurado. É necessário vincular o ID da conta autorizada na configuração privada.';return;}
    if(!is_int($options['campaign_admin_account_id']??null)||$actor<=0||$actor!==$options['campaign_admin_account_id']){http_response_code(403);echo 'Acesso restrito à conta de Strack configurada para revisão.';return;}
    $db=\Crystal\Payments\Runtime::database($options);
    $payments=new \Crystal\Payments\PaymentService($db,$options);
    $provider=new \Crystal\Payments\MercadoPago($options);
    $options['refresh_payment']=static function(string $id)use($payments,$provider):void{$payments->refreshVerifiedPayment($provider->payment($id));};
    $options['resume_original']=static fn(int $orderId,int $paymentId):array=>$payments->resumeOriginal($orderId,$paymentId);
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    $view=(new \Crystal\Payments\CampaignReviewController($db,$options))->handle($method,$method==='POST'?$_POST:$_GET,$actor,$_SESSION);
    $reviewTwig=clone $twig;
    $reviewTwig->setCache(false);
    $reviewTwig->display('admin.payment-reviews.html.twig',$view);
} catch(Throwable $error) {echo 'Revisão indisponível. Verifique a configuração e a instalação.';}
