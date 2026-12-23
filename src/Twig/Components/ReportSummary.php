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
use App\Domain\Report\GroupTotals;
use App\Domain\Report\ReportDimension;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Report\TotalsRow;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\User;
use App\Report\GroupBy;
use App\Report\ReportFilter;
use App\Repository\ClientRepository;
use App\Repository\ProjectRepository;
use App\Repository\TagRepository;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use LogicException;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\Chartjs\Model\Chart;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;

#[AsLiveComponent]
final class ReportSummary extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp(writable: true, url: true)]
    public string $from = '';

    #[LiveProp(writable: true, url: true)]
    public string $to = '';

    #[LiveProp(writable: true, url: true)]
    public string $projectId = '';

    #[LiveProp(writable: true, onUpdated: 'onClientChanged', url: true)]
    public string $clientId = '';

    /**
     * @var list<string>
     */
    #[LiveProp(writable: true, url: true)]
    public array $tagIds = [];

    #[LiveProp(writable: true, url: true)]
    public string $billable = '';

    #[LiveProp(writable: true, url: true)]
    public string $groupBy = 'project';

    public function __construct(
        private readonly ReportQuery $reportQuery,
        private readonly ProjectRepository $projectRepository,
        private readonly ClientRepository $clientRepository,
        private readonly TagRepository $tagRepository,
        private readonly ClockInterface $clock,
        private readonly BillableChartFactory $billableChartFactory,
    ) {
    }

    public function onClientChanged(): void
    {
        if ($this->projectId === '' || ! Ulid::isValid($this->projectId, Ulid::FORMAT_BASE_32)) {
            return;
        }

        $project = $this->projectRepository->find(Ulid::fromString($this->projectId));
        if ($project === null) {
            $this->projectId = '';
            return;
        }

        if ($this->clientId !== '' && $project->getClient()?->getId()?->toRfc4122() !== $this->clientId) {
            $this->projectId = '';
        }
    }

    public function mount(): void
    {
        if ($this->from === '' || $this->to === '') {
            $now = CarbonImmutable::instance($this->clock->now());
            if ($this->from === '') {
                $this->from = $now->startOfWeek()
                    ->format('Y-m-d');
            }

            if ($this->to === '') {
                $this->to = $now->endOfWeek()
                    ->format('Y-m-d');
            }
        }
    }

    /**
     * @return array{total: CarbonInterval, billable: CarbonInterval, nonBillable: CarbonInterval, amounts: array<string, float>, entries: int}
     */
    #[ExposeInTemplate(name: 'totals')]
    public function totals(): array
    {
        $totals = $this->reportQuery->periodTotals($this->scope());

        return [
            'total' => $totals->total(),
            'billable' => $totals->billable(),
            'nonBillable' => $totals->nonBillable(),
            'amounts' => $totals->amounts,
            'entries' => $totals->entries,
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
     * Totals per group (project, client, tag or day), each with a child line per description.
     *
     * Amounts are per currency. A tag group counts an entry once for each tag it carries, so grouped
     * by tag the groups can add up to more than the report total.
     *
     * @return list<array{label: string, color: ?string, sub: ?string, totalHours: float, billableHours: float, amounts: array<string, float>, tags: list<Tag>, children: list<array{label: string, totalHours: float, billableHours: float, amounts: array<string, float>, tags: list<Tag>}>}>
     */
    #[ExposeInTemplate(name: 'groups')]
    public function groups(): array
    {
        $groupBy = $this->groupByEnum();
        $scope = $this->scope();
        $groupDimension = match ($groupBy) {
            GroupBy::Project => ReportDimension::Project,
            GroupBy::Client => ReportDimension::Client,
            GroupBy::Day => ReportDimension::StartedAt,
            GroupBy::Tag => ReportDimension::Tag,
        };

        /** @var array<string, GroupTotals> $groups */
        $groups = [];

        foreach ($this->reportQuery->totals($scope, $groupDimension, ReportDimension::Description) as $row) {
            [$key, $label, $color, $sub] = $this->groupIdentity($groupBy, $row);

            $group = $groups[$key] ??= new GroupTotals($label, $color, $sub);
            $group->add($row);
            $group->child($this->childLabel($row))
                ->add($row);
        }

        // Which tags each group and line carries comes from a second query; its sums are not used.
        foreach ($this->reportQuery->totals($scope, $groupDimension, ReportDimension::Description, ReportDimension::Tag) as $row) {
            [$key] = $this->groupIdentity($groupBy, $row);
            $tag = $row->tagId instanceof Ulid ? $this->tagRepository->find($row->tagId) : null;
            if (! isset($groups[$key]) || ! $tag instanceof Tag) {
                continue;
            }

            $groups[$key]->tags[$tag->getId()?->toRfc4122() ?? $tag->getName()] = $tag;
            $groups[$key]->child($this->childLabel($row))->tags[$tag->getId()?->toRfc4122() ?? $tag->getName()] = $tag;
        }

        usort($groups, static fn (GroupTotals $a, GroupTotals $b): int => $b->seconds <=> $a->seconds);

        return array_map(static function (GroupTotals $group): array {
            $children = array_values($group->children);
            usort($children, static fn (GroupTotals $a, GroupTotals $b): int => $b->seconds <=> $a->seconds);

            return [
                'label' => $group->label,
                'color' => $group->color,
                'sub' => $group->sub,
                'totalHours' => $group->seconds / 3600,
                'billableHours' => $group->billableSeconds / 3600,
                'amounts' => $group->amounts,
                'tags' => array_values($group->tags),
                'children' => array_map(static fn (GroupTotals $child): array => [
                    'label' => $child->label,
                    'totalHours' => $child->seconds / 3600,
                    'billableHours' => $child->billableSeconds / 3600,
                    'amounts' => $child->amounts,
                    'tags' => array_values($child->tags),
                ], $children),
            ];
        }, $groups);
    }

    /**
     * @return array{projects: list<Project>, clients: list<Client>, tags: list<Tag>, groupByOptions: list<array{value: string, label: string}>}
     */
    #[ExposeInTemplate(name: 'filterOptions')]
    public function filterOptions(): array
    {
        $projectCriteria = [];
        if ($this->clientId !== '' && Ulid::isValid($this->clientId, Ulid::FORMAT_BASE_32)) {
            $client = $this->clientRepository->find(Ulid::fromString($this->clientId));
            if ($client !== null) {
                $projectCriteria['client'] = $client;
            }
        }

        return [
            'projects' => $this->projectRepository->findBy($projectCriteria, ['name' => 'ASC']),
            'clients' => $this->clientRepository->findBy([], ['name' => 'ASC']),
            'tags' => $this->tagRepository->findBy([], ['name' => 'ASC']),
            'groupByOptions' => array_map(
                static fn (GroupBy $g): array => ['value' => $g->value, 'label' => $g->label()],
                GroupBy::cases(),
            ),
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: ?string, 3: ?string} key, label, colour and sub-label
     */
    private function groupIdentity(GroupBy $groupBy, TotalsRow $row): array
    {
        return match ($groupBy) {
            GroupBy::Project => [
                $row->projectId?->toRfc4122() ?? '__none__',
                $row->projectName ?? '(No project)',
                $row->projectColor,
                $row->clientName,
            ],
            GroupBy::Client => [
                $row->clientId?->toRfc4122() ?? '__none__',
                $row->clientName ?? '(No client)',
                null,
                null,
            ],
            GroupBy::Day => [
                $row->startedAt?->format('Y-m-d') ?? '__none__',
                $row->startedAt?->format('D, M j Y') ?? '(Unknown)',
                null,
                null,
            ],
            GroupBy::Tag => [
                $row->tagId?->toRfc4122() ?? '__none__',
                $row->tagName ?? '(No tag)',
                $row->tagColor,
                null,
            ],
        };
    }

    private function childLabel(TotalsRow $row): string
    {
        return ($row->description === null || $row->description === '') ? '(no description)' : $row->description;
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
            clientId: $this->clientId !== '' ? $this->clientId : null,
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

    private function groupByEnum(): GroupBy
    {
        return GroupBy::tryFrom($this->groupBy) ?? GroupBy::Project;
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (! $user instanceof User) {
            throw new LogicException('ReportSummary requires an authenticated User.');
        }

        return $user;
    }
}
