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

use App\Domain\Project\ProjectVisibilityFilter;
use App\Entity\Client;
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
    public function __construct(
        ManagerRegistry $registry,
        private readonly ProjectVisibilityFilter $visibility,
    ) {
        parent::__construct($registry, Project::class);
    }

    /**
     * All rows by name, leaving out the archived ones unless asked for. Trashed projects and the
     * private ones the person cannot see are never in the list.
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

        $this->visibility->restrict($qb, 'p');

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * The rows a picker may offer: the active ones the person can see, plus any that are already chosen so an open entry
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

        $qb->where($qb->expr()->orX(...$conditions));

        return $this->visibility->restrict($qb, 'p');
    }

    /**
     * The soft-deleted rows of the workspace in scope, newest first.
     *
     * @return list<Project>
     */
    public function trashed(): array
    {
        $result = $this->onlyTrashed('p')
            ->orderBy('p.deletedAt', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $this->onlyProjects($result);
    }

    /**
     * The projects of a client that are in the trash.
     *
     * @return list<Project>
     */
    public function trashedOfClient(Client $client): array
    {
        $result = $this->onlyTrashed('p')
            ->andWhere('p.client = :client')
            ->setParameter('client', $client->getId(), UlidType::NAME)
            ->getQuery()
            ->getResult();

        return $this->onlyProjects($result);
    }

    /**
     * @return list<Project>
     */
    private function onlyProjects(mixed $rows): array
    {
        return is_array($rows) ? array_values(array_filter($rows, static fn (mixed $row): bool => $row instanceof Project)) : [];
    }
}
