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

namespace App\Tests\Domain\Time;

use App\Domain\Time\Period;
use App\Domain\Time\PeriodIntent;
use App\Domain\Time\PeriodResolver;
use Carbon\CarbonImmutable;
use Carbon\WeekDay;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The expected boundaries were worked out independently of the resolver (with Python's zoneinfo),
 * so these tests check the dates rather than repeat the code.
 */
#[CoversClass(PeriodResolver::class)]
#[CoversClass(Period::class)]
#[CoversClass(PeriodIntent::class)]
final class PeriodResolverTest extends TestCase
{
    /**
     * @param string $now   the instant "now", in UTC
     * @param string $start the expected first instant, in UTC
     * @param string $end   the expected end (excluded), in UTC
     * @param int    $hours the length of the period; days around daylight saving are 23 or 25 hours
     */
    #[DataProvider('intents')]
    public function testResolvesEveryIntentToLocalMidnights(string $timezone, string $now, WeekDay $weekStart, string $intent, string $start, string $end, int $hours): void
    {
        $period = self::resolver($now)->resolve($intent, new DateTimeZone($timezone), $weekStart);

        self::assertSame($start, $period->start->format('Y-m-d\\TH:i:s\\Z'));
        self::assertSame($end, $period->end->format('Y-m-d\\TH:i:s\\Z'));
        self::assertSame($hours * 3600, $period->end->getTimestamp() - $period->start->getTimestamp());
        self::assertSame('00:00', $period->localStart()->format('H:i'));
        self::assertSame('00:00', $period->end->setTimezone(new DateTimeZone($timezone))->format('H:i'));
        self::assertSame($timezone, $period->timezoneName());
        self::assertSame($intent, $period->intent);
        self::assertSame('UTC', $period->start->getTimezone()->getName());
    }

    /**
     * @return iterable<string, array{string, string, WeekDay, string, string, string, int}>
     */
    public static function intents(): iterable
    {
        yield 'today, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'today', '2026-05-27T22:00:00Z', '2026-05-28T22:00:00Z', 24];
        yield 'yesterday, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'yesterday', '2026-05-26T22:00:00Z', '2026-05-27T22:00:00Z', 24];
        yield 'this_week, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'this_week', '2026-05-24T22:00:00Z', '2026-05-31T22:00:00Z', 168];
        yield 'last_week, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'last_week', '2026-05-17T22:00:00Z', '2026-05-24T22:00:00Z', 168];
        yield 'this_month, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'this_month', '2026-04-30T22:00:00Z', '2026-05-31T22:00:00Z', 744];
        yield 'last_month, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'last_month', '2026-03-31T22:00:00Z', '2026-04-30T22:00:00Z', 720];
        yield 'this_quarter, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'this_quarter', '2026-03-31T22:00:00Z', '2026-06-30T22:00:00Z', 2184];
        yield 'last_quarter, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'last_quarter', '2025-12-31T22:00:00Z', '2026-03-31T22:00:00Z', 2160];
        yield 'this_year, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'this_year', '2025-12-31T22:00:00Z', '2026-12-31T22:00:00Z', 8760];
        yield 'last_year, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'last_year', '2024-12-31T22:00:00Z', '2025-12-31T22:00:00Z', 8760];
        yield 'last_7_days, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'last_7_days', '2026-05-21T22:00:00Z', '2026-05-28T22:00:00Z', 168];
        yield 'last_30_days, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'last_30_days', '2026-04-28T22:00:00Z', '2026-05-28T22:00:00Z', 720];
        yield 'last_90_days, Monday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Monday, 'last_90_days', '2026-02-27T22:00:00Z', '2026-05-28T22:00:00Z', 2160];
        yield 'this_week, Sunday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Sunday, 'this_week', '2026-05-23T22:00:00Z', '2026-05-30T22:00:00Z', 168];
        yield 'last_week, Sunday week, Africa/Johannesburg, 2026-05-28 14:00' => ['Africa/Johannesburg', '2026-05-28T12:00:00Z', WeekDay::Sunday, 'last_week', '2026-05-16T22:00:00Z', '2026-05-23T22:00:00Z', 168];
        yield 'today, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'today', '2026-03-08T05:00:00Z', '2026-03-09T04:00:00Z', 23];
        yield 'yesterday, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'yesterday', '2026-03-07T05:00:00Z', '2026-03-08T05:00:00Z', 24];
        yield 'this_week, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'this_week', '2026-03-02T05:00:00Z', '2026-03-09T04:00:00Z', 167];
        yield 'last_week, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'last_week', '2026-02-23T05:00:00Z', '2026-03-02T05:00:00Z', 168];
        yield 'this_month, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'this_month', '2026-03-01T05:00:00Z', '2026-04-01T04:00:00Z', 743];
        yield 'last_month, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'last_month', '2026-02-01T05:00:00Z', '2026-03-01T05:00:00Z', 672];
        yield 'this_quarter, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'this_quarter', '2026-01-01T05:00:00Z', '2026-04-01T04:00:00Z', 2159];
        yield 'last_quarter, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'last_quarter', '2025-10-01T04:00:00Z', '2026-01-01T05:00:00Z', 2209];
        yield 'this_year, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'this_year', '2026-01-01T05:00:00Z', '2027-01-01T05:00:00Z', 8760];
        yield 'last_year, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'last_year', '2025-01-01T05:00:00Z', '2026-01-01T05:00:00Z', 8760];
        yield 'last_7_days, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'last_7_days', '2026-03-02T05:00:00Z', '2026-03-09T04:00:00Z', 167];
        yield 'last_30_days, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'last_30_days', '2026-02-07T05:00:00Z', '2026-03-09T04:00:00Z', 719];
        yield 'last_90_days, Monday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Monday, 'last_90_days', '2025-12-09T05:00:00Z', '2026-03-09T04:00:00Z', 2159];
        yield 'this_week, Sunday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Sunday, 'this_week', '2026-03-08T05:00:00Z', '2026-03-15T04:00:00Z', 167];
        yield 'last_week, Sunday week, America/New_York, 2026-03-08 12:00' => ['America/New_York', '2026-03-08T16:00:00Z', WeekDay::Sunday, 'last_week', '2026-03-01T05:00:00Z', '2026-03-08T05:00:00Z', 168];
        yield 'today, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'today', '2026-11-01T04:00:00Z', '2026-11-02T05:00:00Z', 25];
        yield 'yesterday, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'yesterday', '2026-10-31T04:00:00Z', '2026-11-01T04:00:00Z', 24];
        yield 'this_week, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'this_week', '2026-10-26T04:00:00Z', '2026-11-02T05:00:00Z', 169];
        yield 'last_week, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'last_week', '2026-10-19T04:00:00Z', '2026-10-26T04:00:00Z', 168];
        yield 'this_month, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'this_month', '2026-11-01T04:00:00Z', '2026-12-01T05:00:00Z', 721];
        yield 'last_month, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'last_month', '2026-10-01T04:00:00Z', '2026-11-01T04:00:00Z', 744];
        yield 'this_quarter, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'this_quarter', '2026-10-01T04:00:00Z', '2027-01-01T05:00:00Z', 2209];
        yield 'last_quarter, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'last_quarter', '2026-07-01T04:00:00Z', '2026-10-01T04:00:00Z', 2208];
        yield 'this_year, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'this_year', '2026-01-01T05:00:00Z', '2027-01-01T05:00:00Z', 8760];
        yield 'last_year, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'last_year', '2025-01-01T05:00:00Z', '2026-01-01T05:00:00Z', 8760];
        yield 'last_7_days, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'last_7_days', '2026-10-26T04:00:00Z', '2026-11-02T05:00:00Z', 169];
        yield 'last_30_days, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'last_30_days', '2026-10-03T04:00:00Z', '2026-11-02T05:00:00Z', 721];
        yield 'last_90_days, Monday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Monday, 'last_90_days', '2026-08-04T04:00:00Z', '2026-11-02T05:00:00Z', 2161];
        yield 'this_week, Sunday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Sunday, 'this_week', '2026-11-01T04:00:00Z', '2026-11-08T05:00:00Z', 169];
        yield 'last_week, Sunday week, America/New_York, 2026-11-01 12:00' => ['America/New_York', '2026-11-01T17:00:00Z', WeekDay::Sunday, 'last_week', '2026-10-25T04:00:00Z', '2026-11-01T04:00:00Z', 168];
        yield 'today, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'today', '2026-01-04T11:00:00Z', '2026-01-05T11:00:00Z', 24];
        yield 'yesterday, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'yesterday', '2026-01-03T11:00:00Z', '2026-01-04T11:00:00Z', 24];
        yield 'this_week, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'this_week', '2026-01-04T11:00:00Z', '2026-01-11T11:00:00Z', 168];
        yield 'last_week, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'last_week', '2025-12-28T11:00:00Z', '2026-01-04T11:00:00Z', 168];
        yield 'this_month, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'this_month', '2025-12-31T11:00:00Z', '2026-01-31T11:00:00Z', 744];
        yield 'last_month, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'last_month', '2025-11-30T11:00:00Z', '2025-12-31T11:00:00Z', 744];
        yield 'this_quarter, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'this_quarter', '2025-12-31T11:00:00Z', '2026-03-31T11:00:00Z', 2160];
        yield 'last_quarter, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'last_quarter', '2025-09-30T11:00:00Z', '2025-12-31T11:00:00Z', 2208];
        yield 'this_year, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'this_year', '2025-12-31T11:00:00Z', '2026-12-31T11:00:00Z', 8760];
        yield 'last_year, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'last_year', '2024-12-31T11:00:00Z', '2025-12-31T11:00:00Z', 8760];
        yield 'last_7_days, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'last_7_days', '2025-12-29T11:00:00Z', '2026-01-05T11:00:00Z', 168];
        yield 'last_30_days, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'last_30_days', '2025-12-06T11:00:00Z', '2026-01-05T11:00:00Z', 720];
        yield 'last_90_days, Monday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Monday, 'last_90_days', '2025-10-07T11:00:00Z', '2026-01-05T11:00:00Z', 2160];
        yield 'this_week, Sunday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Sunday, 'this_week', '2026-01-03T11:00:00Z', '2026-01-10T11:00:00Z', 168];
        yield 'last_week, Sunday week, Pacific/Auckland, 2026-01-05 08:00' => ['Pacific/Auckland', '2026-01-04T19:00:00Z', WeekDay::Sunday, 'last_week', '2025-12-27T11:00:00Z', '2026-01-03T11:00:00Z', 168];
        yield 'today, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'today', '2026-06-30T18:30:00Z', '2026-07-01T18:30:00Z', 24];
        yield 'yesterday, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'yesterday', '2026-06-29T18:30:00Z', '2026-06-30T18:30:00Z', 24];
        yield 'this_week, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'this_week', '2026-06-28T18:30:00Z', '2026-07-05T18:30:00Z', 168];
        yield 'last_week, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'last_week', '2026-06-21T18:30:00Z', '2026-06-28T18:30:00Z', 168];
        yield 'this_month, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'this_month', '2026-06-30T18:30:00Z', '2026-07-31T18:30:00Z', 744];
        yield 'last_month, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'last_month', '2026-05-31T18:30:00Z', '2026-06-30T18:30:00Z', 720];
        yield 'this_quarter, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'this_quarter', '2026-06-30T18:30:00Z', '2026-09-30T18:30:00Z', 2208];
        yield 'last_quarter, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'last_quarter', '2026-03-31T18:30:00Z', '2026-06-30T18:30:00Z', 2184];
        yield 'this_year, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'this_year', '2025-12-31T18:30:00Z', '2026-12-31T18:30:00Z', 8760];
        yield 'last_year, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'last_year', '2024-12-31T18:30:00Z', '2025-12-31T18:30:00Z', 8760];
        yield 'last_7_days, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'last_7_days', '2026-06-24T18:30:00Z', '2026-07-01T18:30:00Z', 168];
        yield 'last_30_days, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'last_30_days', '2026-06-01T18:30:00Z', '2026-07-01T18:30:00Z', 720];
        yield 'last_90_days, Monday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Monday, 'last_90_days', '2026-04-02T18:30:00Z', '2026-07-01T18:30:00Z', 2160];
        yield 'this_week, Sunday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Sunday, 'this_week', '2026-06-27T18:30:00Z', '2026-07-04T18:30:00Z', 168];
        yield 'last_week, Sunday week, Asia/Kolkata, 2026-07-01 03:00' => ['Asia/Kolkata', '2026-06-30T21:30:00Z', WeekDay::Sunday, 'last_week', '2026-06-20T18:30:00Z', '2026-06-27T18:30:00Z', 168];
        yield 'today, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'today', '2028-02-29T00:00:00Z', '2028-03-01T00:00:00Z', 24];
        yield 'yesterday, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'yesterday', '2028-02-28T00:00:00Z', '2028-02-29T00:00:00Z', 24];
        yield 'this_week, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'this_week', '2028-02-28T00:00:00Z', '2028-03-06T00:00:00Z', 168];
        yield 'last_week, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'last_week', '2028-02-21T00:00:00Z', '2028-02-28T00:00:00Z', 168];
        yield 'this_month, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'this_month', '2028-02-01T00:00:00Z', '2028-03-01T00:00:00Z', 696];
        yield 'last_month, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'last_month', '2028-01-01T00:00:00Z', '2028-02-01T00:00:00Z', 744];
        yield 'this_quarter, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'this_quarter', '2028-01-01T00:00:00Z', '2028-04-01T00:00:00Z', 2184];
        yield 'last_quarter, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'last_quarter', '2027-10-01T00:00:00Z', '2028-01-01T00:00:00Z', 2208];
        yield 'this_year, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'this_year', '2028-01-01T00:00:00Z', '2029-01-01T00:00:00Z', 8784];
        yield 'last_year, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'last_year', '2027-01-01T00:00:00Z', '2028-01-01T00:00:00Z', 8760];
        yield 'last_7_days, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'last_7_days', '2028-02-23T00:00:00Z', '2028-03-01T00:00:00Z', 168];
        yield 'last_30_days, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'last_30_days', '2028-01-31T00:00:00Z', '2028-03-01T00:00:00Z', 720];
        yield 'last_90_days, Monday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Monday, 'last_90_days', '2027-12-02T00:00:00Z', '2028-03-01T00:00:00Z', 2160];
        yield 'this_week, Sunday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Sunday, 'this_week', '2028-02-27T00:00:00Z', '2028-03-05T00:00:00Z', 168];
        yield 'last_week, Sunday week, UTC, 2028-02-29 10:00' => ['UTC', '2028-02-29T10:00:00Z', WeekDay::Sunday, 'last_week', '2028-02-20T00:00:00Z', '2028-02-27T00:00:00Z', 168];
        yield 'today, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'today', '2028-03-30T22:00:00Z', '2028-03-31T22:00:00Z', 24];
        yield 'yesterday, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'yesterday', '2028-03-29T22:00:00Z', '2028-03-30T22:00:00Z', 24];
        yield 'this_week, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'this_week', '2028-03-26T22:00:00Z', '2028-04-02T22:00:00Z', 168];
        yield 'last_week, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'last_week', '2028-03-19T22:00:00Z', '2028-03-26T22:00:00Z', 168];
        yield 'this_month, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'this_month', '2028-02-29T22:00:00Z', '2028-03-31T22:00:00Z', 744];
        yield 'last_month, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'last_month', '2028-01-31T22:00:00Z', '2028-02-29T22:00:00Z', 696];
        yield 'this_quarter, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'this_quarter', '2027-12-31T22:00:00Z', '2028-03-31T22:00:00Z', 2184];
        yield 'last_quarter, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'last_quarter', '2027-09-30T22:00:00Z', '2027-12-31T22:00:00Z', 2208];
        yield 'this_year, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'this_year', '2027-12-31T22:00:00Z', '2028-12-31T22:00:00Z', 8784];
        yield 'last_year, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'last_year', '2026-12-31T22:00:00Z', '2027-12-31T22:00:00Z', 8760];
        yield 'last_7_days, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'last_7_days', '2028-03-24T22:00:00Z', '2028-03-31T22:00:00Z', 168];
        yield 'last_30_days, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'last_30_days', '2028-03-01T22:00:00Z', '2028-03-31T22:00:00Z', 720];
        yield 'last_90_days, Monday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Monday, 'last_90_days', '2028-01-01T22:00:00Z', '2028-03-31T22:00:00Z', 2160];
        yield 'this_week, Sunday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Sunday, 'this_week', '2028-03-25T22:00:00Z', '2028-04-01T22:00:00Z', 168];
        yield 'last_week, Sunday week, Africa/Johannesburg, 2028-03-31 09:00' => ['Africa/Johannesburg', '2028-03-31T07:00:00Z', WeekDay::Sunday, 'last_week', '2028-03-18T22:00:00Z', '2028-03-25T22:00:00Z', 168];
    }

    public function testAcceptsTheEnumAsWellAsItsValue(): void
    {
        $resolver = self::resolver('2026-05-28T12:00:00Z');
        $zone = new DateTimeZone('Africa/Johannesburg');

        self::assertEquals($resolver->resolve('this_week', $zone), $resolver->resolve(PeriodIntent::ThisWeek, $zone));
    }

    public function testACustomRangeIncludesBothDates(): void
    {
        $period = self::resolver('2026-05-28T12:00:00Z')->resolve('custom:2024-02-28..2024-03-01', new DateTimeZone('America/New_York'));

        self::assertSame('2024-02-28T05:00:00Z', $period->start->format('Y-m-d\\TH:i:s\\Z'));
        self::assertSame('2024-03-02T05:00:00Z', $period->end->format('Y-m-d\\TH:i:s\\Z'));
        self::assertSame(['2024-02-28', '2024-02-29', '2024-03-01'], $period->dates());
        self::assertSame('2024-02-28', $period->fromDate());
        self::assertSame('2024-03-01', $period->toDate());
        self::assertSame('custom:2024-02-28..2024-03-01', $period->intent);
    }

    public function testACustomRangeOverADaylightSavingChangeKeepsEveryDate(): void
    {
        $period = self::resolver('2026-05-28T12:00:00Z')->custom('2026-03-07..2026-03-09', new DateTimeZone('America/New_York'));

        self::assertSame(['2026-03-07', '2026-03-08', '2026-03-09'], $period->dates());
        self::assertSame((24 + 23 + 24) * 3600, $period->end->getTimestamp() - $period->start->getTimestamp());
    }

    public function testADayWhoseMidnightIsSkippedStartsAtTheFirstWallClockTime(): void
    {
        // Chile moves its clocks forward at midnight, so 2026-09-06 has no 00:00 and starts at 01:00.
        $period = self::resolver('2026-09-06T15:00:00Z')->resolve(PeriodIntent::Today, new DateTimeZone('America/Santiago'));

        self::assertSame('2026-09-06 01:00', $period->localStart()->format('Y-m-d H:i'));
        self::assertSame('2026-09-06', $period->fromDate());
        self::assertSame('2026-09-06', $period->toDate());
        self::assertSame(23 * 3600, $period->end->getTimestamp() - $period->start->getTimestamp());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'unknown intent' => ['next_week'];
        yield 'malformed custom range' => ['custom:2026-01-01'];
        yield 'impossible date' => ['custom:2026-02-30..2026-03-01'];
        yield 'backwards range' => ['custom:2026-03-01..2026-02-01'];
    }

    #[DataProvider('unreadable')]
    public function testRefusesWhatItCannotRead(string $intent): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::resolver('2026-05-28T12:00:00Z')->resolve($intent, new DateTimeZone('UTC'));
    }

    public function testALateSundayEntryLandsInTheWeekOfTheUsersOwnCalendar(): void
    {
        $resolver = self::resolver('2026-01-14T12:00:00Z');
        $auckland = new DateTimeZone('Pacific/Auckland'); // UTC+13 in January
        $newYork = new DateTimeZone('America/New_York');  // UTC-5 in January

        // 23:30 on Sunday 11 January in Auckland: that same Sunday's week there, still Sunday in New York.
        $aucklandSunday = CarbonImmutable::parse('2026-01-11 23:30', $auckland);
        self::assertSame('2026-01-05', $resolver->week($aucklandSunday, $auckland)->fromDate());
        self::assertTrue($resolver->week($aucklandSunday, $auckland)->contains($aucklandSunday));

        // 23:30 on Sunday 11 January in New York is Monday afternoon in Auckland: the week of the
        // 5th for the New York user, the next week for the Auckland user.
        $newYorkSunday = CarbonImmutable::parse('2026-01-11 23:30', $newYork);
        $newYorkWeek = $resolver->week($newYorkSunday, $newYork);
        $aucklandWeek = $resolver->week($newYorkSunday, $auckland);

        self::assertSame('2026-01-05', $newYorkWeek->fromDate());
        self::assertSame('2026-01-12', $aucklandWeek->fromDate());
        self::assertTrue($newYorkWeek->contains($newYorkSunday));
        self::assertTrue($aucklandWeek->contains($newYorkSunday));
    }

    public function testThePeriodIsHalfOpen(): void
    {
        $period = self::resolver('2026-05-28T12:00:00Z')->resolve(PeriodIntent::Today, new DateTimeZone('UTC'));

        self::assertTrue($period->contains(CarbonImmutable::parse('2026-05-28T00:00:00Z')));
        self::assertTrue($period->contains(CarbonImmutable::parse('2026-05-28T23:59:59Z')));
        self::assertFalse($period->contains(CarbonImmutable::parse('2026-05-29T00:00:00Z')));
        self::assertFalse($period->contains(CarbonImmutable::parse('2026-05-27T23:59:59Z')));
    }

    public function testAWeekCanStartOnAnyDay(): void
    {
        $period = self::resolver('2026-05-28T12:00:00Z')->resolve(PeriodIntent::ThisWeek, new DateTimeZone('UTC'), WeekDay::Saturday);

        self::assertSame('2026-05-23', $period->fromDate());
        self::assertSame('2026-05-29', $period->toDate());
    }

    private static function resolver(string $now): PeriodResolver
    {
        return new PeriodResolver(new MockClock($now));
    }
}
