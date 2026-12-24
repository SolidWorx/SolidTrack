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

namespace App\Tests\Domain\TimeTracking;

use App\Domain\TimeTracking\EntryRejected;
use App\Domain\TimeTracking\TimeTracker;
use App\Domain\TimeTracking\Violation;
use App\Entity\TimeEntry;
use App\Enum\OverlapPolicy;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Tests\Domain\TimeTracking\Fake\EntryFixtures;
use Carbon\CarbonImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(TimeTracker::class)]
final class TimeTrackerTest extends TestCase
{
    use EntryFixtures;

    private bool $granted = true;

    #[Override]
    protected function setUp(): void
    {
        $this->setUpWorkspace();
    }

    public function testStartRunsTheDraftAsATimerFromNow(): void
    {
        $draft = (new TimeEntry())->setDescription('Fresh start');

        $outcome = $this->tracker()->start($this->member, $draft);

        self::assertSame($draft, $outcome->entry);
        self::assertNull($outcome->stopped);
        self::assertSame(TimeEntryStatus::RUNNING, $draft->getStatus());
        self::assertSame(TimeEntrySource::Timer, $draft->getSource());
        self::assertSame($this->member, $draft->getUser());
        self::assertSame('2026-06-10 12:00:00', $draft->getStartedAt()?->format('Y-m-d H:i:s'));
        self::assertNull($draft->getDurationSeconds());
        self::assertSame($draft, $this->tracker()->running($this->member));
    }

    public function testStartStopsTheRunningTimerFirst(): void
    {
        $previous = $this->runningSince('2026-06-10 10:00');

        $outcome = $this->tracker()->start($this->member, new TimeEntry());

        self::assertSame($previous, $outcome->stopped);
        self::assertSame(TimeEntryStatus::COMPLETED, $previous->getStatus());
        self::assertSame(7200, $previous->getDurationSeconds());
        self::assertSame($outcome->entry, $this->store->running($this->member));
        self::assertSame(1, $this->store->transactions);
    }

    public function testStartCanRefuseWhileATimerRuns(): void
    {
        $previous = $this->runningSince('2026-06-10 10:00');

        try {
            $this->tracker()->start($this->member, new TimeEntry(), stopRunning: false);
            self::fail('A second timer must be refused.');
        } catch (EntryRejected $rejected) {
            self::assertSame([Violation::TIMER_RUNNING], $rejected->result->codes());
        }

        self::assertSame(TimeEntryStatus::RUNNING, $previous->getStatus());
        self::assertCount(1, $this->store->all());
    }

    public function testATimerCannotStartOnAnArchivedProject(): void
    {
        $project = $this->project();
        $project->archive();

        $this->expectException(EntryRejected::class);
        $this->tracker()->start($this->member, (new TimeEntry())->setProject($project));
    }

    public function testStopFinishesTheRunningTimer(): void
    {
        $timer = $this->runningSince('2026-06-10 11:15');

        $outcome = $this->tracker()->stop($this->member);

        self::assertSame($timer, $outcome?->entry);
        self::assertSame(TimeEntryStatus::COMPLETED, $timer->getStatus());
        self::assertSame(2700, $timer->getDurationSeconds());
    }

    public function testStopAtAGivenTime(): void
    {
        $timer = $this->runningSince('2026-06-10 11:00');

        $this->tracker()->stop($this->member, CarbonImmutable::parse('2026-06-10 11:30', 'UTC'));

        self::assertSame(1800, $timer->getDurationSeconds());
    }

    public function testStopWithNothingRunningDoesNothing(): void
    {
        self::assertNull($this->tracker()->stop($this->member));
    }

    public function testATimerMayRunLongerThanADay(): void
    {
        $timer = $this->runningSince('2026-06-08 09:00');

        $this->tracker()->stop($this->member);

        self::assertSame(51 * 3600, $timer->getDurationSeconds());
    }

    public function testARefusedStopLeavesTheTimerRunning(): void
    {
        $this->settings->setPolicyRequireProject(true);
        $timer = $this->runningSince('2026-06-10 11:00');

        try {
            $this->tracker()->stop($this->member);
            self::fail('A timer without a project must not stop when projects are required.');
        } catch (EntryRejected $rejected) {
            self::assertSame([Violation::PROJECT_REQUIRED], $rejected->result->codes());
        }

        self::assertSame(TimeEntryStatus::RUNNING, $timer->getStatus());
        self::assertNull($timer->getEndedAt());
        self::assertSame('2026-06-10 11:00', $timer->getStartedAt()?->format('Y-m-d H:i'));
    }

    public function testStopReturnsOverlapWarnings(): void
    {
        $this->settings->setPolicyOverlap(OverlapPolicy::Warn);
        $this->saved('2026-06-10 11:30', '2026-06-10 11:45');
        $this->runningSince('2026-06-10 11:00');

        $outcome = $this->tracker()->stop($this->member);

        self::assertSame(Violation::OVERLAP, $outcome?->warnings[0]->code);
    }

    public function testContinueStartsANewTimerWithTheEntrysDetails(): void
    {
        $original = $this->saved('2026-06-09 09:00', '2026-06-09 10:00');
        $original->setProject($this->project());
        $original->addTag($this->tag());
        $original->setBillable(true);
        $original->setSource(TimeEntrySource::Manual);

        $timer = $this->tracker()->continue($original, $this->member)->entry;

        self::assertNotSame($original, $timer);
        self::assertSame(TimeEntryStatus::RUNNING, $timer->getStatus());
        self::assertSame(TimeEntrySource::Timer, $timer->getSource());
        self::assertSame($original->getProject(), $timer->getProject());
        self::assertSame($original->getTags()->toArray(), $timer->getTags()->toArray());
        self::assertTrue($timer->isBillable());
        self::assertSame('Work', $timer->getDescription());
        self::assertSame('2026-06-09 10:00', $original->getEndedAt()?->format('Y-m-d H:i'));
    }

    public function testDiscardThrowsTheTimerAway(): void
    {
        $timer = $this->runningSince('2026-06-10 11:00');

        $this->tracker()->discard($timer);

        self::assertSame([], $this->store->all());
    }

    public function testOnlyARunningTimerCanBeDiscarded(): void
    {
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 10:00');

        try {
            $this->tracker()->discard($entry);
            self::fail('A finished entry must not be discarded.');
        } catch (EntryRejected $rejected) {
            self::assertSame([Violation::NOT_RUNNING], $rejected->result->codes());
        }

        self::assertCount(1, $this->store->all());
    }

    public function testSomeoneWithoutPermissionChangesNoTimer(): void
    {
        $timer = $this->runningSince('2026-06-10 11:00');
        $this->granted = false;

        foreach ([
            function (): void {
                $this->tracker()->start($this->member, new TimeEntry());
            },
            function (): void {
                $this->tracker()->stop($this->member);
            },
            function () use ($timer): void {
                $this->tracker()->continue($timer, $this->member);
            },
            function () use ($timer): void {
                $this->tracker()->discard($timer);
            },
            function () use ($timer): void {
                $this->tracker()->update($timer);
            },
        ] as $change) {
            try {
                $change();
                self::fail('The change must be refused.');
            } catch (AccessDeniedException) {
            }
        }

        self::assertSame([$timer], $this->store->all());
        self::assertSame(TimeEntryStatus::RUNNING, $timer->getStatus());
    }

    private function runningSince(string $start): TimeEntry
    {
        $timer = new TimeEntry();
        $timer->setUser($this->member);
        $timer->reschedule(CarbonImmutable::parse($start, 'UTC'), null);
        $this->store->save($timer);

        return $timer;
    }

    private function tracker(): TimeTracker
    {
        $authorization = self::createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')
            ->willReturnCallback(fn (): bool => $this->granted);

        return new TimeTracker($this->store, $this->policy(), $authorization, new MockClock($this->context->now));
    }
}
