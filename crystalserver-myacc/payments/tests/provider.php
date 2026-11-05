<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use Crystal\Payments\MercadoPago;
use Crystal\Payments\Webhook;
$checks=0;
function check(bool $condition): void { global $checks; $checks++; if (!$condition) { throw new RuntimeException('test_failed'); } }
function rejects(callable $callback, string $code): void {
    try { $callback(); } catch (RuntimeException $e) { check($e->getMessage()===$code); return; }
    throw new RuntimeException('expected_rejection:' . $code);
}
$config=['environment'=>'test','receiver_id'=>'123'];
$raw=['id'=>456,'live_mode'=>false,'collector_id'=>123,'external_reference'=>str_repeat('a',32),
    'currency_id'=>'BRL','transaction_amount'=>'10.00','transaction_amount_refunded'=>0,'status'=>'approved',
    'date_last_updated'=>'2026-10-07T10:12:13.456Z'];
$adapter=new MercadoPago($config,static fn($method,$path)=>['status'=>200,
    'body'=>$path==='/users/me'?['id'=>123,'tags'=>['normal']]:$raw]);
$normalized=$adapter->payment('456');
check($normalized['amount_cents']===1000 && $normalized['status']==='approved');
check($normalized['provider_updated_at']===(int)(new DateTimeImmutable($raw['date_last_updated']))->format('U')*1000+456);
foreach (['0'=>0,'0.01'=>1,'367.00'=>36700,'2500'=>250000,'42949672.95'=>4294967295] as $decimal=>$expected) {
    check(MercadoPago::cents($decimal)===$expected);
}
foreach (['1.001','-1','1e2','01','42949672.96','NaN',null,true,false,[]] as $bad) {
    rejects(static fn()=>MercadoPago::cents($bad),'provider_amount_invalid');
}
check(MercadoPago::cents(36.00)===3600);
rejects(static fn()=>MercadoPago::cents(1.005),'provider_amount_invalid');
foreach (['pending','in_process','authorized','rejected','cancelled','refunded','charged_back','in_mediation'] as $status) {
    $data=$raw; $data['status']=$status;
    $expected=in_array($status,['in_process','authorized'],true)?'pending':($status==='in_mediation'?'charged_back':$status);
    check($adapter->normalize($data)['status']===$expected);
}
foreach ([['live_mode'=>true,'code'=>'provider_environment_mismatch'],['collector_id'=>99,'code'=>'provider_receiver_mismatch'],
    ['currency_id'=>'USD','code'=>'provider_reference_currency_invalid'],['external_reference'=>'1','code'=>'provider_reference_currency_invalid'],
    ['status'=>'unknown','code'=>'provider_status_unknown'],['date_last_updated'=>'yesterday','code'=>'provider_version_invalid']] as $case) {
    $code=$case['code']; unset($case['code']);
    rejects(static fn()=>$adapter->normalize(array_replace($raw,$case)),$code);
}
rejects(static fn()=>$adapter->normalize($raw,'457'),'provider_id_mismatch');
// Test-user accounts can report live_mode=true; trust authenticated API tags.
$liveRaw = array_replace($raw, ['live_mode'=>true]);
foreach ([['test',['test_user'],true], ['test',['normal'],false],
          ['production',['normal'],true], ['production',['test_user'],false],
          ['test',null,false]] as [$environment,$tags,$allowed]) {
    $lookups=0;
    $sellerAdapter=new MercadoPago(array_replace($config,['environment'=>$environment]),
        static function ($method,$path) use ($liveRaw,$tags,&$lookups): array {
            if ($path==='/users/me') {
                $lookups++;
                return ['status'=>200,'body'=>['id'=>123,'tags'=>$tags]];
            }
            return ['status'=>200,'body'=>$liveRaw];
        });
    if ($allowed) {
        check($sellerAdapter->payment('456')['environment']===$environment);
        check($sellerAdapter->payment('456')['status']==='approved');
        check($lookups===1);
    } else {
        rejects(static fn()=>$sellerAdapter->payment('456'),'provider_environment_mismatch');
    }
}
$wrongSeller=new MercadoPago($config,static fn($method,$path)=>['status'=>200,
    'body'=>$path==='/users/me'?['id'=>999,'tags'=>['test_user']]:$liveRaw]);
rejects(static fn()=>$wrongSeller->payment('456'),'provider_receiver_mismatch');
$unavailableSeller=new MercadoPago($config,static fn($method,$path)=>$path==='/users/me'
    ?['status'=>503,'body'=>[]]:['status'=>200,'body'=>$liveRaw]);
rejects(static fn()=>$unavailableSeller->payment('456'),'provider_http_retry');
$productionAdapter=new MercadoPago(array_replace($config,['environment'=>'production']));
rejects(static fn()=>$productionAdapter->normalize($raw),'provider_environment_mismatch');
foreach ([429,500,503,0] as $status) {
    $failure=new MercadoPago($config,static fn()=>['status'=>$status,'body'=>[]]);
    rejects(static fn()=>$failure->payment('456'),'provider_http_retry');
}
$failure=new MercadoPago($config,static fn()=>['status'=>401,'body'=>['message'=>'secret provider response']]);
rejects(static fn()=>$failure->payment('456'),'provider_http_rejected');
rejects(static fn()=>$adapter->request('GET','https://evil.invalid'),'provider_path_invalid');
// Approval time is independent from the provider observation version.
check($adapter->normalize($raw)['provider_approved_at']===null);
$approval='2026-10-07T10:00:00.123Z';
$approvalMs=(int)(new DateTimeImmutable($approval))->format('U')*1000+123;
check($adapter->normalize(array_replace($raw,['date_approved'=>$approval]))['provider_approved_at']===$approvalMs);
check($adapter->normalize(array_replace($raw,['date_approved'=>'2026-10-07T10:00:00.123001Z']))['provider_approved_at']===$approvalMs+1);
check($adapter->normalize(array_replace($raw,['date_approved'=>'2026-10-07T07:00:00.123-03:00']))['provider_approved_at']===$approvalMs);
foreach(['yesterday','2026-02-30T00:00:00Z',[],false] as $bad) {
    rejects(fn()=>$adapter->normalize(array_replace($raw,['date_approved'=>$bad])),'provider_approval_invalid');
}
$captured=null;
$preferences=new MercadoPago($config+['public_base_url'=>'https://example.invalid'],function($method,$path,$body) use (&$captured):array {
    $captured=$body; return ['status'=>200,'body'=>['id'=>'synthetic']];
});
$contract=['public_id'=>str_repeat('b',32),'product_id'=>'coins_100','product_type'=>'coins','quantity'=>150,'amount_cents'=>1000,'created_at'=>1800000000,'approval_deadline'=>1800086400];
$preferences->createPreference($contract);
check($captured['expires']===true && $captured['expiration_date_to']===gmdate('Y-m-d\TH:i:s\Z',1800086400));
check($captured['items'][0]['unit_price']===10 && str_contains($captured['items'][0]['title'],'150'));
unset($contract['approval_deadline']);
$preferences->createPreference($contract);
check(!isset($captured['expires']));
$manifest='id:456;request-id:req-123;ts:1742505638683;';
$signature='ts=1742505638683,v1=' . hash_hmac('sha256',$manifest,'testsecret');
Webhook::verify('456','req-123',$signature,'testsecret'); check(true);
rejects(static fn()=>Webhook::verify('457','req-123',$signature,'testsecret'),'webhook_signature_invalid');
rejects(static fn()=>Webhook::verify('456','req-456',$signature,'testsecret'),'webhook_signature_invalid');
rejects(static fn()=>Webhook::verify('456','req-123',$signature,'wrongsecret'),'webhook_signature_invalid');
rejects(static fn()=>Webhook::verify('456','req-123',$signature.',ts=1','testsecret'),'webhook_signature_invalid');
echo "provider checks: $checks passed\n";
