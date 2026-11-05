<?php
declare(strict_types=1);
namespace Crystal\Payments;

/** Exact quantities only: no float, implicit rounding or browser percentages. */
final class CampaignMath
{
    public static function quantity(int $base, int $multiplier, string $type): array
    {
        if ($base < 1 || $base > AccountWriter::UINT32_MAX || !in_array($type, ['coins','vip'], true)) throw new \DomainException('invalid_campaign');
        if ($multiplier < 100 || $multiplier > 1000) throw new \DomainException('invalid_multiplier');
        $factor = $type === 'coins' ? $multiplier : 100;
        $numerator = $base * $factor;
        if ($numerator % 100 !== 0) throw new \DomainException('fractional_coins');
        $total = intdiv($numerator,100);
        if ($total > AccountWriter::UINT32_MAX) throw new \DomainException('coin_limit');
        return ['original_quantity'=>$base,'multiplier'=>$factor,'bonus_quantity'=>$total-$base,'total_quantity'=>$total];
    }

    public static function effective(string $state,int $start,?int $end,int $now): string
    {
        if ($state === 'closed' || $state === 'draft') return $state;
        if ($end !== null && $now >= $end) return 'expired';
        if ($state === 'paused') return 'paused';
        return $now < $start ? 'scheduled' : 'active';
    }

    public static function overlaps(int $start,?int $end,int $otherStart,?int $otherEnd): bool
    {
        return ($end === null || $otherStart < $end) && ($otherEnd === null || $start < $otherEnd);
    }
}
