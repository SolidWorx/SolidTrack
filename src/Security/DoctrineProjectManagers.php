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
use App\Enum\ProjectRole;
use App\Repository\ProjectMemberRepository;
use Override;

/**
 * Whoever has the manager role on a project manages it. See {@see \App\Entity\ProjectMember}.
 */
final readonly class DoctrineProjectManagers implements ProjectManagerLookup
{
    public function __construct(
        private ProjectMemberRepository $members,
    ) {
    }

    #[Override]
    public function manages(User $user, Project $project): bool
    {
        return $this->members->hasRole($user, $project, ProjectRole::Manager);
    }
}
