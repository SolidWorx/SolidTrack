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

namespace App\Time;

use Carbon\CarbonInterval;

/**
 * Intervals are built from whole hours, minutes and seconds, never from a float. `CarbonInterval::hours()`
 * builds its interval from a *string*, so a fractional hour can lose a second, and a residual such as
 * 1.3E-7 is rendered in scientific notation, which Carbon rejects ("Invalid part 1.3E-"). Durations here
 * are only second-accurate, so working in whole seconds is lossless.
 */
final readonly class Duration
{
    public static function fromHours(float $hours): CarbonInterval
    {
        return self::fromSeconds((int) round($hours * 3600));
    }

    public static function fromSeconds(int $seconds): CarbonInterval
    {
        $sign = $seconds < 0 ? -1 : 1;
        $seconds = abs($seconds);

        return CarbonInterval::create(0, 0, 0, 0, $sign * intdiv($seconds, 3600), $sign * intdiv($seconds % 3600, 60), $sign * ($seconds % 60));
    }
}
