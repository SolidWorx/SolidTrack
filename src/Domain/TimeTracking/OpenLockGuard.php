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
use Override;

/**
 * Lets every change through. The lock date and auto-lock settings are stored but not enforced yet;
 * the guard that enforces them replaces this one.
 */
final readonly class OpenLockGuard implements LockGuard
{
    #[Override]
    public function assertCanModify(TimeEntry $entry, EntryChange $change): void
    {
    }
}
