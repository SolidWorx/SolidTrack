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

use App\Domain\TimeTracking\EntryOutcome;
use App\Domain\TimeTracking\EntryRejected;
use App\Domain\TimeTracking\EntryService;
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
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(EntryService::class)]
#[CoversClass(EntryOutcome::class)]
#[CoversClass(EntryRejected::class)]
final class EntryServiceTest extends TestCase
{
    use EntryFixtures;

    private bool $granted = true;

    #[Override]
    protected function setUp(): void
    {
        $this->setUpWorkspace();
    }

    public function testCreateSavesAFinishedManualEntryForTheOwner(): void
    {
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00', $this->activeMember());

        $outcome = $this->service()->create($entry, $this->member);

        self::assertSame($entry, $outcome->entry);
        self::assertSame($this->member, $entry->getUser());
        self::assertSame(TimeEntryStatus::COMPLETED, $entry->getStatus());
        self::assertSame(TimeEntrySource::Manual, $entry->getSource());
        self::assertSame([$entry], $this->store->all());
    }

    public function testABrokenRuleSavesNothing(): void
    {
        $entry = $this->entry('2026-06-09 10:00', '2026-06-09 10:00');

        try {
            $this->service()->create($entry, $this->member);
            self::fail('An entry that ends when it starts must be refused.');
        } catch (EntryRejected $rejected) {
            self::assertSame([Violation::ENDS_BEFORE_START], $rejected->result->codes());
            self::assertSame('The end time must be after the start time.', $rejected->getMessage());
        }

        self::assertSame([], $this->store->all());
    }

    public function testWarningsAreSavedAndReturned(): void
    {
        $this->settings->setPolicyOverlap(OverlapPolicy::Warn);
        $this->saved('2026-06-09 09:00', '2026-06-09 10:00');

        $outcome = $this->service()->create($this->entry('2026-06-09 09:30', '2026-06-09 10:30'), $this->member);

        self::assertSame([Violation::OVERLAP], array_map(static fn (Violation $violation): string => $violation->code, $outcome->warnings));
        self::assertCount(2, $this->store->all());
    }

    public function testUpdateChecksTheRulesAgain(): void
    {
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 10:00');
        $entry->setEndedAt(CarbonImmutable::parse('2026-06-10 10:00:01', 'UTC'));

        $this->expectException(EntryRejected::class);
        $this->service()->update($entry);
    }

    public function testDeleteRemovesTheEntry(): void
    {
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 10:00');

        $this->service()->delete($entry);

        self::assertSame([], $this->store->all());
    }

    public function testSomeoneWithoutPermissionChangesNothing(): void
    {
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 10:00');
        $this->granted = false;

        foreach ([
            function () use ($entry): void {
                $this->service()->update($entry);
            },
            function () use ($entry): void {
                $this->service()->delete($entry);
            },
            function () use ($entry): void {
                $this->service()->duplicate($entry);
            },
            function () use ($entry): void {
                $this->service()->split($entry, CarbonImmutable::parse('2026-06-09 09:30', 'UTC'));
            },
            function (): void {
                $this->service()->create($this->entry('2026-06-09 11:00', '2026-06-09 12:00'), $this->member);
            },
        ] as $change) {
            try {
                $change();
                self::fail('The change must be refused.');
            } catch (AccessDeniedException) {
            }
        }

        self::assertSame([$entry], $this->store->all());
        self::assertSame('2026-06-09 10:00', $entry->getEndedAt()?->format('Y-m-d H:i'));
    }

    public function testDuplicateStartsWhereTheOriginalEnds(): void
    {
        $original = $this->saved('2026-06-09 09:00', '2026-06-09 10:30');
        $original->setProject($this->project());
        $original->addTag($this->tag());
        $original->setBillable(true);

        $copy = $this->service()->duplicate($original)->entry;

        self::assertNotSame($original, $copy);
        self::assertSame('2026-06-09 10:30', $copy->getStartedAt()?->format('Y-m-d H:i'));
        self::assertSame('2026-06-09 12:00', $copy->getEndedAt()?->format('Y-m-d H:i'));
        self::assertSame(5400, $copy->getDurationSeconds());
        self::assertSame($original->getProject(), $copy->getProject());
        self::assertSame($original->getTags()->toArray(), $copy->getTags()->toArray());
        self::assertTrue($copy->isBillable());
        self::assertSame('Work', $copy->getDescription());
        self::assertCount(2, $this->store->all());
    }

    public function testDuplicateToAnotherStart(): void
    {
        $original = $this->saved('2026-06-09 09:00', '2026-06-09 10:00');

        $copy = $this->service()->duplicate($original, CarbonImmutable::parse('2026-06-10 08:00', 'UTC'))->entry;

        self::assertSame('2026-06-10 08:00 - 2026-06-10 09:00', $copy->getStartedAt()?->format('Y-m-d H:i') . ' - ' . $copy->getEndedAt()?->format('Y-m-d H:i'));
    }

    public function testARunningTimerCannotBeDuplicated(): void
    {
        $timer = new TimeEntry();
        $timer->setUser($this->member);
        $timer->reschedule(CarbonImmutable::parse('2026-06-10 11:00', 'UTC'), null);

        $this->expectException(EntryRejected::class);
        $this->service()->duplicate($timer);
    }

    public function testSplitCutsAnEntryInTwoAndBothHalvesKeepTheirFields(): void
    {
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 12:00');
        $project = $this->project();
        $tag = $this->tag();
        $entry->setProject($project);
        $entry->addTag($tag);
        $entry->setBillable(true);
        $entry->setSource(TimeEntrySource::Timer);
        $this->store->save($entry);

        $second = $this->service()->split($entry, CarbonImmutable::parse('2026-06-09 10:15', 'UTC'))->entry;

        self::assertSame('09:00-10:15', $entry->getStartedAt()?->format('H:i') . '-' . $entry->getEndedAt()?->format('H:i'));
        self::assertSame('10:15-12:00', $second->getStartedAt()?->format('H:i') . '-' . $second->getEndedAt()?->format('H:i'));
        self::assertSame(4500, $entry->getDurationSeconds());
        self::assertSame(6300, $second->getDurationSeconds());
        self::assertSame(3 * 3600, $entry->getDurationSeconds() + $second->getDurationSeconds());

        foreach ([$entry, $second] as $half) {
            self::assertSame($project, $half->getProject());
            self::assertSame([$tag], array_values($half->getTags()->toArray()));
            self::assertTrue($half->isBillable());
            self::assertSame('Work', $half->getDescription());
            self::assertSame($this->member, $half->getUser());
            self::assertSame(TimeEntrySource::Timer, $half->getSource());
            self::assertSame(TimeEntryStatus::COMPLETED, $half->getStatus());
        }

        self::assertCount(2, $this->store->all());
        self::assertSame(1, $this->store->transactions);
    }

    public function testSplitIsNotABlockedOverlapWithItself(): void
    {
        $this->settings->setPolicyOverlap(OverlapPolicy::Block);
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 12:00');

        $outcome = $this->service()->split($entry, CarbonImmutable::parse('2026-06-09 10:00', 'UTC'));

        self::assertSame([], $outcome->warnings);
    }

    public function testSplitMustCutInsideTheEntry(): void
    {
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 12:00');

        foreach (['2026-06-09 09:00', '2026-06-09 12:00', '2026-06-09 08:00', '2026-06-09 13:00'] as $at) {
            try {
                $this->service()->split($entry, CarbonImmutable::parse($at, 'UTC'));
                self::fail('A split at ' . $at . ' must be refused.');
            } catch (EntryRejected $rejected) {
                self::assertSame([Violation::SPLIT_OUTSIDE], $rejected->result->codes());
            }
        }

        self::assertCount(1, $this->store->all());
    }

    public function testARefusedSplitLeavesTheEntryAsItWas(): void
    {
        $this->settings->setPolicyMinSeconds(3600);
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 12:00');

        try {
            $this->service()->split($entry, CarbonImmutable::parse('2026-06-09 11:30', 'UTC'));
            self::fail('A part shorter than the minimum must be refused.');
        } catch (EntryRejected $rejected) {
            self::assertSame([Violation::TOO_SHORT], $rejected->result->codes());
        }

        self::assertSame('09:00-12:00', $entry->getStartedAt()?->format('H:i') . '-' . $entry->getEndedAt()?->format('H:i'));
        self::assertSame(3 * 3600, $entry->getDurationSeconds());
    }

    private function service(): EntryService
    {
        $authorization = self::createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')
            ->willReturnCallback(fn (): bool => $this->granted);

        return new EntryService($this->store, $this->policy(), $authorization);
    }
}
