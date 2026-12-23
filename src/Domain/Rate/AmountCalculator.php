<?php

declare(strict_types=1);

/*
 * This file is part of SolidTrack project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace App\Domain\Rate;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use function array_values;
use function ksort;
use function sprintf;

/**
 * What billable time is worth, in exact money.
 *
 * Time at the same rate and currency forms one bucket, and an amount is worked out once per bucket,
 * never per entry:
 *
 *     hours        = round_half_even(SUM(seconds) / 3600, 6)
 *     amount_minor = round_half_even(hours * rate_minor, 0)
 *
 * A group's amount is the sum of its buckets' amounts. Amounts in different currencies are never added:
 * the result is one amount per currency.
 * @see \App\Tests\Domain\Rate\AmountCalculatorTest
 */
final readonly class AmountCalculator
{
    private const int HOURS_SCALE = 6;

    private const int SECONDS_PER_HOUR = 3600;

    /**
     * @param iterable<RateBucket> $buckets buckets may repeat a rate; they are merged before rounding
     *
     * @return list<Money> one amount per currency, ordered by currency code
     */
    public function amounts(iterable $buckets): array
    {
        /** @var array<string, RateBucket> $merged */
        $merged = [];
        foreach ($buckets as $bucket) {
            $key = sprintf('%s:%d', $bucket->rate->getCurrency()->getCode(), $bucket->rate->getAmountMinor());
            $merged[$key] = new RateBucket((isset($merged[$key]) ? $merged[$key]->seconds : 0) + $bucket->seconds, $bucket->rate);
        }

        $amounts = [];
        foreach ($merged as $bucket) {
            $amounts[] = $this->bucketAmount($bucket);
        }

        return $this->total($amounts);
    }

    /**
     * The worth of one bucket, in the currency of its rate.
     */
    public function bucketAmount(RateBucket $bucket): Money
    {
        $hours = BigDecimal::of($bucket->seconds)
            ->dividedBy(self::SECONDS_PER_HOUR, self::HOURS_SCALE, RoundingMode::HalfEven);

        return $bucket->rate->multipliedBy((string) $hours, Money::DEFAULT_ROUNDING);
    }

    /**
     * Adds amounts per currency. Amounts in different currencies stay apart.
     *
     * @param iterable<Money> $amounts
     *
     * @return list<Money> one amount per currency, ordered by currency code
     */
    public function total(iterable $amounts): array
    {
        /** @var array<string, Money> $totals */
        $totals = [];
        foreach ($amounts as $amount) {
            $code = $amount->getCurrency()->getCode();
            $totals[$code] = isset($totals[$code]) ? $totals[$code]->plus($amount) : $amount;
        }

        ksort($totals);

        return array_values($totals);
    }
}
