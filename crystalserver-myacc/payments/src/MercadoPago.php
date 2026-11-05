<?php
declare(strict_types=1);
namespace Crystal\Payments;
use DateTimeImmutable;
use RuntimeException;
final class MercadoPago
{
    private array $config;
    private $transport;
    private ?array $authenticatedAccount = null;
    public function __construct(array $config, ?callable $transport = null)
    {
        $this->config = $config;
        $this->transport = $transport;
    }
    public function request(string $method, string $path, ?array $body = null): array
    {
        if (!preg_match('~^/(users/me|checkout/preferences(?:/search|/[a-zA-Z0-9_-]+)?|v1/payments(?:/search|/[0-9]+)?)(?:\?[^\r\n]*)?$~D', $path)) {
            throw new RuntimeException('provider_path_invalid');
        }
        if ($this->transport) {
            $response = ($this->transport)($method, $path, $body);
        } else {
            if (empty($this->config['access_token'])) { throw new RuntimeException('provider_not_configured'); }
            $ch = curl_init('https://api.mercadopago.com' . $path);
            curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->config['access_token'], 'Content-Type: application/json'],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
            if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR)); }
            $raw = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($raw === false) { throw new RuntimeException('provider_transport_retry'); }
            $response = ['status' => $status, 'body' => json_decode($raw, true)];
        }
        $status = (int)($response['status'] ?? 0);
        if ($status === 404 || $status === 429 || $status >= 500 || $status === 0) { throw new RuntimeException('provider_http_retry'); }
        if ($status < 200 || $status >= 300) { throw new RuntimeException('provider_http_rejected'); }
        if (!is_array($response['body'] ?? null)) { throw new RuntimeException('provider_response_invalid'); }
        return $response['body'];
    }
    public static function cents($value): int
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) { throw new RuntimeException('provider_amount_invalid'); }
        // API JSON numbers may decode as floats. Decimal formatting is exact for supported package amounts.
        if (is_float($value)) {
            if (!is_finite($value) || $value < 0 || $value > 42949672.95 || abs($value * 100 - round($value * 100)) > 0.00001) {
                throw new RuntimeException('provider_amount_invalid');
            }
            $value = number_format($value, 2, '.', '');
        }
        if (!preg_match('/^(0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?$/D', (string)$value, $match)) {
            throw new RuntimeException('provider_amount_invalid');
        }
        $cents = ((int)$match[1]) * 100 + (int)str_pad($match[2] ?? '', 2, '0');
        if ($cents > 4294967295) { throw new RuntimeException('provider_amount_invalid'); }
        return $cents;
    }
    public function payment(string $id): array
    {
        if (!preg_match('/^[0-9]{1,128}$/D', $id)) { throw new RuntimeException('provider_id_invalid'); }
        return $this->normalize($this->request('GET', '/v1/payments/' . $id), $id);
    }
    public function normalize(array $raw, ?string $expectedId = null): array
    {
        $id = (string)($raw['id'] ?? '');
        if (!preg_match('/^[0-9]{1,128}$/D', $id) || ($expectedId !== null && $id !== $expectedId)) {
            throw new RuntimeException('provider_id_mismatch');
        }
        if (!is_bool($raw['live_mode'] ?? null) || !in_array($this->config['environment'], ['test', 'production'], true)) {
            throw new RuntimeException('provider_environment_mismatch');
        }
        if ((string)($raw['collector_id'] ?? '') !== (string)$this->config['receiver_id']) { throw new RuntimeException('provider_receiver_mismatch'); }
        if ($raw['live_mode']) {
            // Checkout Pro test sellers can return live_mode=true. Classify them
            // using the authenticated account, never a field supplied by a webhook.
            $account = $this->authenticatedAccount ??= $this->request('GET', '/users/me');
            if ((string)($account['id'] ?? '') !== (string)$this->config['receiver_id']) {
                throw new RuntimeException('provider_receiver_mismatch');
            }
            if (!is_array($account['tags'] ?? null)) { throw new RuntimeException('provider_environment_mismatch'); }
            $testSeller = in_array('test_user', $account['tags'], true);
            if ($testSeller !== ($this->config['environment'] === 'test')) {
                throw new RuntimeException('provider_environment_mismatch');
            }
        } elseif ($this->config['environment'] !== 'test') {
            throw new RuntimeException('provider_environment_mismatch');
        }
        $reference = (string)($raw['external_reference'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/D', $reference) || ($raw['currency_id'] ?? '') !== 'BRL') {
            throw new RuntimeException('provider_reference_currency_invalid');
        }
        $statuses = ['pending'=>'pending', 'in_process'=>'pending', 'authorized'=>'pending', 'in_mediation'=>'charged_back',
            'approved'=>'approved', 'rejected'=>'rejected', 'cancelled'=>'cancelled', 'refunded'=>'refunded', 'charged_back'=>'charged_back'];
        if (!isset($statuses[$raw['status'] ?? ''])) { throw new RuntimeException('provider_status_unknown'); }
        $updatedAt = self::timestamp($raw['date_last_updated'] ?? null,'provider_version_invalid');
        $approvedAt = isset($raw['date_approved']) ? self::timestamp($raw['date_approved'],'provider_approval_invalid',true) : null;
        return ['provider'=>'mercadopago', 'environment'=>$this->config['environment'], 'external_id'=>$id,
            'order_public_id'=>$reference, 'receiver_id'=>(string)$raw['collector_id'],
            'amount_cents'=>self::cents($raw['transaction_amount'] ?? null), 'currency'=>'BRL', 'status'=>$statuses[$raw['status']],
            'refunded_cents'=>self::cents($raw['transaction_amount_refunded'] ?? 0),
            'provider_updated_at'=>$updatedAt, 'provider_approved_at'=>$approvedAt];
    }
    private static function timestamp(mixed $date,string $code,bool $ceil = false): int
    {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D',$date)) throw new RuntimeException($code);
        try { $time = new DateTimeImmutable($date); } catch (\Throwable $error) { throw new RuntimeException($code); }
        $warnings = DateTimeImmutable::getLastErrors();
        if ($warnings && ($warnings['warning_count'] || $warnings['error_count'])) throw new RuntimeException($code);
        $seconds = (int)$time->format('U');
        if ($seconds < 0) throw new RuntimeException($code);
        $micros = (int)$time->format('u');
        // Approval fractions beyond a millisecond must not move an overdue
        // payment back onto the inclusive deadline through truncation.
        return $seconds*1000 + intdiv($micros,1000) + ($ceil && $micros%1000 ? 1 : 0);
    }
    public function createPreference(array $order): array
    {
        $base = rtrim($this->config['public_base_url'] ?? '', '/');
        if (!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?(?:/[^?#]*)?$~D', $base)) { throw new RuntimeException('provider_https_required'); }
        $return = $base . '/?subtopic=payments&order=' . $order['public_id'];
        $quantity = number_format((int)$order['quantity'], 0, ',', '.');
        $title = $order['product_type'] === 'coins'
            ? $quantity . ' Coins transferíveis — StrackOT'
            : $quantity . ' dias de VIP — StrackOT';
        $body = ['external_reference'=>$order['public_id'],
            'items'=>[['id'=>$order['product_id'], 'title'=>$title, 'quantity'=>1, 'currency_id'=>'BRL',
                'unit_price'=>$order['amount_cents'] / 100]],
            'back_urls'=>['success'=>$return, 'pending'=>$return, 'failure'=>$return],
            'notification_url'=>$base . '/payments/webhook.php', 'auto_return'=>'approved'];
        if (isset($order['approval_deadline'])) {
            $body['expires'] = true;
            $body['expiration_date_from'] = gmdate('Y-m-d\TH:i:s\Z',(int)$order['created_at']);
            $body['expiration_date_to'] = gmdate('Y-m-d\TH:i:s\Z',(int)$order['approval_deadline']);
        }
        return $this->request('POST','/checkout/preferences',$body);
    }
    public function preferences(string $reference, int $offset = 0): array
    {
        return $this->request('GET', '/checkout/preferences/search?' . http_build_query(['external_reference'=>$reference, 'offset'=>$offset, 'limit'=>50]));
    }
    public function preference(string $id): array
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $id)) { throw new RuntimeException('preference_invalid'); }
        return $this->request('GET', '/checkout/preferences/' . $id);
    }
    public function payments(string $reference, int $offset = 0): array
    {
        return $this->request('GET', '/v1/payments/search?' . http_build_query(['external_reference'=>$reference, 'offset'=>$offset, 'limit'=>50, 'sort'=>'id', 'criteria'=>'asc']));
    }
}
