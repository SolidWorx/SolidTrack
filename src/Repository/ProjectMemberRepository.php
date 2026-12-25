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

namespace App\Repository;

use App\Entity\Project;
use App\Entity\ProjectMember;
use App\Entity\User;
use App\Enum\ProjectRole;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends EntityRepository<ProjectMember>
 */
final class ProjectMemberRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectMember::class);
    }

    public function findMembership(User $user, Project $project): ?ProjectMember
    {
        return $this->findOneBy(['project' => $project, 'user' => $user]);
    }

    public function isMember(User $user, Project $project): bool
    {
        return $this->findMembership($user, $project) instanceof ProjectMember;
    }

    public function hasRole(User $user, Project $project, ProjectRole $role): bool
    {
        return $this->findMembership($user, $project)?->getRole() === $role;
    }

    /**
     * @return list<ProjectMember>
     */
    public function forProject(Project $project): array
    {
        return array_values($this->createQueryBuilder('m')
            ->innerJoin('m.user', 'u')
            ->where('m.project = :project')
            ->setParameter('project', $project->getId(), UlidType::NAME)
            ->orderBy('u.email', SortDirection::Ascending)
            ->getQuery()
            ->getResult());
    }
}
