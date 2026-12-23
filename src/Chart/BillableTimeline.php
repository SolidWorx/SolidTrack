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

namespace App\Chart;

use App\Domain\Time\Period;
use App\Domain\Time\PeriodResolver;
use Carbon\CarbonImmutable;
use Carbon\WeekDay;
use DateTimeImmutable;
use DateTimeInterface;
use function count;
use function round;

/**
 * Billable and non-billable time per local day (or per week, for periods longer than about two
 * months), for the stacked bar chart.
 *
 * Days and weeks are cut in PHP in the period's timezone, which SQL cannot do portably; the sums
 * themselves come from SQL. Time is put in the bucket of the day its entry started.
 */
final class BillableTimeline
{
    private const int MAX_DAILY_BARS = 62;

    /**
     * @var array<string, array{label: string, billable: int, nonBillable: int}>
     */
    private array $buckets = [];

    private readonly bool $weekly;

    public function __construct(
        private readonly Period $period,
        private readonly PeriodResolver $resolver,
        private readonly WeekDay $weekStart = WeekDay::Monday,
        string $dayLabel = 'M j',
    ) {
        $dates = $period->dates();
        $this->weekly = count($dates) > self::MAX_DAILY_BARS;

        foreach ($dates as $date) {
            // Noon exists on every date, whatever daylight saving does around midnight.
            $key = $this->key(new DateTimeImmutable($date . ' 12:00', $period->timezone));
            $this->buckets[$key] ??= [
                'label' => CarbonImmutable::createFromFormat('!Y-m-d', $key, 'UTC')?->format($dayLabel) ?? $key,
                'billable' => 0,
                'nonBillable' => 0,
            ];
        }
    }

    /**
     * Adds time that started at `$startedAt`; time outside the period is ignored.
     */
    public function add(DateTimeInterface $startedAt, bool $billable, int $seconds): void
    {
        if (! $this->period->contains($startedAt)) {
            return;
        }

        $key = $this->key($startedAt);
        if (isset($this->buckets[$key])) {
            $this->buckets[$key][$billable ? 'billable' : 'nonBillable'] += $seconds;
        }
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        return array_values(array_map(static fn (array $bucket): string => $bucket['label'], $this->buckets));
    }

    /**
     * Hours per bar, rounded for display; totals are never read back from these.
     *
     * @return list<float>
     */
    public function billableHours(): array
    {
        return array_values(array_map(static fn (array $bucket): float => round($bucket['billable'] / 3600, 2), $this->buckets));
    }

    /**
     * @return list<float>
     */
    public function nonBillableHours(): array
    {
        return array_values(array_map(static fn (array $bucket): float => round($bucket['nonBillable'] / 3600, 2), $this->buckets));
    }

    private function key(DateTimeInterface $instant): string
    {
        return $this->weekly
            ? $this->resolver->week($instant, $this->period->timezone, $this->weekStart)->fromDate()
            : $this->period->localDate($instant);
    }
}
