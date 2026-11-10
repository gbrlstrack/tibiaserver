<?php
$twig=require __DIR__.'/../fixture/eclipse/bootstrap.php';
$catalog=[['product_id'=>'coins_100','product_type'=>'coins','quantity'=>100,'amount_cents'=>1000,'offer_revision'=>'rev-1'],['product_id'=>'vip_30','product_type'=>'vip','quantity'=>30,'amount_cents'=>2000]];
$base=['catalog'=>$catalog,'logged'=>true,'sales_enabled'=>true,'error'=>null,'csrf'=>'CSRF_TEST','idempotency'=>'IDEMPOTENCY_TEST','payments_link'=>'/?subtopic=payments','login_link'=>'/?subtopic=accountmanagement','order'=>null,'orders'=>[]];
$checks=0;
$check=function($condition,$message)use(&$checks){if(!$condition)throw new RuntimeException($message);$checks++;};
$fields=function($html){preg_match_all('/<input[^>]*type="hidden"[^>]*>/',$html,$matches);return $matches[0];};
foreach([true,false] as $logged){foreach([true,false] as $enabled){$view=array_replace($base,['logged'=>$logged,'sales_enabled'=>$enabled]);$new=$twig->render('payments.html.twig',$view);$old=$twig->render('@legacy/payments.html.twig',$view);$check($fields($new)===$fields($old),'purchase hidden fields must be identical');$check(preg_match_all('/<button[^>]* disabled[^>]*>/', $new)===preg_match_all('/<button[^>]* disabled[^>]*>/', $old),'purchase disabled conditions preserved');$check(strpos($new,'payment-tab-coins')!==false&&strpos($new,'payment-panel-vip')!==false,'tab IDs preserved');}}
$order=['quantity'=>100,'product_type'=>'coins','amount_cents'=>1000,'public_id'=>'order-test','review_reason'=>null,'financial_status'=>'pending','delivery_status'=>'not_ready','checkout_state'=>'uncertain','checkout_url'=>null];
foreach(['pending'=>'Aguardando confirmação','approved'=>'entrega em processamento','rejected'=>'Pagamento recusado','refunded'=>'Pagamento reembolsado','expired'=>'Pedido expirado'] as $state=>$message){$view=array_replace($base,['order'=>array_replace($order,['financial_status'=>$state])]);$html=$twig->render('payments.html.twig',$view);$check(strpos($html,$message)!==false,'truthful order status '.$state);}
$view=array_replace($base,['order'=>array_replace($order,['financial_status'=>'approved','delivery_status'=>'delivered']),'error'=>'<script>bad</script>']);$html=$twig->render('payments.html.twig',$view);$check(strpos($html,'Benefício entregue')!==false,'delivered');$check(strpos($html,'<script>bad</script>')===false,'error escaped');
if(isset($argv[1]))file_put_contents($argv[1],$html);
echo "PASS commerce: $checks catalog/order/field/disabled checks\n";
