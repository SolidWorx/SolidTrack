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

namespace App\Twig\Extension;

use App\Time\Duration;
use Carbon\CarbonInterval;
use DateInterval;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use function intdiv;
use function is_int;
use function sprintf;

final class DateIntervalExtension
{
    #[AsTwigFunction(name: 'format_interval')]
    public function formatDateInterval(CarbonInterval $interval, bool $humanReadable = true): string
    {
        $interval = Duration::fromSeconds((int) round($interval->totalSeconds));

        if ($humanReadable) {
            return $interval->forHumans(short: true, parts: 3);
        }

        $format = '%I:%S';

        if ($interval->totalHours > 0) {
            $format = '%H:' . $format;
        }

        return $interval->format($format);
    }

    /**
     * `{{ entry.duration|duration }}`: hours and minutes as `h:mm`, such as `7:05` or `31:30`, for
     * timesheet columns. Takes whole seconds or an interval; leftover seconds are dropped.
     */
    #[AsTwigFilter(name: 'duration')]
    public function duration(DateInterval|int|null $duration): string
    {
        if ($duration === null) {
            return '';
        }

        $seconds = is_int($duration) ? $duration : (int) CarbonInterval::instance($duration)->totalSeconds;
        $sign = $seconds < 0 ? '-' : '';
        $seconds = abs($seconds);

        return sprintf('%s%d:%02d', $sign, intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }
}
