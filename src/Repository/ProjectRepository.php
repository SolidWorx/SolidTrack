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
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends EntityRepository<Project>
 */
final class ProjectRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    /**
     * All rows by name, leaving out the archived ones unless asked for.
     *
     * @return list<Project>
     */
    public function listing(bool $includeArchived = false): array
    {
        $qb = $this->createQueryBuilder('p')
            ->orderBy('p.name', SortDirection::Ascending);

        if (! $includeArchived) {
            $qb->where("p.status = 'active'");
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * The rows a picker may offer: the active ones, plus any that are already chosen so an open entry
     * keeps showing what it is on.
     *
     * @param iterable<int, Project> $keep
     */
    public function pickerQueryBuilder(iterable $keep = []): QueryBuilder
    {
        $qb = $this->createQueryBuilder('p')
            ->orderBy('p.name', SortDirection::Ascending);

        $conditions = ["p.status = 'active'"];
        foreach ($keep as $index => $item) {
            $conditions[] = sprintf('p.id = :keep%d', $index);
            $qb->setParameter('keep' . $index, $item->getId(), UlidType::NAME);
        }

        return $qb->where($qb->expr()->orX(...$conditions));
    }
}
