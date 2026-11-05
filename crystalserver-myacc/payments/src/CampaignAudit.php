<?php
declare(strict_types=1);
namespace Crystal\Payments;

use PDO;

/** Append-only financial events. Operational attempts are written after rollback. */
final class CampaignAudit
{
    public function __construct(private PDO $db, private string $environment, private ?PDO $attemptDb = null)
    {
        if (!in_array($environment, ['test', 'production'], true)) throw new \DomainException('invalid_configuration');
    }

    public static function filtered(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 6) return '[depth_limit]';
        if (is_array($value)) {
            $clean = [];
            foreach (array_slice($value, 0, 100, true) as $key => $item) {
                if (is_string($key) && preg_match('/token|password|secret|signature|authorization|card|payload|email/i', $key)) continue;
                $clean[$key] = self::filtered($item, $depth + 1);
            }
            return $clean;
        }
        if (is_string($value)) return mb_strcut($value, 0, 4000, 'UTF-8');
        return is_int($value) || is_bool($value) || $value === null ? $value : '[unsupported]';
    }

    public static function json(mixed $value): string
    {
        return json_encode(self::filtered($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function event(string $type, array $context, array $before = [], array $after = [], string $reason = '', ?int $actorId = null): void
    {
        if (!$this->db->inTransaction()) throw new \LogicException('transaction_required');
        if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $type)) throw new \DomainException('invalid_audit_event');
        $correlation = $context['correlation_id'] ?? bin2hex(random_bytes(16));
        if (!is_string($correlation) || strlen($correlation) > 128) throw new \DomainException('invalid_correlation');
        $values = [$this->environment, $type, $actorId === null ? 'service' : 'admin', $actorId];
        foreach (['campaign_id', 'order_id', 'payment_id', 'right_id', 'case_id'] as $field) $values[] = $context[$field] ?? null;
        array_push($values, $correlation, mb_strcut($reason, 0, 1000, 'UTF-8'), self::json($before), self::json($after));
        $q = $this->db->prepare('INSERT INTO myaac_payment_audit(environment,event_type,actor_type,actor_id,campaign_id,order_id,payment_id,right_id,case_id,correlation_id,reason,before_json,after_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,UNIX_TIMESTAMP())');
        $q->execute($values);
    }

    public function attempt(string $origin, string $correlationId, string $result, ?string $errorCode, int $durationMs, ?string $orderPublicId = null, ?string $externalId = null): void
    {
        $db = $this->attemptDb ?? $this->db;
        if ($db->inTransaction()) throw new \LogicException('attempt_requires_independent_connection');
        foreach ([$origin, $result] as $value) if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $value)) throw new \DomainException('invalid_attempt');
        if ($errorCode !== null && !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $errorCode)) $errorCode = 'infrastructure_failure';
        if (strlen($correlationId) > 128 || ($orderPublicId !== null && !preg_match('/^[a-f0-9]{32}$/D', $orderPublicId)) || ($externalId !== null && !preg_match('/^[0-9]{1,128}$/D', $externalId))) throw new \DomainException('invalid_attempt');
        $q = $db->prepare('INSERT INTO myaac_payment_attempts(environment,correlation_id,origin,order_public_id,external_id,result,error_code,duration_ms,created_at) VALUES(?,?,?,?,?,?,?,?,UNIX_TIMESTAMP())');
        $q->execute([$this->environment, $correlationId, $origin, $orderPublicId, $externalId, $result, $errorCode, max(0, min(4294967295, $durationMs))]);
    }
}
