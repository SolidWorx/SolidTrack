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

namespace App\Twig\Components;

use App\Chart\BillableChartFactory;
use App\Domain\Report\EntryRow;
use App\Domain\Report\ReportDimension;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\User;
use App\Report\FilterChoices;
use App\Report\ReportFilter;
use App\Repository\ProjectRepository;
use App\Repository\TimeEntryRepository;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use LogicException;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\Chartjs\Model\Chart;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;
use Symfony\UX\TwigComponent\Attribute\PostMount;

#[AsLiveComponent]
final class ProjectTimeEntries extends AbstractController
{
    use DefaultActionTrait;

    public const int PER_PAGE = 50;

    #[LiveProp]
    public string $projectId = '';

    #[LiveProp(writable: true, url: true)]
    public string $from = '';

    #[LiveProp(writable: true, url: true)]
    public string $to = '';

    /**
     * @var list<string>
     */
    #[LiveProp(writable: true, url: true)]
    public array $tagIds = [];

    #[LiveProp(writable: true, url: true)]
    public string $billable = '';

    #[LiveProp(writable: true, url: true)]
    public bool $includeArchived = false;

    #[LiveProp(writable: true, url: true)]
    public int $page = 1;

    public function __construct(
        private readonly TimeEntryRepository $timeEntryRepository,
        private readonly ReportQuery $reportQuery,
        private readonly ProjectRepository $projectRepository,
        private readonly FilterChoices $filterChoices,
        private readonly ClockInterface $clock,
        private readonly BillableChartFactory $billableChartFactory,
    ) {
    }

    /**
     * A PostMount hook rather than mount(): the default range depends on
     * $projectId, and TwigComponent only writes the remaining props onto the
     * component *after* mount() has run — so mount() would always see an empty
     * project and fall back to the start of the month.
     */
    #[PostMount]
    public function defaultRange(): void
    {
        if ($this->from !== '' && $this->to !== '') {
            return;
        }

        $now = CarbonImmutable::instance($this->clock->now());

        if ($this->to === '') {
            $this->to = $now->format('Y-m-d');
        }

        if ($this->from === '') {
            $project = $this->resolveProject();
            $earliest = $project instanceof Project
                ? $this->timeEntryRepository->earliestEntryDateForProjectAndUser($this->currentUser(), $project)
                : null;
            $this->from = ($earliest ?? $now->startOfMonth())
                ->format('Y-m-d');
        }
    }

    #[LiveAction]
    public function previousPage(): void
    {
        $this->page = max(1, $this->page - 1);
    }

    #[LiveAction]
    public function nextPage(): void
    {
        ++$this->page;
    }

    /**
     * @return list<EntryRow>
     */
    #[ExposeInTemplate(name: 'entries')]
    public function entries(): array
    {
        return $this->reportQuery->entries($this->scope(), max(1, $this->page), self::PER_PAGE);
    }

    /**
     * @return array{total: CarbonInterval, billable: CarbonInterval, nonBillable: CarbonInterval, amounts: list<Money>, count: int, pages: int}
     */
    #[ExposeInTemplate(name: 'totals')]
    public function totals(): array
    {
        $totals = $this->reportQuery->periodTotals($this->scope());

        return [
            'total' => $totals->total(),
            'billable' => $totals->billable(),
            'nonBillable' => $totals->nonBillable(),
            'amounts' => $totals->amounts(),
            'count' => $totals->entries,
            'pages' => max(1, (int) ceil($totals->entries / self::PER_PAGE)),
        ];
    }

    #[ExposeInTemplate(name: 'chart')]
    public function chart(): Chart
    {
        [$start, $end] = $this->range();
        $days = max(1, (int) $start->startOfDay()->diffInDays($end->startOfDay()) + 1);
        $useWeekBuckets = $days > 62;

        /** @var array<string, array{billable: int, nonBillable: int, label: string}> $buckets */
        $buckets = [];
        $cursor = $start->startOfDay();
        while ($cursor->lessThanOrEqualTo($end)) {
            if ($useWeekBuckets) {
                $key = $cursor->startOfWeek()
                    ->format('Y-m-d');
                $label = $cursor->startOfWeek()
                    ->format('M j');
                $cursor = $cursor->addWeek();
            } else {
                $key = $cursor->format('Y-m-d');
                $label = $cursor->format('M j');
                $cursor = $cursor->addDay();
            }

            $buckets[$key] ??= ['billable' => 0, 'nonBillable' => 0, 'label' => $label];
        }

        // Days and weeks are cut in PHP, in the app's time zone, which SQL cannot portably do.
        foreach ($this->reportQuery->totals($this->scope(), ReportDimension::StartedAt) as $row) {
            if (! $row->startedAt instanceof CarbonImmutable) {
                continue;
            }

            $key = $useWeekBuckets
                ? $row->startedAt->startOfWeek()
                    ->format('Y-m-d')
                : $row->startedAt->format('Y-m-d');
            if (! isset($buckets[$key])) {
                continue;
            }

            $buckets[$key][$row->billable ? 'billable' : 'nonBillable'] += $row->seconds;
        }

        $labels = [];
        $billable = [];
        $nonBillable = [];
        foreach ($buckets as $bucket) {
            $labels[] = $bucket['label'];
            $billable[] = round($bucket['billable'] / 3600, 2);
            $nonBillable[] = round($bucket['nonBillable'] / 3600, 2);
        }

        return $this->billableChartFactory->create($labels, $billable, $nonBillable);
    }

    /**
     * @return array{tags: list<Tag>}
     */
    #[ExposeInTemplate(name: 'filterOptions')]
    public function filterOptions(): array
    {
        return [
            'tags' => $this->filterChoices->choices('', '', $this->tagIds, $this->includeArchived)['tags'],
        ];
    }

    private function scope(): ReportScope
    {
        return ReportScope::fromFilter($this->currentUser(), $this->filter());
    }

    private function filter(): ReportFilter
    {
        return ReportFilter::fromScalars(
            from: $this->from,
            to: $this->to,
            projectId: $this->projectId !== '' ? $this->projectId : null,
            tagIds: array_values(array_filter($this->tagIds, static fn (string $id): bool => $id !== '')),
            billable: $this->billable !== '' ? $this->billable : null,
        );
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(): array
    {
        return [
            CarbonImmutable::parse($this->from)->startOfDay(),
            CarbonImmutable::parse($this->to)->endOfDay(),
        ];
    }

    private function resolveProject(): ?Project
    {
        if ($this->projectId === '' || ! Ulid::isValid($this->projectId, Ulid::FORMAT_BASE_32)) {
            return null;
        }

        return $this->projectRepository->find(Ulid::fromString($this->projectId));
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (! $user instanceof User) {
            throw new LogicException('ProjectTimeEntries requires an authenticated User.');
        }

        return $user;
    }
}
