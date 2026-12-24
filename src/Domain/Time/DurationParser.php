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

use function intdiv;
use function mb_strtolower;
use function preg_match;
use function str_pad;
use function strlen;
use function trim;

/**
 * Reads a length of time the way people type it and returns whole seconds.
 *
 * Accepted: `1:30` and `1:30:15` (clock style), `1.5` or `1,5` and `.25` (decimal hours, either
 * separator), `1h30`, `1h 30m`, `2h`, `90m` and `90min` (with units), and a bare whole number,
 * read as hours up to {@see self::BARE_HOURS_UP_TO} and as minutes above it.
 *
 * The browser has the same rules in `assets/lib/duration_parser.ts` for instant feedback; this one
 * decides. Both run the cases in `tests/fixtures/duration-cases.json`.
 * @see \App\Tests\Domain\Time\DurationParserTest
 */
final class DurationParser
{
    /**
     * A bare whole number up to this many is hours (`8` is 8 h); a larger one is minutes (`45` is
     * 45 min). Kept in one place because the rule may still change.
     */
    public const int BARE_HOURS_UP_TO = 9;

    public const int MAX_SECONDS = 86_400;

    private const string MINUTE_UNIT = '(?:m|min|mins)';

    /**
     * @throws InvalidDuration when the text is not a length of time, or is longer than a day
     */
    public static function parse(string $input): int
    {
        $text = mb_strtolower(trim($input));
        if ($text === '') {
            throw InvalidDuration::empty();
        }

        $seconds = self::read($text);
        if ($seconds === null) {
            throw InvalidDuration::unreadable($input);
        }

        if ($seconds > self::MAX_SECONDS) {
            throw InvalidDuration::tooLong($input);
        }

        return $seconds;
    }

    private static function read(string $text): ?int
    {
        // 1:30, 01:30, 1:30:15
        if (preg_match('/^(\d{1,5}):(\d{1,2})(?::(\d{1,2}))?$/', $text, $m) === 1) {
            $minutes = (int) $m[2];
            $seconds = (int) ($m[3] ?? 0);
            if ($minutes > 59 || $seconds > 59) {
                return null;
            }

            return (int) $m[1] * 3600 + $minutes * 60 + $seconds;
        }

        // 1.5, 1,5, .25, 1.5h
        if (preg_match('/^(\d{0,5})[.,](\d{1,6})\s*h?$/', $text, $m) === 1) {
            return (int) $m[1] * 3600 + self::fractionOfHour($m[2]);
        }

        // 8 (hours), 45 (minutes)
        if (preg_match('/^\d{1,5}$/', $text) === 1) {
            $number = (int) $text;

            return $number <= self::BARE_HOURS_UP_TO ? $number * 3600 : $number * 60;
        }

        // 2h, 2 h, 1h30, 1h 30m, 1h30min
        if (preg_match('/^(\d{1,5})\s*h(?:\s*(\d{1,2})\s*' . self::MINUTE_UNIT . '?)?$/', $text, $m) === 1) {
            $minutes = (int) ($m[2] ?? 0);
            if ($minutes > 59) {
                return null;
            }

            return (int) $m[1] * 3600 + $minutes * 60;
        }

        // 90m, 90min
        if (preg_match('/^(\d{1,5})\s*' . self::MINUTE_UNIT . '$/', $text, $m) === 1) {
            return (int) $m[1] * 60;
        }

        return null;
    }

    /**
     * The decimal digits after the separator as seconds of an hour, rounded to the nearest second,
     * in integers only.
     */
    private static function fractionOfHour(string $digits): int
    {
        $scale = (int) str_pad('1', strlen($digits) + 1, '0');

        return intdiv((int) $digits * 3600 * 2 + $scale, 2 * $scale);
    }
}
