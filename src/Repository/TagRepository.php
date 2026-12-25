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

use App\Entity\Tag;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends EntityRepository<Tag>
 */
final class TagRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tag::class);
    }

    /**
     * All rows by name, leaving out the archived ones unless asked for.
     *
     * @return list<Tag>
     */
    public function listing(bool $includeArchived = false): array
    {
        $qb = $this->createQueryBuilder('g')
            ->orderBy('g.name', SortDirection::Ascending);

        if (! $includeArchived) {
            $qb->where('g.archivedAt IS NULL');
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * The rows a picker may offer: the active ones, plus any that are already chosen so an open entry
     * keeps showing what it is on.
     *
     * @param iterable<int, Tag> $keep
     */
    public function pickerQueryBuilder(iterable $keep = []): QueryBuilder
    {
        $qb = $this->createQueryBuilder('g')
            ->orderBy('g.name', SortDirection::Ascending);

        $conditions = ['g.archivedAt IS NULL'];
        foreach ($keep as $index => $item) {
            $conditions[] = sprintf('g.id = :keep%d', $index);
            $qb->setParameter('keep' . $index, $item->getId(), UlidType::NAME);
        }

        return $qb->where($qb->expr()->orX(...$conditions));
    }

    /**
     * The soft-deleted rows of the workspace in scope, newest first.
     *
     * @return list<Tag>
     */
    public function trashed(): array
    {
        $result = $this->onlyTrashed('g')
            ->orderBy('g.deletedAt', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $this->onlyTags($result);
    }

    /**
     * @return list<Tag>
     */
    private function onlyTags(mixed $rows): array
    {
        return is_array($rows) ? array_values(array_filter($rows, static fn (mixed $row): bool => $row instanceof Tag)) : [];
    }
}
