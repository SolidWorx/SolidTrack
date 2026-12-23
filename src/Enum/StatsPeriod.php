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

namespace App\Enum;

use App\Domain\Time\PeriodIntent;

enum StatsPeriod: string
{
    case AllTime = 'all';
    case Month = 'month';
    case Year = 'year';

    public function label(): string
    {
        return match ($this) {
            self::AllTime => 'All time',
            self::Month => 'This month',
            self::Year => 'This year',
        };
    }

    /**
     * The period to resolve (see TimeContext::period()), or null for "no date filter" (all time).
     */
    public function intent(): ?PeriodIntent
    {
        return match ($this) {
            self::AllTime => null,
            self::Month => PeriodIntent::ThisMonth,
            self::Year => PeriodIntent::ThisYear,
        };
    }
}
