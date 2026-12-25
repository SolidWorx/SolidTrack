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

namespace App\Domain\Project;

use App\Entity\ProjectMember;
use App\Entity\User;
use App\Enum\ProjectVisibility;
use App\Security\WorkspaceAccess;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Keeps the private projects a person cannot see out of a query.
 *
 * Owners and admins see every project; everyone else sees the public ones and the private ones they
 * are a member of. Pickers and lists call this so the rule is one place; the matching single-item
 * check is {@see \App\Security\ProjectVoter}. With nobody signed in (a console command, the demo
 * seed) nothing is hidden.
 */
final readonly class ProjectVisibilityFilter
{
    public function __construct(
        private Security $security,
        private WorkspaceAccess $access,
    ) {
    }

    /**
     * Adds the condition to a query that has the project under `$projectAlias`.
     */
    public function restrict(QueryBuilder $qb, string $projectAlias): QueryBuilder
    {
        $user = $this->security->getUser();
        if (! $user instanceof User || $this->access->isAdmin($user)) {
            return $qb;
        }

        $qb->andWhere(sprintf(
            '(%1$s.visibility = :project_visibility_public OR EXISTS (SELECT 1 FROM %2$s visible_member WHERE visible_member.project = %1$s AND visible_member.user = :project_visibility_user))',
            $projectAlias,
            ProjectMember::class,
        ))
            ->setParameter('project_visibility_public', ProjectVisibility::Public)
            ->setParameter('project_visibility_user', $user->getId(), UlidType::NAME);

        return $qb;
    }
}
