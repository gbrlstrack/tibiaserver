<?php
declare(strict_types=1);
namespace Crystal\Payments;
use PDO;
use RuntimeException;
final class Webhook
{
    public static function verify(string $id, string $requestId, string $signature, string $secret): void
    {
        if (!preg_match('/^[0-9]{1,128}$/D', $id) || !preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $requestId) || $secret === '') {
            throw new RuntimeException('webhook_signature_invalid');
        }
        $parts = [];
        foreach (explode(',', $signature) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2 || isset($parts[$pair[0]])) { throw new RuntimeException('webhook_signature_invalid'); }
            $parts[$pair[0]] = $pair[1];
        }
        if (!preg_match('/^[0-9]{1,16}$/D', $parts['ts'] ?? '') || !preg_match('/^[a-f0-9]{64}$/D', $parts['v1'] ?? '')) {
            throw new RuntimeException('webhook_signature_invalid');
        }
        // Timestamp is signed verbatim. Delayed provider retries must remain acceptable;
        // signatures trigger a fresh API read, never authorize a benefit from their body.
        $manifest = 'id:' . $id . ';request-id:' . $requestId . ';ts:' . $parts['ts'] . ';';
        if (!hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1'])) { throw new RuntimeException('webhook_signature_invalid'); }
    }
    public static function accept(PDO $db, array $config, string $id, string $requestId, string $signature): void
    {
        self::verify($id, $requestId, $signature, $config['webhook_secret'] ?? '');
        $now = time();
        $query = $db->prepare('INSERT INTO myaac_payment_events(environment,external_id,request_id,next_attempt_at,created_at,updated_at) VALUES(?,?,?,?,?,?)');
        $query->execute([$config['environment'], $id, $requestId, $now, $now, $now]);
    }
}
