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

/**
 * Whether a user manages a project: the manager column of the role matrix applies to them there,
 * whatever their role in the workspace.
 *
 * Nothing assigns people to projects yet, so {@see NoProjectManagers} answers no. When project
 * members exist, a lookup backed by their role replaces it and every voter picks it up.
 */
interface ProjectManagerLookup
{
    public function manages(User $user, Project $project): bool;
}
