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

namespace App\Domain\Report;

use App\Domain\Rate\AmountCalculator;
use App\Domain\Rate\RateBucket;
use App\Time\Duration;
use Carbon\CarbonInterval;
use SolidWorx\Platform\PlatformBundle\Money\Money;

/**
 * Whole-period totals: time split by billable, and amounts per currency.
 *
 * Amounts are only ever summed within one currency, so they are keyed by currency code. Billable time
 * on a project without a rate, or whose client has no currency, adds time but no amount.
 */
final readonly class PeriodTotals
{
    /**
     * @param list<RateBucket> $buckets
     */
    public function __construct(
        public int $totalSeconds = 0,
        public int $billableSeconds = 0,
        public int $entries = 0,
        private array $buckets = [],
    ) {
    }

    /**
     * @param iterable<TotalsRow> $rows
     */
    public static function fromRows(iterable $rows): self
    {
        $totals = new self();

        foreach ($rows as $row) {
            $totals = $totals->plusRow($row);
        }

        return $totals;
    }

    public function plusRow(TotalsRow $row): self
    {
        $bucket = $row->bucket();

        return new self(
            $this->totalSeconds + $row->seconds,
            $this->billableSeconds + ($row->billable ? $row->seconds : 0),
            $this->entries + $row->entries,
            $bucket instanceof RateBucket ? [...$this->buckets, $bucket] : $this->buckets,
        );
    }

    /**
     * Adds time that is not a query row yet, such as a running entry.
     *
     * @param Money|null $rate the hourly rate, null when the time has none
     */
    public function plus(int $seconds, bool $billable, ?Money $rate, int $entries = 1): self
    {
        return new self(
            $this->totalSeconds + $seconds,
            $this->billableSeconds + ($billable ? $seconds : 0),
            $this->entries + $entries,
            $billable && $rate instanceof Money ? [...$this->buckets, new RateBucket($seconds, $rate)] : $this->buckets,
        );
    }

    /**
     * What the billable time is worth: one amount per currency, worked out per rate bucket.
     *
     * @return list<Money>
     */
    public function amounts(): array
    {
        return new AmountCalculator()->amounts($this->buckets);
    }

    public function nonBillableSeconds(): int
    {
        return $this->totalSeconds - $this->billableSeconds;
    }

    public function total(): CarbonInterval
    {
        return Duration::fromSeconds($this->totalSeconds);
    }

    public function billable(): CarbonInterval
    {
        return Duration::fromSeconds($this->billableSeconds);
    }

    public function nonBillable(): CarbonInterval
    {
        return Duration::fromSeconds($this->nonBillableSeconds());
    }
}
