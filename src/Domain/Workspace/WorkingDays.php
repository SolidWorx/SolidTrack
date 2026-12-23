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

namespace App\Domain\Workspace;

use InvalidArgumentException;
use function sprintf;

/**
 * The days a member works, stored as a bitmask: bit 0 is Monday and bit 6 is Sunday.
 *
 * Days are ISO-8601 numbers (1 = Monday ... 7 = Sunday).
 * @see \App\Tests\Domain\Workspace\WorkingDaysTest
 */
final readonly class WorkingDays
{
    public const int MONDAY_TO_FRIDAY = 0b0011111;

    private const int ALL = 0b1111111;

    private function __construct(
        public int $mask
    ) {
    }

    public static function fromMask(int $mask): self
    {
        if ($mask < 0 || $mask > self::ALL) {
            throw new InvalidArgumentException(sprintf('"%d" is not a set of working days.', $mask));
        }

        return new self($mask);
    }

    /**
     * @param iterable<int> $days ISO-8601 day numbers
     */
    public static function fromDays(iterable $days): self
    {
        $mask = 0;
        foreach ($days as $day) {
            if ($day < 1 || $day > 7) {
                throw new InvalidArgumentException(sprintf('"%d" is not a day of the week (1 to 7).', $day));
            }

            $mask |= 1 << ($day - 1);
        }

        return new self($mask);
    }

    public static function weekdays(): self
    {
        return new self(self::MONDAY_TO_FRIDAY);
    }

    /**
     * @return list<int> ISO-8601 day numbers, Monday first
     */
    public function days(): array
    {
        $days = [];
        for ($day = 1; $day <= 7; ++$day) {
            if ($this->includes($day)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    public function includes(int $day): bool
    {
        return ($this->mask & (1 << ($day - 1))) !== 0;
    }

    public function count(): int
    {
        return \count($this->days());
    }
}
