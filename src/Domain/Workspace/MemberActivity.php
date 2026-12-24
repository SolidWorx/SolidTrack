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

namespace App\Domain\Workspace;

use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Time\TimeContext;
use App\Entity\User;
use App\Repository\TimeEntryRepository;
use Carbon\CarbonImmutable;

/**
 * What the members page shows about a person's time: the hours they tracked this week in the
 * workspace's week, and the day of their last entry. The week is the workspace's, because the page
 * is a team view.
 */
final readonly class MemberActivity
{
    public function __construct(
        private ReportQuery $reports,
        private TimeContext $time,
        private TimeEntryRepository $entries,
    ) {
    }

    /**
     * Whole seconds tracked in the current week, running entries not counted.
     */
    public function secondsThisWeek(User $user): int
    {
        return $this->reports->periodTotals(ReportScope::forPeriod($user, $this->time->week()))->totalSeconds;
    }

    public function lastEntryAt(User $user): ?CarbonImmutable
    {
        return $this->entries->lastEntryStartedAt($user);
    }
}
