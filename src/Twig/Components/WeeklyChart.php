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
use App\Domain\Report\PeriodTotals;
use App\Domain\Report\ReportDimension;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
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
        [$start, $end] = $this->range();

        if ($start->month === $end->month) {
            return $start->format('M j') . ' – ' . $end->format('j');
        }

        return $start->format('M j') . ' – ' . $end->format('M j');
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
        [$start] = $this->range();

        $billableSeconds = array_fill(0, 7, 0);
        $nonBillableSeconds = array_fill(0, 7, 0);

        // Days are cut in PHP: a day starts at midnight in the app's time zone, which SQL cannot portably do.
        $points = [];
        foreach ($this->reportQuery->totals($this->scope(), ReportDimension::StartedAt) as $row) {
            if ($row->startedAt instanceof CarbonImmutable) {
                $points[] = [$row->startedAt, $row->billable, $row->seconds];
            }
        }

        $now = CarbonImmutable::instance($this->clock->now());
        $running = $this->reportQuery->runningEntryIn($this->scope(), $now);
        if ($running instanceof TimeEntry && $running->getStartedAt() instanceof CarbonImmutable) {
            $points[] = [$running->getStartedAt(), $running->isBillable(), $running->elapsedSeconds($now) ?? 0];
        }

        foreach ($points as [$startedAt, $billable, $seconds]) {
            $dayIndex = (int) $start->startOfDay()
                ->diffInDays($startedAt->startOfDay(), absolute: false);
            if ($dayIndex < 0 || $dayIndex > 6) {
                continue;
            }

            if ($billable) {
                $billableSeconds[$dayIndex] += $seconds;
            } else {
                $nonBillableSeconds[$dayIndex] += $seconds;
            }
        }

        $labels = [];
        $billable = [];
        $nonBillable = [];
        for ($i = 0; $i < 7; ++$i) {
            $labels[] = $start->copy()->addDays($i)->format('D');
            $billable[] = round($billableSeconds[$i] / 3600, 2);
            $nonBillable[] = round($nonBillableSeconds[$i] / 3600, 2);
        }

        return $this->billableChartFactory->create($labels, $billable, $nonBillable);
    }

    private function weekTotals(): PeriodTotals
    {
        $scope = $this->scope();
        $now = CarbonImmutable::instance($this->clock->now());

        // The running timer counts in whichever week it started.
        return $this->reportQuery->livePeriodTotals($scope, $now);
    }

    private function scope(): ReportScope
    {
        [$start, $end] = $this->range();

        return new ReportScope($this->currentUser(), $start, $end);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(): array
    {
        $base = CarbonImmutable::instance($this->clock->now())->addWeeks($this->weekOffset);

        return [$base->startOfWeek(), $base->endOfWeek()];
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
