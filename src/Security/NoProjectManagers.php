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

namespace App\Security;

use App\Entity\Project;
use App\Entity\User;
use Override;

/**
 * The lookup until projects have members: nobody manages a project.
 */
final readonly class NoProjectManagers implements ProjectManagerLookup
{
    #[Override]
    public function manages(User $user, Project $project): bool
    {
        return false;
    }
}
