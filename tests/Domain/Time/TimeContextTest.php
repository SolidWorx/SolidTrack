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

namespace App\Tests\Domain\Time;

use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Time\PeriodIntent;
use App\Domain\Time\TimeContext;
use App\Domain\Workspace\DoctrineWorkspaceTimeSettings;
use App\Domain\Workspace\WorkspaceSetup;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use Carbon\WeekDay;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

#[CoversClass(TimeContext::class)]
#[CoversClass(DoctrineWorkspaceTimeSettings::class)]
final class TimeContextTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private Tenant $workspace;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workspace = $this->createWorkspace();
    }

    public function testPersonalViewsUseTheUsersOwnTimezone(): void
    {
        $member = $this->memberIn('America/New_York');

        $settings = $this->context()
            ->personal($member);

        self::assertSame('America/New_York', $settings->timezone->getName());
        self::assertSame(WeekDay::Monday, $settings->weekStart);
    }

    public function testPersonalViewsFallBackToTheWorkspaceTimezone(): void
    {
        $member = $this->memberIn(null);

        self::assertSame('UTC', $this->context()->personal($member)->timezone->getName());
        self::assertSame('UTC', $this->context()->workspace()->timezone->getName());
        self::assertSame(WeekDay::Monday, $this->context()->workspace()->weekStart);
    }

    public function testAnUnreadableRangeFallsBackToTheGivenPeriod(): void
    {
        $context = $this->context();

        self::assertSame($context->period(PeriodIntent::ThisWeek)->intent, $context->range('', '')->intent);
        self::assertSame($context->period(PeriodIntent::ThisMonth)->intent, $context->range('2026-02-01', 'nope', PeriodIntent::ThisMonth)->intent);
        self::assertSame('custom:2026-02-01..2026-02-28', $context->range('2026-02-01', '2026-02-28')->intent);
    }

    public function testWeeksMoveOnTheLocalCalendar(): void
    {
        $context = $this->context();
        $thisWeek = $context->week();

        self::assertSame($thisWeek->start->format('c'), $context->week(-1)->end->format('c'));
        self::assertSame($thisWeek->end->format('c'), $context->week(1)->start->format('c'));
    }

    public function testTheWorkspaceTimezoneAndWeekStartComeFromItsSettings(): void
    {
        $settings = static::getContainer()->get(WorkspaceSetup::class)
            ->ensureSettings($this->workspace);
        $settings->setTimezone('Asia/Kolkata')
            ->setWeekStart(7);
        $this->workspace->setTimezone('Asia/Kolkata');
        $this->entityManager()
            ->flush();
        $this->enterWorkspace($this->workspace);

        $workspace = $this->context()
            ->workspace();
        self::assertSame('Asia/Kolkata', $workspace->timezone->getName());
        self::assertSame(WeekDay::Sunday, $workspace->weekStart);

        // Personal views follow the workspace week start too, and the timezone when the user has none.
        $personal = $this->context()
            ->personal($this->memberIn(null));
        self::assertSame('Asia/Kolkata', $personal->timezone->getName());
        self::assertSame(WeekDay::Sunday, $personal->weekStart);
    }

    /**
     * One stored instant, 23:30 on Sunday 11 January in New York (UTC-5), is Monday afternoon in
     * Auckland (UTC+13): it counts in the week of the 5th for the New York user and in the week of
     * the 12th for the Auckland user, with the totals cut in SQL at each user's midnight.
     */
    public function testALateSundayEntryCountsInTheWeekOfEachUsersOwnCalendar(): void
    {
        $newYorker = $this->memberIn('America/New_York');
        $aucklander = $this->memberIn('Pacific/Auckland');
        $startedAt = CarbonImmutable::parse('2026-01-12T04:30:00Z');
        $this->entryAt($newYorker, $startedAt);
        $this->entryAt($aucklander, $startedAt);

        $context = $this->context();
        $newYorkWeek = $context->weekOf($startedAt, $context->personal($newYorker));
        $aucklandWeek = $context->weekOf($startedAt, $context->personal($aucklander));

        self::assertSame('2026-01-05', $newYorkWeek->fromDate());
        self::assertSame('2026-01-12', $aucklandWeek->fromDate());

        $this->inWorkspace($this->workspace, function () use ($newYorker, $aucklander, $newYorkWeek, $aucklandWeek, $context): void {
            $reports = self::getContainer()->get(ReportQuery::class);
            \assert($reports instanceof ReportQuery);

            self::assertSame(1800, $reports->periodTotals(ReportScope::forPeriod($newYorker, $newYorkWeek))->totalSeconds);
            $nextNewYorkWeek = $context->weekOf($newYorkWeek->end, $context->personal($newYorker));
            self::assertSame(0, $reports->periodTotals(ReportScope::forPeriod($newYorker, $nextNewYorkWeek))->totalSeconds);

            self::assertSame(1800, $reports->periodTotals(ReportScope::forPeriod($aucklander, $aucklandWeek))->totalSeconds);
            $previousAucklandWeek = $context->weekOf($aucklandWeek->start->subSecond(), $context->personal($aucklander));
            self::assertSame(0, $reports->periodTotals(ReportScope::forPeriod($aucklander, $previousAucklandWeek))->totalSeconds);
        });
    }

    private function memberIn(?string $timezone): User
    {
        $member = $this->createMember($this->workspace);
        $member->setTimezone($timezone);
        $this->entityManager()
            ->flush();

        return $member;
    }

    private function entryAt(User $user, CarbonImmutable $startedAt): void
    {
        $this->inWorkspace($this->workspace, function () use ($user, $startedAt): void {
            $entry = new TimeEntry();
            $entry->setUser($user)
                ->reschedule($startedAt, $startedAt->addMinutes(30))
                ->setSource(TimeEntrySource::Manual);
            $this->entityManager()
                ->persist($entry);
            $this->entityManager()
                ->flush();
        });
    }

    private function context(): TimeContext
    {
        $context = self::getContainer()->get(TimeContext::class);
        \assert($context instanceof TimeContext);

        return $context;
    }
}
