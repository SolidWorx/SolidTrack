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

use App\Domain\Archive\ItemUsage;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\Task;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * @extends EntityRepository<TimeEntry>
 */
final class TimeEntryRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TimeEntry::class);
    }

    public function findActiveTrackersForUser(User $user): ?TimeEntry
    {
        return $this->createQueryBuilder('t')
            ->where('t.status = :status')
            ->andWhere('t.user = :user')
            ->setParameter('status', TimeEntryStatus::RUNNING)
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->orderBy('t.startedAt', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            // Doctrine's implicit default; naming it keeps the hydrated result typed.
            ->getOneOrNullResult(AbstractQuery::HYDRATE_OBJECT);
    }

    /**
     * Entries and tracked seconds per client, over the entries of its projects (running entries count as
     * entries but add no seconds). Pass a client to look at that one only.
     *
     * @return array<string, ItemUsage> keyed by client id
     */
    public function usageByClient(?Client $client = null): array
    {
        $qb = $this->usageQueryBuilder('c.id')
            ->join('t.project', 'p')
            ->join('p.client', 'c')
            ->groupBy('c.id');

        if ($client instanceof Client) {
            $qb->andWhere('c.id = :item')
                ->setParameter('item', $client->getId(), UlidType::NAME);
        }

        return $this->usageRows($qb);
    }

    /**
     * @return array<string, ItemUsage> keyed by project id
     */
    public function usageByProject(?Project $project = null): array
    {
        $qb = $this->usageQueryBuilder('p.id')
            ->join('t.project', 'p')
            ->groupBy('p.id');

        if ($project instanceof Project) {
            $qb->andWhere('p.id = :item')
                ->setParameter('item', $project->getId(), UlidType::NAME);
        }

        return $this->usageRows($qb);
    }

    /**
     * @return array<string, ItemUsage> keyed by task id
     */
    public function usageByTask(?Task $task = null): array
    {
        $qb = $this->usageQueryBuilder('k.id')
            ->join('t.task', 'k')
            ->groupBy('k.id');

        if ($task instanceof Task) {
            $qb->andWhere('k.id = :item')
                ->setParameter('item', $task->getId(), UlidType::NAME);
        }

        return $this->usageRows($qb);
    }

    /**
     * @return array<string, ItemUsage> keyed by tag id
     */
    public function usageByTag(?Tag $tag = null): array
    {
        $qb = $this->usageQueryBuilder('g.id')
            ->join('t.tags', 'g')
            ->groupBy('g.id');

        if ($tag instanceof Tag) {
            $qb->andWhere('g.id = :item')
                ->setParameter('item', $tag->getId(), UlidType::NAME);
        }

        return $this->usageRows($qb);
    }

    public function countCompletedForProjectAndUser(User $user, Project $project): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.status = :status')
            ->andWhere('t.user = :user')
            ->andWhere('t.project = :project')
            ->setParameter('status', TimeEntryStatus::COMPLETED)
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->setParameter('project', $project->getId(), UlidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function earliestEntryDateForProjectAndUser(User $user, Project $project): ?CarbonImmutable
    {
        $earliest = $this->createQueryBuilder('t')
            ->select('MIN(t.startedAt)')
            ->where('t.status = :status')
            ->andWhere('t.user = :user')
            ->andWhere('t.project = :project')
            ->setParameter('status', TimeEntryStatus::COMPLETED)
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->setParameter('project', $project->getId(), UlidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();

        return match (true) {
            $earliest instanceof DateTimeInterface => CarbonImmutable::instance($earliest),
            is_string($earliest) && $earliest !== '' => CarbonImmutable::parse($earliest, 'UTC'),
            default => null,
        };
    }

    /**
     * When the user's most recent completed entry started, or null when they have none.
     */
    public function lastEntryStartedAt(User $user): ?CarbonImmutable
    {
        $latest = $this->createQueryBuilder('t')
            ->select('MAX(t.startedAt)')
            ->where('t.status = :status')
            ->andWhere('t.user = :user')
            ->setParameter('status', TimeEntryStatus::COMPLETED)
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();

        return match (true) {
            $latest instanceof DateTimeInterface => CarbonImmutable::instance($latest),
            is_string($latest) && $latest !== '' => CarbonImmutable::parse($latest, 'UTC'),
            default => null,
        };
    }

    /**
     * @return iterable<TimeEntry>
     */
    public function findCompleteTrackersForUser(User $user, int $limit = 8): iterable
    {
        return $this->createQueryBuilder('t')
            ->where('t.status = :status')
            ->andWhere('t.user = :user')
            ->setParameter('status', TimeEntryStatus::COMPLETED)
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->orderBy('t.endedAt', SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    private function usageQueryBuilder(string $itemId): QueryBuilder
    {
        return $this->createQueryBuilder('t')
            ->select($itemId . ' AS item_id', 'COUNT(t.id) AS entries', 'COALESCE(SUM(t.durationSeconds), 0) AS seconds');
    }

    /**
     * @return array<string, ItemUsage>
     */
    private function usageRows(QueryBuilder $qb): array
    {
        /** @var list<array{item_id: Ulid, entries: int|string, seconds: int|string}> $rows */
        $rows = $qb->getQuery()
            ->getResult();

        $usage = [];
        foreach ($rows as $row) {
            $usage[(string) $row['item_id']] = new ItemUsage((int) $row['entries'], (int) $row['seconds']);
        }

        return $usage;
    }
}
