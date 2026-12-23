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

/**
 * A named period, relative to today in some timezone. Saved and scheduled reports store the intent,
 * never the dates it resolved to.
 *
 * A custom range is written `custom:2026-03-01..2026-03-31` (both dates included) and has no case
 * here; {@see PeriodResolver::resolve()} accepts it as a string.
 */
enum PeriodIntent: string
{
    case Today = 'today';
    case Yesterday = 'yesterday';
    case ThisWeek = 'this_week';
    case LastWeek = 'last_week';
    case ThisMonth = 'this_month';
    case LastMonth = 'last_month';
    case ThisQuarter = 'this_quarter';
    case LastQuarter = 'last_quarter';
    case ThisYear = 'this_year';
    case LastYear = 'last_year';
    // The rolling ranges include today: "last 7 days" is today and the six days before it.
    case Last7Days = 'last_7_days';
    case Last30Days = 'last_30_days';
    case Last90Days = 'last_90_days';

    public const string CUSTOM_PREFIX = 'custom:';

    public function label(): string
    {
        return match ($this) {
            self::Today => 'Today',
            self::Yesterday => 'Yesterday',
            self::ThisWeek => 'This week',
            self::LastWeek => 'Last week',
            self::ThisMonth => 'This month',
            self::LastMonth => 'Last month',
            self::ThisQuarter => 'This quarter',
            self::LastQuarter => 'Last quarter',
            self::ThisYear => 'This year',
            self::LastYear => 'Last year',
            self::Last7Days => 'Last 7 days',
            self::Last30Days => 'Last 30 days',
            self::Last90Days => 'Last 90 days',
        };
    }

    /**
     * The intent for a custom range of local dates (`Y-m-d`, both included).
     */
    public static function custom(string $from, string $to): string
    {
        return self::CUSTOM_PREFIX . $from . '..' . $to;
    }
}
