<?php
declare(strict_types=1);
namespace Crystal\Payments;

use PDO;

final class AccountWriter
{
    public const UINT32_MAX = 4294967295;
    public const INT32_MAX = 2147483647;
    public const UNLIMITED = 65535;

    public static function transaction(PDO $db, callable $operation): mixed
    {
        $owned = !$db->inTransaction();
        if ($owned && !$db->beginTransaction()) throw new \RuntimeException('transaction_begin_failed');
        try {
            $result = $operation();
            if ($owned && !$db->commit()) throw new \RuntimeException('transaction_commit_failed');
            return $result;
        } catch (\Throwable $error) {
            if ($owned && $db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    public static function lock(PDO $db, int $accountId): array
    {
        if (!$db->inTransaction()) throw new \LogicException('transaction_required');
        $statement = $db->prepare('SELECT id,coins,coins_transferable,tournament_coins,premdays,lastday,premdays_purchased FROM accounts WHERE id=? FOR UPDATE');
        $statement->execute([$accountId]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$account) throw new \DomainException('account_not_found');
        return $account;
    }

    public static function coinField(string $field): string
    {
        if (!in_array($field, ['coins','coins_transferable','tournament_coins'], true)) throw new \DomainException('invalid_coin_field');
        return $field;
    }

    public static function changeCoins(PDO $db, int $accountId, string $field, int $delta, string $description = 'Website operation'): array
    {
        self::coinField($field);
        return self::transaction($db, function () use ($db,$accountId,$field,$delta,$description) {
            $account = self::lock($db,$accountId);
            $before = (int)$account[$field];
            $after = $before + $delta;
            if ($after < 0) throw new \DomainException('insufficient_coins');
            if ($after > self::UINT32_MAX || abs($delta) > self::UINT32_MAX) throw new \DomainException('coin_limit');
            $db->prepare("UPDATE accounts SET `$field`=? WHERE id=?")->execute([$after,$accountId]);
            if ($delta !== 0) {
                $db->prepare('INSERT INTO coins_transactions(account_id,type,coin_type,amount,description) VALUES(?,?,?,?,?)')->execute([$accountId,$delta > 0 ? 1 : 2, ['coins'=>1,'coins_transferable'=>3,'tournament_coins'=>2][$field],abs($delta),substr($description,0,3500)]);
            }
            return [$before,$after];
        });
    }

    public static function addPremiumDays(PDO $db, int $accountId, int $days, ?int $now = null): array
    {
        if ($days <= 0 || $days > self::INT32_MAX) throw new \DomainException('invalid_premium_days');
        $now ??= time();
        return self::transaction($db, function () use ($db,$accountId,$days,$now) {
            $account = self::lock($db,$accountId);
            if ((int)$account['premdays'] === self::UNLIMITED) throw new \DomainException('unlimited_vip');
            $before = (int)$account['lastday'];
            $after = max($before,$now) + $days * 86400;
            $purchased = (int)$account['premdays_purchased'] + $days;
            if ($after > self::UINT32_MAX || $purchased > self::INT32_MAX) throw new \DomainException('premium_limit');
            $remaining = (int)floor(($after-$now)/86400);
            if ($remaining >= self::UNLIMITED) throw new \DomainException('premium_limit');
            $db->prepare('UPDATE accounts SET lastday=?,premdays=?,premdays_purchased=? WHERE id=?')->execute([$after,$remaining,$purchased,$accountId]);
            return [$before,$after];
        });
    }

    public static function compareSetCoins(PDO $db, int $accountId, string $field, int $expected, int $desired): void
    {
        self::transaction($db,function () use ($db,$accountId,$field,$expected,$desired) {
            $account = self::lock($db,$accountId);
            self::coinField($field);
            if ((int)$account[$field] !== $expected) throw new \DomainException('account_changed_retry');
            self::changeCoins($db,$accountId,$field,$desired-$expected,'Website balance edit');
        });
    }

    public static function compareSetPremium(PDO $db, int $accountId, int $expectedLastday, int $expectedDays, int $days): array
    {
        return self::transaction($db,function () use ($db,$accountId,$expectedLastday,$expectedDays,$days) {
            $account = self::lock($db,$accountId);
            if ((int)$account['lastday'] !== $expectedLastday || (int)$account['premdays'] !== $expectedDays) throw new \DomainException('account_changed_retry');
            if ($days < 0 || $days > self::UNLIMITED) throw new \DomainException('invalid_premium_days');
            $lastday = $days === self::UNLIMITED || $days === 0 ? 0 : time()+$days*86400;
            if ($lastday > self::UINT32_MAX) throw new \DomainException('premium_limit');
            $db->prepare('UPDATE accounts SET premdays=?,lastday=? WHERE id=?')->execute([$days,$lastday,$accountId]);
            return [$days,$lastday];
        });
    }

    /** Original values come from a server-side form snapshot, never POST. */
    public static function editFinancialSnapshot(PDO $db, int $accountId, array $original, array $desired): void
    {
        self::transaction($db, function () use ($db,$accountId,$original,$desired) {
            self::lock($db,$accountId);
            foreach (['coins','coins_transferable'] as $field) {
                if (isset($desired[$field]) && (int)$desired[$field] !== (int)$original[$field]) {
                    self::compareSetCoins($db,$accountId,$field,(int)$original[$field],(int)$desired[$field]);
                }
            }
            if (isset($desired['premium_days']) && (int)$desired['premium_days'] !== (int)$original['premium_days']) {
                self::compareSetPremium($db,$accountId,(int)$original['lastday'],(int)$original['premdays'],(int)$desired['premium_days']);
            }
        });
    }
}
