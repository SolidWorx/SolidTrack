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

namespace App\Domain\Report;

use App\Domain\Rate\AmountCalculator;
use App\Domain\Rate\RateBucket;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use App\Repository\TimeEntryRepository;
use App\Stats\UsageSummary;
use App\Time\Duration;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use LogicException;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function array_map;
use function array_unique;
use function array_values;
use function explode;
use function implode;
use function in_array;
use function is_int;
use function is_string;
use function max;
use function preg_match;
use function sprintf;

/**
 * Every total in the app is computed here, in SQL, from the persisted duration of completed entries.
 *
 * Nothing loads entries to add them up in PHP. A totals query groups by the requested dimensions and
 * always by billable flag, rate and currency, so an amount is worked out per rate and currency
 * and never mixes currencies. Running entries have no duration, so SQL never counts them; callers that
 * show the current period add the running entry's elapsed time afterwards, in PHP.
 * @see \App\Tests\Domain\Report\ReportQueryTest
 */
final readonly class ReportQuery
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TimeEntryRepository $timeEntryRepository,
    ) {
    }

    /**
     * @return list<TotalsRow>
     */
    public function totals(ReportScope $scope, ReportDimension ...$dimensions): array
    {
        $dimensions = array_values(array_unique($dimensions, SORT_REGULAR));
        $qb = $this->scopedQuery($scope, $dimensions)
            ->select('SUM(t.durationSeconds) AS seconds', 'COUNT(t.id) AS entries', 'MAX(t.endedAt) AS last_ended_at')
            ->addSelect('t.billable AS billable', 'p.rateMinor AS rate_minor', 'c.currency AS currency')
            ->groupBy('t.billable')
            ->addGroupBy('p.rateMinor')
            ->addGroupBy('c.currency');

        $clientSelected = false;
        foreach ($dimensions as $dimension) {
            switch ($dimension) {
                case ReportDimension::Project:
                    $this->group($qb, 'p.id AS project_id', 'p.name AS project_name', 'p.color AS project_color');
                    if (! $clientSelected) {
                        $this->group($qb, 'c.id AS client_id', 'c.name AS client_name');
                        $clientSelected = true;
                    }

                    break;
                case ReportDimension::Client:
                    if (! $clientSelected) {
                        $this->group($qb, 'c.id AS client_id', 'c.name AS client_name');
                        $clientSelected = true;
                    }

                    break;
                case ReportDimension::Tag:
                    $this->group($qb, 'gt.id AS tag_id', 'gt.name AS tag_name', 'gt.color AS tag_color');
                    break;
                case ReportDimension::Description:
                    $this->group($qb, 't.description AS description');
                    break;
                case ReportDimension::StartedAt:
                    $this->group($qb, 't.startedAt AS started_at');
                    break;
            }
        }

        return array_map($this->toTotalsRow(...), $qb->getQuery()->getResult());
    }

    public function periodTotals(ReportScope $scope): PeriodTotals
    {
        return PeriodTotals::fromRows($this->totals($scope));
    }

    /**
     * Totals for a period that contains the present: the completed entries counted in SQL, plus the time
     * the user's running entry has been running so far, when that entry belongs to the scope.
     */
    public function livePeriodTotals(ReportScope $scope, DateTimeInterface $now): PeriodTotals
    {
        $totals = $this->periodTotals($scope);
        $running = $this->runningEntryIn($scope, $now);
        $elapsed = $running?->elapsedSeconds($now);

        if (! $running instanceof TimeEntry || $elapsed === null) {
            return $totals;
        }

        $project = $running->getProject();

        return $totals->plus($elapsed, $running->isBillable(), $project?->getRate());
    }

    /**
     * The user's running entry if it started inside the scope's period and matches its filters.
     */
    public function runningEntryIn(ReportScope $scope, DateTimeInterface $now): ?TimeEntry
    {
        $running = $this->timeEntryRepository->findActiveTrackersForUser($scope->user);
        $startedAt = $running?->getStartedAt();

        if (! $running instanceof TimeEntry || ! $startedAt instanceof CarbonImmutable || $running->elapsedSeconds($now) === null) {
            return null;
        }

        if (($scope->from instanceof DateTimeInterface && $startedAt < $scope->from)
            || ($scope->to instanceof DateTimeInterface && $startedAt >= $scope->to)
            || ($scope->billable !== null && $running->isBillable() !== $scope->billable)) {
            return null;
        }

        $project = $running->getProject();
        if (($scope->projectId instanceof Ulid && $project?->getId()?->equals($scope->projectId) !== true)
            || ($scope->clientId instanceof Ulid && $project?->getClient()?->getId()?->equals($scope->clientId) !== true)) {
            return null;
        }

        if ($scope->tagIds !== []) {
            $wanted = array_map(static fn (Ulid $id): string => $id->toRfc4122(), $scope->tagIds);
            foreach ($running->getTags() as $tag) {
                if (in_array($tag->getId()?->toRfc4122(), $wanted, strict: true)) {
                    return $running;
                }
            }

            return null;
        }

        return $running;
    }

    /**
     * One page of the scope's entries, newest first; every entry when no page is given.
     *
     * @return list<EntryRow>
     */
    public function entries(ReportScope $scope, ?int $page = null, int $perPage = 50): array
    {
        $qb = $this->scopedQuery($scope, [])
            ->select('t.id AS id', 't.startedAt AS started_at', 't.endedAt AS ended_at', 't.durationSeconds AS duration_seconds')
            ->addSelect('t.description AS description', 't.billable AS billable')
            ->addSelect('p.name AS project_name', 'p.color AS project_color', 'c.name AS client_name')
            ->orderBy('t.startedAt', SortDirection::Descending)
            ->addOrderBy('t.id', SortDirection::Descending);

        if ($page !== null) {
            $qb->setFirstResult((max(1, $page) - 1) * $perPage)
                ->setMaxResults($perPage);
        }

        $rows = array_map($this->toEntryRow(...), $qb->getQuery()->getResult());
        $tags = $this->tagsByEntry(array_map(static fn (EntryRow $row): Ulid => $row->id, $rows));

        return array_map(
            static fn (EntryRow $row): EntryRow => $row->withTags($tags[$row->id->toRfc4122()] ?? []),
            $rows,
        );
    }

    public function count(ReportScope $scope): int
    {
        return (int) $this->scopedQuery($scope, [])
            ->select('COUNT(t.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array<string, UsageSummary> Keyed by project id (RFC 4122).
     */
    public function usageByProject(User $user, ?DateTimeInterface $from, ?DateTimeInterface $to): array
    {
        return $this->summaries(
            $this->totals(new ReportScope($user, $from, $to), ReportDimension::Project),
            static fn (TotalsRow $row): ?string => $row->projectId?->toRfc4122(),
        );
    }

    /**
     * @return array<string, UsageSummary> Keyed by client id (RFC 4122).
     */
    public function usageByClient(User $user, ?DateTimeInterface $from, ?DateTimeInterface $to): array
    {
        return $this->summaries(
            $this->totals(new ReportScope($user, $from, $to), ReportDimension::Client),
            static fn (TotalsRow $row): ?string => $row->clientId?->toRfc4122(),
        );
    }

    /**
     * All-time (or ranged) usage summary for a single project, scoped to the given user.
     */
    public function usageForProject(User $user, Project $project, ?DateTimeInterface $from = null, ?DateTimeInterface $to = null): UsageSummary
    {
        $scope = new ReportScope($user, $from, $to, $project->getId());
        $summaries = $this->summaries($this->totals($scope), static fn (): string => 'project');

        return $summaries['project'] ?? UsageSummary::empty();
    }

    /**
     * @param list<TotalsRow>                 $rows
     * @param callable(TotalsRow): ?string    $keyOf
     *
     * @return array<string, UsageSummary>
     */
    private function summaries(array $rows, callable $keyOf): array
    {
        /** @var array<string, array{total: int, billable: int, buckets: list<RateBucket>, last: ?CarbonImmutable}> $acc */
        $acc = [];

        foreach ($rows as $row) {
            $key = $keyOf($row);
            if ($key === null) {
                continue;
            }

            $acc[$key] ??= ['total' => 0, 'billable' => 0, 'buckets' => [], 'last' => null];
            $acc[$key]['total'] += $row->seconds;

            if ($row->billable) {
                $acc[$key]['billable'] += $row->seconds;
                $bucket = $row->bucket();
                if ($bucket instanceof RateBucket) {
                    $acc[$key]['buckets'][] = $bucket;
                }
            }

            if ($row->lastEndedAt instanceof CarbonImmutable && (! $acc[$key]['last'] instanceof CarbonImmutable || $row->lastEndedAt->greaterThan($acc[$key]['last']))) {
                $acc[$key]['last'] = $row->lastEndedAt;
            }
        }

        $calculator = new AmountCalculator();

        return array_map(
            static fn (array $row): UsageSummary => new UsageSummary(
                Duration::fromSeconds($row['total']),
                Duration::fromSeconds($row['billable']),
                $calculator->amounts($row['buckets']),
                $row['last'],
            ),
            $acc,
        );
    }

    /**
     * @param list<ReportDimension> $dimensions
     */
    private function scopedQuery(ReportScope $scope, array $dimensions): QueryBuilder
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->from(TimeEntry::class, 't')
            ->leftJoin('t.project', 'p')
            ->leftJoin('p.client', 'c')
            ->where('t.status = :status')
            ->andWhere('t.user = :user')
            ->setParameter('status', TimeEntryStatus::COMPLETED)
            ->setParameter('user', $scope->user->getId(), UlidType::NAME);

        if ($scope->from instanceof DateTimeInterface) {
            $qb->andWhere('t.startedAt >= :from')
                ->setParameter('from', $scope->from);
        }

        if ($scope->to instanceof DateTimeInterface) {
            $qb->andWhere('t.startedAt < :to')
                ->setParameter('to', $scope->to);
        }

        if ($scope->projectId instanceof Ulid) {
            $qb->andWhere('t.project = :projectId')
                ->setParameter('projectId', $scope->projectId, UlidType::NAME);
        }

        if ($scope->clientId instanceof Ulid) {
            $qb->andWhere('p.client = :clientId')
                ->setParameter('clientId', $scope->clientId, UlidType::NAME);
        }

        if ($scope->billable !== null) {
            $qb->andWhere('t.billable = :billable')
                ->setParameter('billable', $scope->billable);
        }

        if ($scope->tagIds !== []) {
            $qb->andWhere(sprintf(
                't.id IN (SELECT ft.id FROM %s ft JOIN ft.tags fg WHERE fg.id IN (%s))',
                TimeEntry::class,
                $this->bindUlids($qb, 'filterTag', $scope->tagIds),
            ));
        }

        if (in_array(ReportDimension::Tag, $dimensions, strict: true)) {
            $qb->leftJoin('t.tags', 'gt');

            if ($scope->tagIds !== []) {
                $qb->andWhere(sprintf('gt.id IN (%s)', $this->bindUlids($qb, 'groupTag', $scope->tagIds)));
            }
        }

        return $qb;
    }

    /**
     * Binds each id as its own parameter, typed as a ULID, and returns the placeholders for an IN list.
     *
     * An array parameter cannot carry the ULID type, so the ids are not bound as one list: that would
     * send them as raw binary, which only the databases that store ULIDs as binary understand.
     *
     * @param list<Ulid> $ids
     */
    private function bindUlids(QueryBuilder $qb, string $prefix, array $ids): string
    {
        $placeholders = [];
        foreach (array_values($ids) as $i => $id) {
            $name = $prefix . $i;
            $qb->setParameter($name, $id, UlidType::NAME);
            $placeholders[] = ':' . $name;
        }

        return implode(', ', $placeholders);
    }

    private function group(QueryBuilder $qb, string ...$columns): void
    {
        foreach ($columns as $column) {
            $qb->addSelect($column)
                ->addGroupBy(explode(' AS ', $column)[0]);
        }
    }

    /**
     * @param list<Ulid> $entryIds
     *
     * @return array<string, list<Tag>> Keyed by entry id (RFC 4122).
     */
    private function tagsByEntry(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        $qb = $this->entityManager->createQueryBuilder()
            ->select('tag', 'te.id AS entry_id')
            ->from(Tag::class, 'tag')
            ->from(TimeEntry::class, 'te')
            ->where('tag MEMBER OF te.tags')
            ->orderBy('tag.name', SortDirection::Ascending);
        $qb->andWhere(sprintf('te.id IN (%s)', $this->bindUlids($qb, 'entry', $entryIds)));

        $tags = [];
        /** @var list<array{0: Tag, entry_id: Ulid}> $rows */
        $rows = $qb->getQuery()
            ->getResult();
        foreach ($rows as $row) {
            $tags[$row['entry_id']->toRfc4122()][] = $row[0];
        }

        return $tags;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toTotalsRow(array $row): TotalsRow
    {
        return new TotalsRow(
            billable: (bool) ($row['billable'] ?? false),
            rateMinor: self::number($row['rate_minor'] ?? null),
            currency: self::text($row['currency'] ?? null),
            seconds: self::number($row['seconds'] ?? null) ?? 0,
            entries: self::number($row['entries'] ?? null) ?? 0,
            lastEndedAt: self::time($row['last_ended_at'] ?? null),
            projectId: self::ulid($row['project_id'] ?? null),
            projectName: self::text($row['project_name'] ?? null),
            projectColor: self::text($row['project_color'] ?? null),
            clientId: self::ulid($row['client_id'] ?? null),
            clientName: self::text($row['client_name'] ?? null),
            tagId: self::ulid($row['tag_id'] ?? null),
            tagName: self::text($row['tag_name'] ?? null),
            tagColor: self::text($row['tag_color'] ?? null),
            description: self::text($row['description'] ?? null),
            startedAt: self::time($row['started_at'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toEntryRow(array $row): EntryRow
    {
        $seconds = self::number($row['duration_seconds'] ?? null);

        return new EntryRow(
            self::ulid($row['id'] ?? null) ?? throw new LogicException('A time entry row has no id.'),
            self::time($row['started_at'] ?? null),
            self::time($row['ended_at'] ?? null),
            $seconds === null ? null : Duration::fromSeconds($seconds),
            self::text($row['description'] ?? null),
            (bool) ($row['billable'] ?? false),
            self::text($row['project_name'] ?? null),
            self::text($row['project_color'] ?? null),
            self::text($row['client_name'] ?? null),
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function number(mixed $value): ?int
    {
        return is_int($value) ? $value : (is_string($value) && preg_match('/^-?\d+$/', $value) === 1 ? (int) $value : null);
    }

    private static function ulid(mixed $value): ?Ulid
    {
        return $value instanceof Ulid ? $value : null;
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        return match (true) {
            $value instanceof DateTimeInterface => CarbonImmutable::instance($value)->utc(),
            // Stored times are UTC; a bare string from the driver carries no zone of its own, or the offset of the session.
            is_string($value) && $value !== '' => CarbonImmutable::parse($value, 'UTC')->utc(),
            default => null,
        };
    }
}
