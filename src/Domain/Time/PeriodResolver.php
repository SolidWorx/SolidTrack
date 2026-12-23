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
use Carbon\WeekDay;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use function preg_match;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Turns a period intent ("this week", "last month", a custom date range) into a {@see Period}: the
 * half-open UTC interval from one local midnight to another, in a given timezone and week start.
 *
 * Every day, week and month boundary in the app comes from here. Dates are counted on the calendar
 * and only turned into instants at the end, so a day is 23 or 25 hours long when daylight saving
 * starts or ends, and nothing assumes 86 400 seconds.
 *
 * It knows nothing about users; {@see TimeContext} picks the timezone and week start.
 * @see \App\Tests\Domain\Time\PeriodResolverTest
 */
final readonly class PeriodResolver
{
    private const string DATE = '!Y-m-d';

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param PeriodIntent|string $intent a {@see PeriodIntent}, its value, or `custom:Y-m-d..Y-m-d`
     *
     * @throws InvalidArgumentException for an intent or date range it cannot read
     */
    public function resolve(PeriodIntent|string $intent, DateTimeZone $timezone, WeekDay $weekStart = WeekDay::Monday, ?DateTimeInterface $now = null): Period
    {
        if (\is_string($intent)) {
            if (str_starts_with($intent, PeriodIntent::CUSTOM_PREFIX)) {
                return $this->custom(substr($intent, strlen(PeriodIntent::CUSTOM_PREFIX)), $timezone);
            }

            $intent = PeriodIntent::tryFrom($intent) ?? throw new InvalidArgumentException(sprintf('Unknown period "%s".', $intent));
        }

        $today = $this->localDate($now ?? $this->clock->now(), $timezone);
        $weekFirst = self::weekFirstDay($today, $weekStart);
        $monthFirst = $today->startOfMonth();
        $quarterFirst = $monthFirst->setDate($today->year, (int) (($today->month - 1) / 3) * 3 + 1, 1);
        $yearFirst = $monthFirst->setDate($today->year, 1, 1);

        [$first, $next] = match ($intent) {
            PeriodIntent::Today => [$today, $today->addDay()],
            PeriodIntent::Yesterday => [$today->subDay(), $today],
            PeriodIntent::ThisWeek => [$weekFirst, $weekFirst->addWeek()],
            PeriodIntent::LastWeek => [$weekFirst->subWeek(), $weekFirst],
            PeriodIntent::ThisMonth => [$monthFirst, $monthFirst->addMonthNoOverflow()],
            PeriodIntent::LastMonth => [$monthFirst->subMonthNoOverflow(), $monthFirst],
            PeriodIntent::ThisQuarter => [$quarterFirst, $quarterFirst->addMonthsNoOverflow(3)],
            PeriodIntent::LastQuarter => [$quarterFirst->subMonthsNoOverflow(3), $quarterFirst],
            PeriodIntent::ThisYear => [$yearFirst, $yearFirst->addYear()],
            PeriodIntent::LastYear => [$yearFirst->subYear(), $yearFirst],
            PeriodIntent::Last7Days => [$today->subDays(6), $today->addDay()],
            PeriodIntent::Last30Days => [$today->subDays(29), $today->addDay()],
            PeriodIntent::Last90Days => [$today->subDays(89), $today->addDay()],
        };

        return $this->between($first, $next, $timezone, $intent->value);
    }

    /**
     * The local day that contains `$instant`.
     */
    public function day(DateTimeInterface $instant, DateTimeZone $timezone): Period
    {
        $date = $this->localDate($instant, $timezone);

        return $this->between($date, $date->addDay(), $timezone, PeriodIntent::custom($date->format('Y-m-d'), $date->format('Y-m-d')));
    }

    /**
     * The week that contains `$instant`, starting on `$weekStart`.
     */
    public function week(DateTimeInterface $instant, DateTimeZone $timezone, WeekDay $weekStart = WeekDay::Monday): Period
    {
        $first = self::weekFirstDay($this->localDate($instant, $timezone), $weekStart);
        $next = $first->addWeek();

        return $this->between($first, $next, $timezone, PeriodIntent::custom($first->format('Y-m-d'), $next->subDay()->format('Y-m-d')));
    }

    /**
     * A range of local dates, `Y-m-d..Y-m-d`, both included.
     *
     * @throws InvalidArgumentException when a date is malformed or the range ends before it starts
     */
    public function custom(string $range, DateTimeZone $timezone): Period
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})\.\.(\d{4}-\d{2}-\d{2})$/', $range, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('Write a custom period as "Y-m-d..Y-m-d", not "%s".', $range));
        }

        $from = self::date($matches[1]);
        $to = self::date($matches[2]);

        if ($to < $from) {
            throw new InvalidArgumentException('A custom period cannot end before it starts.');
        }

        return $this->between($from, $to->addDay(), $timezone, PeriodIntent::custom($matches[1], $matches[2]));
    }

    /**
     * Local midnight of `$first` up to local midnight of `$next`, as UTC instants.
     */
    private function between(CarbonImmutable $first, CarbonImmutable $next, DateTimeZone $timezone, string $intent): Period
    {
        return new Period(self::midnight($first, $timezone), self::midnight($next, $timezone), $timezone, $intent);
    }

    /**
     * The first instant of a local date. Where daylight saving skips midnight, the day starts at
     * the first wall-clock time that exists, which PHP picks when it is given the missing one.
     */
    private static function midnight(CarbonImmutable $date, DateTimeZone $timezone): DateTimeImmutable
    {
        return new DateTimeImmutable($date->format('Y-m-d') . ' 00:00:00', $timezone);
    }

    /**
     * The local calendar date of `$instant`, held as midnight UTC so that adding days, weeks and
     * months is plain calendar arithmetic with no daylight saving in the way.
     */
    private function localDate(DateTimeInterface $instant, DateTimeZone $timezone): CarbonImmutable
    {
        return self::date(CarbonImmutable::instance($instant)->setTimezone($timezone)->format('Y-m-d'));
    }

    private static function weekFirstDay(CarbonImmutable $date, WeekDay $weekStart): CarbonImmutable
    {
        return $date->subDays(($date->dayOfWeek - $weekStart->value + 7) % 7);
    }

    private static function date(string $value): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat(self::DATE, $value, 'UTC');

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException(sprintf('"%s" is not a date in the form Y-m-d.', $value));
        }

        return $date;
    }
}
