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

namespace App\Domain\TimeTracking;

use App\Domain\Time\Period;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use App\Repository\TimeEntryRepository;
use DateTimeInterface;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function array_values;
use function is_string;

/**
 * Reads and writes entries through Doctrine, in the workspace in scope (the platform's tenant
 * filter narrows every query to it).
 */
final readonly class DoctrineTimeEntryStore implements TimeEntryStore
{
    public function __construct(
        private TimeEntryRepository $entries,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function running(User $user): ?TimeEntry
    {
        return $this->entries->findActiveTrackersForUser($user);
    }

    #[Override]
    public function overlapping(TimeEntry $entry, User $user, DateTimeInterface $start, DateTimeInterface $end, DateTimeInterface $now): array
    {
        $qb = $this->forUser($user, $entry)
            ->andWhere('t.startedAt < :end')
            ->andWhere('t.endedAt > :start OR (t.endedAt IS NULL AND t.status = :running AND :now > :start)')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setParameter('now', $now)
            ->setParameter('running', TimeEntryStatus::RUNNING)
            ->orderBy('t.startedAt');

        /** @var list<TimeEntry> $result */
        $result = $qb->getQuery()
            ->getResult();

        return $result;
    }

    #[Override]
    public function trackedSeconds(User $user, Period $period, TimeEntry $except): int
    {
        return (int) $this->forUser($user, $except)
            ->select('COALESCE(SUM(t.durationSeconds), 0)')
            ->andWhere('t.status = :completed')
            ->andWhere('t.startedAt >= :from')
            ->andWhere('t.startedAt < :to')
            ->setParameter('completed', TimeEntryStatus::COMPLETED)
            ->setParameter('from', $period->start)
            ->setParameter('to', $period->end)
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[Override]
    public function stored(TimeEntry $entry): ?EntrySnapshot
    {
        $unitOfWork = $this->entityManager->getUnitOfWork();
        if (! $entry->getId() instanceof Ulid || ! $unitOfWork->isInIdentityMap($entry)) {
            return null;
        }

        $original = $unitOfWork->getOriginalEntityData($entry);
        if ($original === []) {
            return null;
        }

        $storedTags = self::storedTags($entry->getTags());

        $project = $original['project'] ?? null;
        $description = $original['description'] ?? null;
        $startedAt = $original['startedAt'] ?? null;
        $endedAt = $original['endedAt'] ?? null;

        return new EntrySnapshot(
            $project instanceof Project ? $project : null,
            $storedTags,
            is_string($description) ? $description : null,
            $startedAt instanceof DateTimeInterface ? $startedAt : null,
            $endedAt instanceof DateTimeInterface ? $endedAt : null,
        );
    }

    #[Override]
    public function save(TimeEntry $entry): void
    {
        $this->entries->save($entry);
    }

    #[Override]
    public function remove(TimeEntry $entry): void
    {
        $this->entries->remove($entry);
    }

    #[Override]
    public function transactional(callable $callback): mixed
    {
        return $this->entityManager->wrapInTransaction($callback);
    }

    /**
     * The tags as they were loaded, before any change made since. A collection Doctrine loaded
     * keeps that snapshot; any other has not been saved with changes yet.
     *
     * @return list<Tag>
     */
    private static function storedTags(object $tags): array
    {
        if ($tags instanceof PersistentCollection) {
            /** @var list<Tag> $snapshot */
            $snapshot = array_values($tags->getSnapshot());

            return $snapshot;
        }

        if (! $tags instanceof Collection) {
            return [];
        }

        /** @var list<Tag> $current */
        $current = array_values($tags->toArray());

        return $current;
    }

    /**
     * The user's entries other than `$except`.
     */
    private function forUser(User $user, TimeEntry $except): QueryBuilder
    {
        $qb = $this->entries->createQueryBuilder('t')
            ->where('t.user = :user')
            ->setParameter('user', $user->getId(), UlidType::NAME);

        $id = $except->getId();
        if ($id instanceof Ulid) {
            $qb->andWhere('t.id <> :except')
                ->setParameter('except', $id, UlidType::NAME);
        }

        return $qb;
    }
}
