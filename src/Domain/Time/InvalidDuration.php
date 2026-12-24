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

use InvalidArgumentException;

/**
 * Text that {@see DurationParser} cannot read as a length of time. The message is written for the
 * person who typed it.
 */
final class InvalidDuration extends InvalidArgumentException
{
    public static function empty(): self
    {
        return new self('Enter a length of time, for example 1:30.');
    }

    public static function unreadable(string $input): self
    {
        return new self(sprintf('"%s" is not a length of time. Write it as 1:30, 1.5, 1h30 or 90m.', $input));
    }

    public static function tooLong(string $input): self
    {
        return new self(sprintf('"%s" is longer than 24 hours.', $input));
    }
}
