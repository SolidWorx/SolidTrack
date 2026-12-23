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
use App\Domain\Report\PeriodTotals;
use App\Domain\Report\ReportDimension;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Time\Period;
use App\Domain\Time\PeriodResolver;
use App\Domain\Time\TimeContext;
use App\Entity\TimeEntry;
use App\Entity\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use LogicException;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\UX\Chartjs\Model\Chart;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;

#[AsLiveComponent]
final class WeeklyChart extends AbstractController
{
    use DefaultActionTrait;

    /**
     * Offset in weeks from the current week. 0 = this week, -1 = last week, +1 = next week.
     */
    #[LiveProp(writable: true)]
    public int $weekOffset = 0;

    public function __construct(
        private readonly ReportQuery $reportQuery,
        private readonly TimeContext $timeContext,
        private readonly PeriodResolver $periodResolver,
        private readonly ClockInterface $clock,
        private readonly BillableChartFactory $billableChartFactory,
    ) {
    }

    #[LiveAction]
    public function previousWeek(): void
    {
        --$this->weekOffset;
    }

    #[LiveAction]
    public function nextWeek(): void
    {
        ++$this->weekOffset;
    }

    #[LiveAction]
    public function currentWeek(): void
    {
        $this->weekOffset = 0;
    }

    /**
     * @return array{billable: string, nonBillable: string}
     */
    #[ExposeInTemplate(name: 'legendColors')]
    public function legendColors(): array
    {
        return BillableChartFactory::legendColors();
    }

    #[ExposeInTemplate(name: 'rangeLabel')]
    public function rangeLabel(): string
    {
        $week = $this->week();
        $start = $week->localStart();
        $last = CarbonImmutable::createFromFormat('!Y-m-d', $week->toDate(), $week->timezone) ?? $start;

        if ($start->month === $last->month) {
            return $start->format('M j') . ' – ' . $last->format('j');
        }

        return $start->format('M j') . ' – ' . $last->format('M j');
    }

    /**
     * @return array{total: CarbonInterval, billable: CarbonInterval}
     */
    #[ExposeInTemplate(name: 'totals')]
    #[LiveListener(eventName: 'timer-stopped')]
    #[LiveListener(eventName: 'entry-updated')]
    public function totals(): array
    {
        $totals = $this->weekTotals();

        return [
            'total' => $totals->total(),
            'billable' => $totals->billable(),
        ];
    }

    #[ExposeInTemplate(name: 'chart')]
    public function chart(): Chart
    {
        $week = $this->week();
        $timeline = new BillableTimeline($week, $this->periodResolver, $this->timeContext->personal()->weekStart, 'D');

        foreach ($this->reportQuery->totals($this->scope(), ReportDimension::StartedAt) as $row) {
            if ($row->startedAt instanceof CarbonImmutable) {
                $timeline->add($row->startedAt, $row->billable, $row->seconds);
            }
        }

        // The running timer's time so far counts on the day it started.
        $now = $this->clock->now();
        $running = $this->reportQuery->runningEntryIn($this->scope(), $now);
        if ($running instanceof TimeEntry && $running->getStartedAt() instanceof CarbonImmutable) {
            $timeline->add($running->getStartedAt(), $running->isBillable(), $running->elapsedSeconds($now) ?? 0);
        }

        return $this->billableChartFactory->create($timeline->labels(), $timeline->billableHours(), $timeline->nonBillableHours());
    }

    private function weekTotals(): PeriodTotals
    {
        $scope = $this->scope();
        $now = $this->clock->now();

        // The running timer counts in whichever week it started.
        return $this->reportQuery->livePeriodTotals($scope, $now);
    }

    private function scope(): ReportScope
    {
        return ReportScope::forPeriod($this->currentUser(), $this->week());
    }

    private function week(): Period
    {
        return $this->timeContext->week($this->weekOffset);
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (! $user instanceof User) {
            throw new LogicException('WeeklyChart requires an authenticated User.');
        }

        return $user;
    }
}
