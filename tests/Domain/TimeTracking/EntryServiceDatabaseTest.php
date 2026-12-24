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

use App\Domain\TimeTracking\DoctrineTimeEntryStore;
use App\Domain\TimeTracking\EntryPolicy;
use App\Domain\TimeTracking\EntryService;
use App\Domain\TimeTracking\TimeEntryStore;
use App\Domain\TimeTracking\WorkspaceEntryPolicyContext;
use App\Entity\TimeEntry;
use App\Entity\WorkspaceSettings;
use App\Enum\OverlapPolicy;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The entry services against the database: overlaps and daily totals come from SQL, and what is
 * changed in memory but not saved yet is judged by its new times.
 */
#[CoversClass(EntryService::class)]
#[CoversClass(DoctrineTimeEntryStore::class)]
#[CoversClass(WorkspaceEntryPolicyContext::class)]
final class EntryServiceDatabaseTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testSplitIsNotAnOverlapWithItsOwnFirstPart(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $entry = $this->createCompletedEntryIn($workspace, $member, $this->createProjectIn($workspace));

        $second = $this->inWorkspace($workspace, function () use ($entry): TimeEntry {
            $this->settings()
                ->setPolicyOverlap(OverlapPolicy::Block);

            $start = $entry->getStartedAt();
            self::assertInstanceOf(CarbonImmutable::class, $start);

            return $this->service()
                ->split($entry, $start->addMinutes(20))->entry;
        });

        self::assertSame(1200, $entry->getDurationSeconds());
        self::assertSame(2400, $second->getDurationSeconds());
        self::assertSame($entry->getEndedAt()?->getTimestamp(), $second->getStartedAt()?->getTimestamp());
    }

    public function testOverlapsAreFoundInTheDatabaseOnlyForTheSameMember(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $colleague = $this->createMember($workspace);
        $project = $this->createProjectIn($workspace);
        $existing = $this->createCompletedEntryIn($workspace, $member, $project);

        $warnings = $this->inWorkspace($workspace, function () use ($existing, $member, $colleague): array {
            $this->settings()
                ->setPolicyOverlap(OverlapPolicy::Warn);

            $start = $existing->getStartedAt();
            self::assertInstanceOf(CarbonImmutable::class, $start);

            $mine = (new TimeEntry())->reschedule($start->addMinutes(30), $start->addMinutes(90));
            $theirs = (new TimeEntry())->reschedule($start->addMinutes(30), $start->addMinutes(90));
            $touching = (new TimeEntry())->reschedule($start->subHour(), $start);

            return [
                $this->service()->create($mine, $member)->warnings,
                $this->service()->create($theirs, $colleague)->warnings,
                $this->service()->create($touching, $member)->warnings,
            ];
        });

        self::assertSame('This entry overlaps "Finished work".', $warnings[0][0]->text());
        self::assertSame([], $warnings[1]);
        self::assertSame([], $warnings[2]);
    }

    private function settings(): WorkspaceSettings
    {
        $settings = $this->entityManager()
            ->getRepository(WorkspaceSettings::class)
            ->findOneBy([]);
        self::assertInstanceOf(WorkspaceSettings::class, $settings);

        return $settings;
    }

    private function service(): EntryService
    {
        $container = static::getContainer();
        $store = $container->get(TimeEntryStore::class);
        $policy = $container->get(EntryPolicy::class);
        \assert($store instanceof TimeEntryStore && $policy instanceof EntryPolicy);

        $authorization = self::createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')
            ->willReturn(true);

        return new EntryService($store, $policy, $authorization);
    }
}
