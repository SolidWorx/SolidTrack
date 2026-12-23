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

namespace App\Tests\Domain\Workspace;

use App\Domain\Workspace\WorkingDays;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkingDays::class)]
final class WorkingDaysTest extends TestCase
{
    public function testWeekdaysAreMondayToFriday(): void
    {
        self::assertSame([1, 2, 3, 4, 5], WorkingDays::weekdays()->days());
        self::assertSame(31, WorkingDays::weekdays()->mask);
    }

    public function testDaysRoundTripThroughTheMask(): void
    {
        $days = WorkingDays::fromDays([7, 1, 3]);

        self::assertSame(0b1000101, $days->mask);
        self::assertSame([1, 3, 7], WorkingDays::fromMask($days->mask)->days());
        self::assertTrue($days->includes(7));
        self::assertFalse($days->includes(2));
        self::assertSame(3, $days->count());
    }

    public function testAnImpossibleDayIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        WorkingDays::fromDays([8]);
    }

    public function testAnImpossibleMaskIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        WorkingDays::fromMask(128);
    }
}
