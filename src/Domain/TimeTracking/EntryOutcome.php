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

namespace App\Domain\TimeTracking;

use App\Entity\TimeEntry;

/**
 * A change that went through: the entry it saved, the warnings to show, and the timer it stopped
 * to make room, if it started one.
 */
final readonly class EntryOutcome
{
    /**
     * @param list<Violation> $warnings
     */
    public function __construct(
        public TimeEntry $entry,
        public array $warnings = [],
        public ?TimeEntry $stopped = null,
    ) {
    }
}
