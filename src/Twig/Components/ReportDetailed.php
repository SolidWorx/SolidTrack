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

use App\Domain\Report\EntryRow;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Time\Period;
use App\Domain\Time\PeriodIntent;
use App\Domain\Time\TimeContext;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\User;
use App\Report\FilterChoices;
use App\Report\ReportFilter;
use App\Repository\ProjectRepository;
use Carbon\CarbonInterval;
use LogicException;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;

#[AsLiveComponent]
final class ReportDetailed extends AbstractController
{
    use DefaultActionTrait;

    public const int PER_PAGE = 50;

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
    public bool $includeArchived = false;

    #[LiveProp(writable: true, url: true)]
    public int $page = 1;

    public function __construct(
        private readonly ReportQuery $reportQuery,
        private readonly ProjectRepository $projectRepository,
        private readonly FilterChoices $filterChoices,
        private readonly TimeContext $timeContext,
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

        $this->page = 1;
    }

    public function mount(): void
    {
        if ($this->from === '' || $this->to === '') {
            $week = $this->timeContext->period(PeriodIntent::ThisWeek);
            $this->from = $this->from !== '' ? $this->from : $week->fromDate();
            $this->to = $this->to !== '' ? $this->to : $week->toDate();
        }
    }

    /**
     * The timezone the report's dates and times are shown in, for the header.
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
     * @return array{total: CarbonInterval, billable: CarbonInterval, amounts: list<Money>, count: int, pages: int}
     */
    #[ExposeInTemplate(name: 'totals')]
    public function totals(): array
    {
        $totals = $this->reportQuery->periodTotals($this->scope());

        return [
            'total' => $totals->total(),
            'billable' => $totals->billable(),
            'amounts' => $totals->amounts(),
            'count' => $totals->entries,
            'pages' => max(1, (int) ceil($totals->entries / self::PER_PAGE)),
        ];
    }

    /**
     * @return array{projects: list<Project>, clients: list<Client>, tags: list<Tag>, groupByOptions: list<array{value: string, label: string}>}
     */
    #[ExposeInTemplate(name: 'filterOptions')]
    public function filterOptions(): array
    {
        return $this->filterChoices->choices($this->clientId, $this->projectId, $this->tagIds, $this->includeArchived) + [
            'groupByOptions' => [],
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
            clientId: $this->clientId !== '' ? $this->clientId : null,
            tagIds: array_values(array_filter($this->tagIds, static fn (string $id): bool => $id !== '')),
            billable: $this->billable !== '' ? $this->billable : null,
        );
    }

    private function period(): Period
    {
        return $this->timeContext->range($this->from, $this->to);
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (! $user instanceof User) {
            throw new LogicException('ReportDetailed requires an authenticated User.');
        }

        return $user;
    }
}
