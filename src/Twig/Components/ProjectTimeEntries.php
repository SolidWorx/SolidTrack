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
use App\Chart\BillableTimeline;
use App\Domain\Report\EntryRow;
use App\Domain\Report\ReportDimension;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Time\Period;
use App\Domain\Time\PeriodIntent;
use App\Domain\Time\PeriodResolver;
use App\Domain\Time\TimeContext;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\User;
use App\Report\FilterChoices;
use App\Report\ReportFilter;
use App\Repository\ProjectRepository;
use App\Repository\TimeEntryRepository;
use App\Security\RateVisibilityVoter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use LogicException;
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
        private readonly TimeContext $timeContext,
        private readonly PeriodResolver $periodResolver,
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

        if ($this->to === '') {
            $this->to = $this->timeContext->period(PeriodIntent::Today)->toDate();
        }

        if ($this->from === '') {
            $project = $this->resolveProject();
            $earliest = $project instanceof Project
                ? $this->timeEntryRepository->earliestEntryDateForProjectAndUser($this->currentUser(), $project)
                : null;
            $this->from = $earliest instanceof CarbonImmutable
                ? $this->timeContext->dayOf($earliest)->fromDate()
                : $this->timeContext->period(PeriodIntent::ThisMonth)->fromDate();
        }
    }

    /**
     * The timezone the dates and times are shown in, for the header.
     */
    #[ExposeInTemplate(name: 'timezone')]
    public function timezone(): string
    {
        return $this->period()
            ->timezoneName();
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
        $timeline = new BillableTimeline($this->period(), $this->periodResolver, $this->timeContext->personal()->weekStart);

        foreach ($this->reportQuery->totals($this->scope(), ReportDimension::StartedAt) as $row) {
            if ($row->startedAt instanceof CarbonImmutable) {
                $timeline->add($row->startedAt, $row->billable, $row->seconds);
            }
        }

        return $this->billableChartFactory->create($timeline->labels(), $timeline->billableHours(), $timeline->nonBillableHours());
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
            period: $this->period(),
            projectId: $this->projectId !== '' ? $this->projectId : null,
            tagIds: array_values(array_filter($this->tagIds, static fn (string $id): bool => $id !== '')),
            billable: $this->billable !== '' ? $this->billable : null,
        );
    }

    private function period(): Period
    {
        return $this->timeContext->range($this->from, $this->to, PeriodIntent::ThisMonth);
    }

    private function resolveProject(): ?Project
    {
        if ($this->projectId === '' || ! Ulid::isValid($this->projectId, Ulid::FORMAT_BASE_32)) {
            return null;
        }

        return $this->projectRepository->find(Ulid::fromString($this->projectId));
    }

    /**
     * Whether the person looking may see amounts on this project's time.
     */
    public function showAmounts(): bool
    {
        return $this->isGranted(RateVisibilityVoter::AMOUNT, $this->resolveProject());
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
