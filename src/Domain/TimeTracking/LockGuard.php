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
 * Decides whether an entry may still change once its period is locked. {@see EntryPolicy} asks it
 * before any other rule.
 */
interface LockGuard
{
    /**
     * @throws EntryRejected with a {@see Violation::LOCKED_PERIOD} violation when the entry is locked
     */
    public function assertCanModify(TimeEntry $entry, EntryChange $change): void;
}
