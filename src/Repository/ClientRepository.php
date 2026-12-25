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

use App\Entity\Client;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends EntityRepository<Client>
 */
final class ClientRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /**
     * All rows by name, leaving out the archived ones unless asked for.
     *
     * @return list<Client>
     */
    public function listing(bool $includeArchived = false): array
    {
        $qb = $this->createQueryBuilder('c')
            ->orderBy('c.name', SortDirection::Ascending);

        if (! $includeArchived) {
            $qb->where('c.archivedAt IS NULL');
        }

        return array_values($qb->getQuery()->getResult());
    }

    /**
     * The rows a picker may offer: the active ones, plus any that are already chosen so an open entry
     * keeps showing what it is on.
     *
     * @param iterable<int, Client> $keep
     */
    public function pickerQueryBuilder(iterable $keep = []): QueryBuilder
    {
        $qb = $this->createQueryBuilder('c')
            ->orderBy('c.name', SortDirection::Ascending);

        $conditions = ['c.archivedAt IS NULL'];
        foreach ($keep as $index => $item) {
            $conditions[] = sprintf('c.id = :keep%d', $index);
            $qb->setParameter('keep' . $index, $item->getId(), UlidType::NAME);
        }

        return $qb->where($qb->expr()->orX(...$conditions));
    }

    /**
     * The soft-deleted rows of the workspace in scope, newest first.
     *
     * @return list<Client>
     */
    public function trashed(): array
    {
        $result = $this->onlyTrashed('c')
            ->orderBy('c.deletedAt', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $this->onlyClients($result);
    }

    /**
     * @return list<Client>
     */
    private function onlyClients(mixed $rows): array
    {
        return is_array($rows) ? array_values(array_filter($rows, static fn (mixed $row): bool => $row instanceof Client)) : [];
    }
}
