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
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Doctrine\ORM\AbstractQuery;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;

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
            ->orderBy('t.startedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            // Doctrine's implicit default; naming it keeps the hydrated result typed.
            ->getOneOrNullResult(AbstractQuery::HYDRATE_OBJECT);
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
            is_string($earliest) && $earliest !== '' => CarbonImmutable::parse($earliest),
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
            ->orderBy('t.endedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
