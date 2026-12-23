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

namespace App\Domain\Time;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A half-open interval of instants, `[start, end)`, cut at local midnights in one timezone.
 *
 * `start` and `end` are in UTC, ready to compare with stored times. An entry belongs to the period
 * when its start time is inside it; entries that cross the end are not split. A day is 23, 24 or
 * 25 hours long depending on daylight saving, so never count a period's days by dividing seconds.
 */
final readonly class Period
{
    public CarbonImmutable $start;

    public CarbonImmutable $end;

    public function __construct(
        DateTimeInterface $start,
        DateTimeInterface $end,
        public DateTimeZone $timezone,
        /**
         * The intent this was resolved from, such as `this_week` or `custom:2026-03-01..2026-03-31`.
         */
        public string $intent,
    ) {
        if ($end <= $start) {
            throw new InvalidArgumentException('A period must end after it starts.');
        }

        $this->start = CarbonImmutable::instance($start)->utc();
        $this->end = CarbonImmutable::instance($end)->utc();
    }

    public function contains(DateTimeInterface $instant): bool
    {
        return $instant >= $this->start && $instant < $this->end;
    }

    /**
     * The first instant, in the period's timezone.
     */
    public function localStart(): CarbonImmutable
    {
        return $this->start->setTimezone($this->timezone);
    }

    /**
     * The first local date in the period, `Y-m-d`.
     */
    public function fromDate(): string
    {
        return $this->localStart()
            ->format('Y-m-d');
    }

    /**
     * The last local date in the period, `Y-m-d` (the end itself is the next day's midnight).
     */
    public function toDate(): string
    {
        return $this->end->subSecond()
            ->setTimezone($this->timezone)
            ->format('Y-m-d');
    }

    /**
     * Every local date in the period, `Y-m-d`, in order.
     *
     * @return list<string>
     */
    public function dates(): array
    {
        // Calendar arithmetic on a zone without daylight saving, so no day is skipped or repeated.
        $utc = new DateTimeZone('UTC');
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $this->fromDate(), $utc);
        $last = $this->toDate();
        $dates = [];

        while ($day instanceof CarbonImmutable && $day->format('Y-m-d') <= $last) {
            $dates[] = $day->format('Y-m-d');
            $day = $day->addDay();
        }

        return $dates;
    }

    /**
     * The local date `$instant` falls on in this period's timezone, `Y-m-d`.
     */
    public function localDate(DateTimeInterface $instant): string
    {
        return CarbonImmutable::instance($instant)->setTimezone($this->timezone)->format('Y-m-d');
    }

    public function timezoneName(): string
    {
        return $this->timezone->getName();
    }
}
