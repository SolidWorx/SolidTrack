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

namespace App\Tests\Enum;

use App\Domain\Time\PeriodIntent;
use App\Enum\StatsPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StatsPeriod::class)]
final class StatsPeriodTest extends TestCase
{
    public function testAllTimeHasNoPeriod(): void
    {
        self::assertNull(StatsPeriod::AllTime->intent());
    }

    public function testMonthAndYearResolveThroughThePeriodResolver(): void
    {
        self::assertSame(PeriodIntent::ThisMonth, StatsPeriod::Month->intent());
        self::assertSame(PeriodIntent::ThisYear, StatsPeriod::Year->intent());
    }

    public function testLabels(): void
    {
        self::assertSame('All time', StatsPeriod::AllTime->label());
        self::assertSame('This month', StatsPeriod::Month->label());
        self::assertSame('This year', StatsPeriod::Year->label());
    }
}
