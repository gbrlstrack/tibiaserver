<?php
// Verify view contracts with synthetic data. No payment services or DB are invoked.
$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';
$twig->enableStrictVariables();

function checkFinancialView($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function financialFormFields($html)
{
    preg_match_all('/<(?:input|select|textarea|button)\b[^>]*\bname="([^"]+)"/', $html, $matches);
    $fields = array_values(array_unique($matches[1]));
    sort($fields);
    return $fields;
}

$accounts = [['id'=>7,'name'=>'Synthetic <account>','email'=>'fixture@example.invalid','coins'=>100,'coins_transferable'=>50]];
foreach ([false, true] as $playerGrant) {
    $html = $twig->render('admin.coin-grants.html.twig', [
        'player_grant'=>$playerGrant, 'action_url'=>'?p=fixture', 'authorized'=>true, 'accounts'=>$accounts,
    ]);
    $expected = $playerGrant ? ['add_coins_to_player','character_name','coin_type','coins_'] : ['add_coins','coin_type','coins_'];
    sort($expected);
    checkFinancialView(financialFormFields($html) === $expected, 'Coin grant POST field names changed');
    checkFinancialView(str_contains($html, 'value="coins"') && str_contains($html, 'value="transferable"'), 'Coin column options changed');
    checkFinancialView(str_contains($html, '&lt;account&gt;') && !str_contains($html, '<account>'), 'Account name is not escaped');
    $denied = $twig->render('admin.coin-grants.html.twig', [
        'player_grant'=>$playerGrant,'action_url'=>'?p=fixture','authorized'=>false,'accounts'=>$accounts,
    ]);
    checkFinancialView(!str_contains($denied, '<form'), 'Grant controls exposed without role');
}

$report = ['available'=>true,'orders'=>[['id'=>1,'public_id'=>'fixture-order','account_id'=>7,'account_name'=>'Synthetic <account>','environment'=>'test','product_type'=>'vip','quantity'=>30,'amount_cents'=>3600,'currency'=>'BRL','financial_status'=>'approved','delivery_status'=>'delivered','checkout_state'=>'ready','created_at'=>1700000000]],'total'=>1,'environment'=>'test','current_page'=>1,'total_pages'=>2,'previous_url'=>null,'next_url'=>'?p=pag_transactions&environment=test&page=2'];
$html = $twig->render('admin.payment-transactions.html.twig',$report);
checkFinancialView(financialFormFields($html)===['environment','p'], 'Report query fields changed');
checkFinancialView(str_contains($html,'30 dias de VIP') && str_contains($html,'R$ 36,00'), 'VIP quantity or amount changed');
checkFinancialView(str_contains($html,'approved') && str_contains($html,'delivered') && str_contains($html,'ready'), 'Report status dimensions missing');
checkFinancialView(str_contains($html,'environment=test&amp;page=2'), 'Report page environment lost');
checkFinancialView(!str_contains($html,'<account>'), 'Unescaped report value');

$review = [
    'environment'=>'test','error'=>null,'success'=>null,'available'=>true,
    'case_count'=>1,'page'=>1,'has_previous'=>false,'has_next'=>false,'csrf'=>'synthetic-csrf','action_key'=>'synthetic-action',
    'cases'=>[['id'=>3,'order_public_id'=>'fixture-order','account_id'=>7,'external_id'=>'fixture-payment','payment_status'=>'approved','reason'=>'manual','state'=>'open','resolution'=>null]],
    'case'=>['id'=>3,'account_id'=>7,'quantity'=>100,'product_type'=>'coins','amount_cents'=>1000,'original_delivery'=>null,'right'=>null,'restitution'=>null,'compensation'=>null,'state'=>'open','evidence_json'=>'<evidence>','audit'=>[]],
    'launch'=>null,'operation'=>['phase'=>'beta','sales_enabled'=>true,'deliveries_enabled'=>true,'revision'=>2],
];
$html = $twig->render('admin.payment-reviews.html.twig',$review);
$expected=['account_id','action','action_key','confirm_effect','csrf','decision','evidence','expected_revision','id','name','phase_action','product_type','public_id','quantity','reason'];
sort($expected);
checkFinancialView(financialFormFields($html)===$expected, 'Review token or decision fields changed');
foreach (['value="synthetic-csrf"','value="synthetic-action"','value="resolve"','value="phase"','data-review-effect-target','name="confirm_effect" value="1" required','&lt;evidence&gt;'] as $marker) {
    checkFinancialView(str_contains($html,$marker), 'Review contract missing ' . $marker);
}
$closed=$review;
$closed['case']['state']='closed';
checkFinancialView(!str_contains($twig->render('admin.payment-reviews.html.twig',$closed),'value="resolve"'),'Closed case exposes resolution form');
$denied=$review;
$denied['available']=false;
checkFinancialView(!str_contains($twig->render('admin.payment-reviews.html.twig',$denied),'<form'),'Unavailable review exposes action form');
echo "PASS admin financial views: grant contracts/roles, report values/pages, review tokens/closed states and escaping\n";
