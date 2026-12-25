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
use App\Entity\Project;
use App\Entity\Task;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function sprintf;

/**
 * @extends EntityRepository<Task>
 */
final class TaskRepository extends EntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ProjectVisibilityFilter $visibility,
    ) {
        parent::__construct($registry, Task::class);
    }

    /**
     * The tasks of a project in their order, leaving out the archived ones unless asked for. Trashed
     * tasks are never in the list. A private project the person cannot see has no tasks to them.
     *
     * @return list<Task>
     */
    public function listing(Project $project, bool $includeArchived = false): array
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.project', 'p')
            ->where('t.project = :project')
            ->setParameter('project', $project->getId(), UlidType::NAME)
            ->orderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.name', SortDirection::Ascending);

        if (! $includeArchived) {
            $qb->andWhere('t.archivedAt IS NULL');
        }

        $this->visibility->restrict($qb, 'p');

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * The tasks a picker may offer: the active tasks of active projects the person can see, plus any
     * that are already chosen so an open entry keeps showing what it is on.
     *
     * @param iterable<int, Task> $keep
     */
    public function pickerQueryBuilder(?Project $project = null, iterable $keep = []): QueryBuilder
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.project', 'p')
            ->orderBy('p.name', SortDirection::Ascending)
            ->addOrderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.name', SortDirection::Ascending);

        $conditions = ["(t.archivedAt IS NULL AND p.status = 'active')"];
        foreach ($keep as $index => $item) {
            $conditions[] = sprintf('t.id = :keep%d', $index);
            $qb->setParameter('keep' . $index, $item->getId(), UlidType::NAME);
        }

        $qb->where($qb->expr()->orX(...$conditions));
        if ($project instanceof Project) {
            $qb->andWhere('t.project = :project')
                ->setParameter('project', $project->getId(), UlidType::NAME);
        }

        return $this->visibility->restrict($qb, 'p');
    }

    /**
     * The highest position on the project, or -1 when it has no tasks.
     */
    public function lastPosition(Project $project): int
    {
        $max = $this->createQueryBuilder('t')
            ->select('MAX(t.position)')
            ->where('t.project = :project')
            ->setParameter('project', $project->getId(), UlidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();

        return $max === null ? -1 : (int) $max;
    }

    /**
     * The soft-deleted rows of the workspace in scope, newest first.
     *
     * @return list<Task>
     */
    public function trashed(): array
    {
        $result = $this->onlyTrashed('t')
            ->orderBy('t.deletedAt', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $this->onlyTasks($result);
    }

    /**
     * The tasks of a project that are in the trash.
     *
     * @return list<Task>
     */
    public function trashedOfProject(Project $project): array
    {
        $result = $this->onlyTrashed('t')
            ->andWhere('t.project = :project')
            ->setParameter('project', $project->getId(), UlidType::NAME)
            ->getQuery()
            ->getResult();

        return $this->onlyTasks($result);
    }

    /**
     * @return list<Task>
     */
    private function onlyTasks(mixed $rows): array
    {
        return is_array($rows) ? array_values(array_filter($rows, static fn (mixed $row): bool => $row instanceof Task)) : [];
    }
}
