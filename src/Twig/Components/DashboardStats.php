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

use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Time\PeriodIntent;
use App\Domain\Time\TimeContext;
use App\Entity\User;
use Carbon\CarbonInterval;
use LogicException;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;

#[AsLiveComponent]
final class DashboardStats extends AbstractController
{
    use DefaultActionTrait;

    public function __construct(
        private readonly ReportQuery $reportQuery,
        private readonly TimeContext $timeContext,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{
     *     today_total: CarbonInterval,
     *     week_total: CarbonInterval,
     *     week_billable: CarbonInterval,
     *     week_non_billable: CarbonInterval,
     *     week_earnings: list<Money>,
     * }
     */
    #[ExposeInTemplate]
    #[LiveListener(eventName: 'timer-stopped')]
    #[LiveListener(eventName: 'entry-updated')]
    public function stats(): array
    {
        $user = $this->currentUser();
        $now = $this->clock->now();

        // Completed entries are summed in SQL; the running timer's time so far is added on top.
        $today = $this->reportQuery->livePeriodTotals(ReportScope::forPeriod($user, $this->timeContext->period(PeriodIntent::Today)), $now);
        $week = $this->reportQuery->livePeriodTotals(ReportScope::forPeriod($user, $this->timeContext->period(PeriodIntent::ThisWeek)), $now);

        return [
            'today_total' => $today->total(),
            'week_total' => $week->total(),
            'week_billable' => $week->billable(),
            'week_non_billable' => $week->nonBillable(),
            'week_earnings' => $week->amounts(),
        ];
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (! $user instanceof User) {
            throw new LogicException('DashboardStats requires an authenticated User.');
        }

        return $user;
    }
}
