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
use Override;

/**
 * The lock check until entries can be locked or invoiced: nothing is.
 */
final readonly class NoLockedEntries implements EntryLocks
{
    #[Override]
    public function hasLockedEntries(Client|Project|Task|Tag $item): bool
    {
        return false;
    }
}
