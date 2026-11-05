<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;
use RuntimeException;
final class RecoveryWorker
{
    private PDO $db;
    private PaymentService $service;
    private MercadoPago $provider;
    private array $config;
    public function __construct(PDO $db, PaymentService $service, MercadoPago $provider, array $config)
    {
        $this->db=$db; $this->service=$service; $this->provider=$provider; $this->config=$config;
        $service->setPaymentRefresher(static function(string $externalId) use ($provider,$service): void {
            $service->refreshVerifiedPayment($provider->payment($externalId));
        });
    }
    public static function nextCursor(array $result): int
    {
        return (int)$result['orders']===0?0:(int)$result['next_id'];
    }
    private static function errorCode(\Throwable $error): string
    {
        if ($error instanceof \PDOException) {
            $number=(int)($error->errorInfo[1]??0);
            return $number===1213?'database_deadlock_retry':($number===1205?'database_lock_timeout':'database_failure');
        }
        $code=$error->getMessage();
        if (($error instanceof \DomainException || str_starts_with($code,'provider_')) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$code)) return $code;
        return 'payment_verification_failed';
    }
    private function order(string $id): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) { throw new RuntimeException('order_invalid'); }
        $q=$this->db->prepare('SELECT * FROM myaac_payment_orders WHERE public_id=? AND environment=?'); $q->execute([$id,$this->config['environment']]);
        $order=$q->fetch();
        if (!$order) { throw new RuntimeException('order_not_found'); }
        $public = $this->service->getOrder((int)$order['account_id'],$id);
        if (isset($public['approval_deadline'])) $order['approval_deadline']=(int)$public['approval_deadline'];
        return $order;
    }
    public function checkout(string $publicId): array
    {
        $order=$this->order($publicId);
        if ($order['checkout_state'] !== 'not_started') { return $order; }
        if (($this->config['sales_enabled'] ?? false) !== true) { throw new RuntimeException('sales_disabled'); }
        if ((int)$order['expires_at'] < time() || $order['delivery_status'] === 'delivered') { throw new RuntimeException('order_closed'); }
        $q=$this->db->prepare("UPDATE myaac_payment_orders SET checkout_state='creating',checkout_started_at=?,updated_at=? WHERE id=? AND checkout_state='not_started'");
        $q->execute([time(),time(),$order['id']]);
        if (!$q->rowCount()) { return $this->order($publicId); }
        try {
            $preference=$this->provider->createPreference($order);
            $this->savePreference($order, $preference);
        } catch (\Throwable $e) {
            // Even malformed responses may follow a successful remote creation.
            $q=$this->db->prepare("UPDATE myaac_payment_orders SET checkout_state='uncertain',updated_at=? WHERE id=? AND checkout_state='creating'");
            $q->execute([time(),$order['id']]);
        }
        return $this->order($publicId);
    }
    private function savePreference(array $order, array $preference): void
    {
        $id=(string)($preference['id'] ?? '');
        $url=$preference[$this->config['environment'] === 'test' ? 'sandbox_init_point' : 'init_point'] ?? '';
        if (!preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $id) || !is_string($url) || strlen($url)>1024 ||
            !preg_match('~^https://(?:www\.|sandbox\.)?mercadopago\.com(?:\.(?:br|ar|uy|mx|co|pe|cl))?/checkout/[^\s]*$~D', $url)) {
            throw new RuntimeException('preference_invalid');
        }
        if ((string)($preference['external_reference'] ?? '') !== $order['public_id'] ||
            (string)($preference['collector_id'] ?? '') !== (string)$this->config['receiver_id']) {
            throw new RuntimeException('preference_mismatch');
        }
        $items=$preference['items'] ?? [];
        if (count($items)!==1 || (string)($items[0]['id'] ?? '')!==$order['product_id'] ||
            (int)($items[0]['quantity'] ?? 0)!==1 || ($items[0]['currency_id'] ?? '')!=='BRL' ||
            MercadoPago::cents($items[0]['unit_price'] ?? null)!==(int)$order['amount_cents']) {
            throw new RuntimeException('preference_mismatch');
        }
        $q=$this->db->prepare("UPDATE myaac_payment_orders SET checkout_state='ready',preference_id=?,checkout_url=?,updated_at=? WHERE id=? AND checkout_state IN ('creating','uncertain')");
        $q->execute([$id,$url,time(),$order['id']]);
    }
    public function run(int $limit=50): array
    {
        $this->expireOrders();
        $limit=max(1,min(100,$limit)); $now=time();
        $q=$this->db->prepare("SELECT id FROM myaac_payment_events WHERE environment=? AND status IN ('pending','processing') AND next_attempt_at<=? AND lease_until<=? ORDER BY id LIMIT $limit");
        $q->execute([$this->config['environment'],$now,$now]);
        $ids=$q->fetchAll(PDO::FETCH_COLUMN); $result=['processed'=>0,'retry'=>0,'review'=>0];
        foreach ($ids as $id) {
            $claim=$this->db->prepare("UPDATE myaac_payment_events SET status='processing',lease_until=?,attempts=attempts+1,updated_at=? WHERE id=? AND status IN ('pending','processing') AND lease_until<=?");
            $claim->execute([$now+60,$now,$id,$now]);
            if (!$claim->rowCount()) { continue; }
            $read=$this->db->prepare('SELECT * FROM myaac_payment_events WHERE id=?'); $read->execute([$id]); $event=$read->fetch();
            $status='done'; $error=null; $next=$now;
            try { $this->service->applyVerifiedPayment($this->provider->payment($event['external_id'])); $result['processed']++; }
            catch (\Throwable $e) {
                $retry=in_array($e->getMessage(), ['provider_transport_retry','provider_http_retry'], true) || $e instanceof \PDOException;
                $status=$retry && $event['attempts'] < 12 ? 'pending' : 'manual_review';
                $error=self::errorCode($e);
                $next=$now+min(3600,5*(2**min(10,(int)$event['attempts'])));
                $result[$status==='pending'?'retry':'review']++;
            }
            // A slow previous lease holder cannot overwrite the newer holder's outcome.
            $done=$this->db->prepare('UPDATE myaac_payment_events SET status=?,last_error=?,next_attempt_at=?,lease_until=0,updated_at=? WHERE id=? AND attempts=? AND lease_until=?');
            $done->execute([$status,$error,$next,time(),$id,$event['attempts'],$now+60]);
        }
        $result['resumed'] = $this->service->resumePending($limit);
        return $result;
    }
    private function deferPayment(array $order, string $id, \Throwable $error): void
    {
        if (!preg_match('/^[0-9]{1,128}$/D', $id)) { $id='0'; }
        $retry=$error instanceof \PDOException || in_array($error->getMessage(), ['provider_transport_retry','provider_http_retry'], true);
        $now=time();
        // Retain a sanitized, recoverable record per failed payment. Never let
        // one malformed search result hide the remaining approved attempts.
        $request='reconcile-'.$order['public_id'];
        $q=$this->db->prepare("INSERT INTO myaac_payment_events(environment,external_id,request_id,status,next_attempt_at,last_error,created_at,updated_at) SELECT ?,?,?,?,?,?,?,? WHERE NOT EXISTS (SELECT 1 FROM myaac_payment_events WHERE environment=? AND external_id=? AND request_id=?)");
        $q->execute([$this->config['environment'],$id,$request,$retry?'pending':'manual_review',$now+5,self::errorCode($error),$now,$now,$this->config['environment'],$id,$request]);
    }
    private function expireOrders(): void
    {
        $q=$this->db->prepare("UPDATE myaac_payment_orders SET financial_status='expired',updated_at=? WHERE environment=? AND expires_at<? AND financial_status IN ('created','pending') AND delivery_status='not_ready' AND review_reason IS NULL");
        $now=time(); $q->execute([$now,$this->config['environment'],$now]);
    }
    public function reconcile(int $limit=20, int $afterId=0, int $paymentPages=2): array
    {
        $this->expireOrders();
        $limit=max(1,min(100,$limit)); $paymentPages=max(1,min(20,$paymentPages));
        $q=$this->db->prepare("SELECT * FROM myaac_payment_orders WHERE id>? AND environment=? ORDER BY id LIMIT $limit");
        $q->execute([$afterId,$this->config['environment']]);
        $orders=$q->fetchAll(); $result=['orders'=>0,'next_id'=>$afterId,'retry'=>0,'review'=>0];
        foreach ($orders as $order) {
            try {
                if (in_array($order['checkout_state'], ['creating','uncertain'], true) && (int)$order['checkout_started_at'] < time()-60) {
                    $matches=[]; $offset=0;
                    for ($page=0;$page<10;$page++) {
                        $prefs=$this->provider->preferences($order['public_id'],$offset);
                        foreach ($prefs['elements'] ?? [] as $pref) { $matches[]=$pref; }
                        $next=(int)($prefs['next_offset'] ?? 0);
                        if ($next<=$offset || count($matches)>1 || $next >= (int)($prefs['total'] ?? 0)) { break; }
                        $offset=$next;
                    }
                    if (count($matches)===1 && (int)($prefs['total'] ?? 0)===1) {
                        $this->savePreference($order,$this->provider->preference((string)($matches[0]['id'] ?? '')));
                    } else {
                        $review=$this->db->prepare("UPDATE myaac_payment_orders SET checkout_state='manual_review',updated_at=? WHERE id=? AND checkout_state IN ('creating','uncertain')");
                        $review->execute([time(),$order['id']]);
                    }
                }
            } catch (\Throwable $error) { $result['retry']++; }
            // Always reconcile financial payments even when checkout recovery
            // itself failed. Ascending immutable IDs keep pagination stable.
            $originalOffset=(int)$order['reconcile_offset']; $offset=$originalOffset;
            try {
                for ($page=0;$page<$paymentPages;$page++) {
                    $payments=$this->provider->payments($order['public_id'],$offset);
                    $rows=$payments['results'] ?? null;
                    if (!is_array($rows)) { throw new RuntimeException('provider_response_invalid'); }
                    foreach ($rows as $raw) {
                        $id=is_array($raw)?(string)($raw['id'] ?? ''):'';
                        try {
                            $verified=$this->provider->payment($id);
                            if ($verified['order_public_id'] !== $order['public_id']) { throw new RuntimeException('provider_reference_mismatch'); }
                            $this->service->applyVerifiedPayment($verified);
                        } catch (\Throwable $error) {
                            $this->deferPayment($order,$id,$error);
                            $result['review']++;
                        }
                    }
                    $offset+=count($rows);
                    $total=(int)($payments['paging']['total'] ?? $offset);
                    if ($offset >= $total) { $offset=0; break; }
                    if (!$rows) { throw new RuntimeException('provider_pagination_incomplete'); }
                    if ($offset > 10000) {
                        $this->deferPayment($order,'0',new RuntimeException('provider_pagination_limit'));
                        $result['review']++; $offset=0; break;
                    }
                }
                $progress=$this->db->prepare('UPDATE myaac_payment_orders SET reconcile_offset=? WHERE id=? AND reconcile_offset=?');
                $progress->execute([$offset,$order['id'],$originalOffset]);
                $result['orders']++;
            } catch (\Throwable $error) { $result['retry']++; }
            $result['next_id']=(int)$order['id'];
        }
        $result['resumed'] = $this->service->resumePending($limit);
        return $result;
    }
}
