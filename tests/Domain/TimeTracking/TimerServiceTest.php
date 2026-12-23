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

use App\Domain\Archive\ArchiveException;
use App\Domain\TimeTracking\TimerService;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Repository\TimeEntryRepository;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

#[CoversClass(TimerService::class)]
final class TimerServiceTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testStartingATimerWhenNothingRunsJustStartsIt(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $now = CarbonImmutable::parse('2026-05-10 09:00:00');

        $stopped = $this->inWorkspace($workspace, function () use ($member, $now): ?TimeEntry {
            $entry = new TimeEntry();
            $entry->setDescription('Fresh start');

            return $this->service()
                ->start($entry, $member, $now);
        });

        self::assertNotInstanceOf(TimeEntry::class, $stopped);

        $running = $this->running($workspace, $member);
        self::assertSame('Fresh start', $running->getDescription());
        self::assertSame(TimeEntrySource::Timer, $running->getSource());
        self::assertSame('2026-05-10 09:00:00', $running->getStartedAt()?->format('Y-m-d H:i:s'));
    }

    public function testATimerCannotStartOnAnArchivedProject(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $project = $this->createProjectIn($workspace);
        $project->archive();
        $this->entityManager()
            ->flush();

        $this->expectException(ArchiveException::class);

        $this->inWorkspace($workspace, fn (): ?TimeEntry => $this->service()
            ->start((new TimeEntry())->setProject($project), $member, CarbonImmutable::now()));
    }

    public function testATimerCannotStartWithAnArchivedTag(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $tag = $this->createTagIn($workspace, 'old-tag');
        $tag->archive(CarbonImmutable::now());
        $this->entityManager()
            ->flush();

        $this->expectException(ArchiveException::class);

        $this->inWorkspace($workspace, fn (): ?TimeEntry => $this->service()
            ->start((new TimeEntry())->addTag($tag), $member, CarbonImmutable::now()));
    }

    public function testStartingATimerStopsTheOneThatIsRunning(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $previous = $this->createRunningEntryIn($workspace, $member);
        $now = CarbonImmutable::now();

        $stopped = $this->inWorkspace($workspace, function () use ($member, $now): ?TimeEntry {
            $entry = new TimeEntry();
            $entry->setDescription('Next task');

            return $this->service()
                ->start($entry, $member, $now);
        });

        self::assertInstanceOf(TimeEntry::class, $stopped);
        self::assertSame($previous->getId()?->toRfc4122(), $stopped->getId()?->toRfc4122());
        self::assertSame(TimeEntryStatus::COMPLETED, $stopped->getStatus());
        self::assertSame($now->format('c'), $stopped->getEndedAt()?->format('c'));
        self::assertSame('Next task', $this->running($workspace, $member)->getDescription());
    }

    public function testAnotherMembersTimerIsLeftRunning(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $colleague = $this->createMember($workspace);
        $colleaguesTimer = $this->createRunningEntryIn($workspace, $colleague);

        $this->inWorkspace($workspace, fn (): ?TimeEntry => $this->service()->start(new TimeEntry(), $member, CarbonImmutable::now()));

        self::assertSame(
            $colleaguesTimer->getId()?->toRfc4122(),
            $this->running($workspace, $colleague)
                ->getId()?->toRfc4122(),
        );
    }

    private function service(): TimerService
    {
        $service = static::getContainer()->get(TimerService::class);
        \assert($service instanceof TimerService);

        return $service;
    }

    private function running(Tenant $workspace, User $member): TimeEntry
    {
        $this->entityManager()
            ->clear();
        $repository = $this->entityManager()
            ->getRepository(TimeEntry::class);
        \assert($repository instanceof TimeEntryRepository);

        $running = $this->inWorkspace($workspace, fn (): ?TimeEntry => $repository->findActiveTrackersForUser($member));
        self::assertInstanceOf(TimeEntry::class, $running);

        return $running;
    }
}
