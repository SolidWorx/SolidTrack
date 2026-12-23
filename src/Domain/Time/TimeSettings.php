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

use Carbon\WeekDay;
use DateTimeZone;

/**
 * The timezone and first day of the week that periods are cut in.
 */
final readonly class TimeSettings
{
    public function __construct(
        public DateTimeZone $timezone,
        public WeekDay $weekStart = WeekDay::Monday,
    ) {
    }
}
