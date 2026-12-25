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

namespace App\Domain\Archive;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\Task;

/**
 * Whether any time on an item is locked or invoiced. Such an item cannot be soft-deleted.
 *
 * Locking and invoicing do not exist yet, so {@see NoLockedEntries} is the only implementation and
 * answers no. When they arrive, an implementation that looks at the entries replaces it.
 */
interface EntryLocks
{
    public function hasLockedEntries(Client|Project|Task|Tag $item): bool;
}
