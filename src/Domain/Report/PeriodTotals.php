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

use App\Time\Duration;
use Carbon\CarbonInterval;

/**
 * Whole-period totals: time split by billable, and amounts per currency.
 *
 * Amounts are only ever summed within one currency, so they are keyed by currency code. Billable time
 * on a project without a rate, or whose client has no currency, adds time but no amount.
 */
final readonly class PeriodTotals
{
    /**
     * @param array<string, float> $amounts
     */
    public function __construct(
        public int $totalSeconds = 0,
        public int $billableSeconds = 0,
        public int $entries = 0,
        public array $amounts = [],
    ) {
    }

    /**
     * @param iterable<TotalsRow> $rows
     */
    public static function fromRows(iterable $rows): self
    {
        $totals = new self();

        foreach ($rows as $row) {
            $totals = $totals->plus($row->seconds, $row->billable, $row->rate, $row->currency, $row->entries);
        }

        return $totals;
    }

    public function plus(int $seconds, bool $billable, ?float $rate, ?string $currency, int $entries = 1): self
    {
        $amounts = $this->amounts;
        if ($billable && $rate !== null && $currency !== null) {
            $amounts[$currency] = ($amounts[$currency] ?? 0.0) + $seconds / 3600 * $rate;
        }

        return new self(
            $this->totalSeconds + $seconds,
            $this->billableSeconds + ($billable ? $seconds : 0),
            $this->entries + $entries,
            $amounts,
        );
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
