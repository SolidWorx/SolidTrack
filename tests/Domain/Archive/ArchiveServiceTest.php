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

namespace App\Tests\Domain\Archive;

use App\Domain\Archive\ArchiveException;
use App\Domain\Archive\ArchiveService;
use App\Domain\Archive\ItemUsage;
use App\Domain\Report\ReportDimension;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

#[CoversClass(ArchiveService::class)]
#[CoversClass(ItemUsage::class)]
#[CoversClass(ArchiveException::class)]
final class ArchiveServiceTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private Tenant $workspace;

    private User $member;

    private ArchiveService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workspace = $this->createWorkspace();
        $this->member = $this->createMember($this->workspace);
        $this->enterWorkspace($this->workspace);
        $this->service = static::getContainer()->get(ArchiveService::class);
    }

    public function testAProjectWithEntriesCannotBeDeleted(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website');
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);

        try {
            $this->service->deleteProject($project);
            self::fail('Deleting a project with entries must be refused.');
        } catch (ArchiveException) {
            // Expected.
        }

        $this->entityManager()
            ->clear();
        self::assertNotNull($this->entityManager()->find(Project::class, $project->getId()));
        self::assertSame(1, $this->service->usageForProject($project)->entries);
    }

    public function testAClientWhoseProjectHasEntriesCannotBeDeleted(): void
    {
        $client = $this->createClientIn($this->workspace, 'Acme');
        $busy = $this->createProjectIn($this->workspace, 'Busy', $client);
        $this->createProjectIn($this->workspace, 'Idle', $client);
        $this->createCompletedEntryIn($this->workspace, $this->member, $busy);

        $this->expectException(ArchiveException::class);

        $this->service->deleteClient($client);
    }

    public function testATagUsedOnAnEntryCannotBeDeleted(): void
    {
        $project = $this->createProjectIn($this->workspace);
        $entry = $this->createCompletedEntryIn($this->workspace, $this->member, $project);
        $tag = $this->createTagIn($this->workspace, 'billable-work');
        $entry->addTag($tag);
        $this->entityManager()
            ->flush();

        $this->expectException(ArchiveException::class);

        $this->service->deleteTag($tag);
    }

    public function testRunningEntriesAlsoBlockDeletion(): void
    {
        $project = $this->createProjectIn($this->workspace);
        $this->createRunningEntryIn($this->workspace, $this->member, $project);

        $usage = $this->service->usageForProject($project);

        self::assertSame(1, $usage->entries);
        self::assertSame(0, $usage->seconds);
        $this->expectException(ArchiveException::class);
        $this->service->deleteProject($project);
    }

    public function testUnusedItemsCanBeDeleted(): void
    {
        $client = $this->createClientIn($this->workspace, 'Acme');
        $this->createProjectIn($this->workspace, 'Idle', $client);
        $lonelyProject = $this->createProjectIn($this->workspace, 'Lonely', $this->createClientIn($this->workspace, 'Solo'));
        $tag = $this->createTagIn($this->workspace, 'unused');
        [$clientId, $projectId, $tagId] = [$client->getId(), $lonelyProject->getId(), $tag->getId()];

        $this->service->deleteClient($client);
        $this->service->deleteProject($lonelyProject);
        $this->service->deleteTag($tag);

        $em = $this->entityManager();
        $em->clear();
        self::assertNull($em->find(Client::class, $clientId));
        self::assertSame(0, $em->getRepository(Project::class)->count(['name' => 'Idle']));
        self::assertNull($em->find(Project::class, $projectId));
        self::assertNull($em->find(Tag::class, $tagId));
    }

    public function testUsageCountsEntriesAndSeconds(): void
    {
        $client = $this->createClientIn($this->workspace);
        $project = $this->createProjectIn($this->workspace, 'Website', $client);
        $other = $this->createProjectIn($this->workspace, 'Other', $client);
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);
        $this->createCompletedEntryIn($this->workspace, $this->member, $other);

        $projectUsage = $this->service->usageForProject($project);
        $clientUsage = $this->service->usageForClient($client);

        self::assertSame(2, $projectUsage->entries);
        self::assertSame(7200, $projectUsage->seconds);
        self::assertSame(2, $projectUsage->hours());
        self::assertSame(3, $clientUsage->entries);
        self::assertSame(10800, $clientUsage->seconds);
        self::assertFalse($this->service->usageForTag($this->createTagIn($this->workspace, 'none'))->isUsed());
    }

    public function testArchivingAClientArchivesItsProjects(): void
    {
        $client = $this->createClientIn($this->workspace);
        $first = $this->createProjectIn($this->workspace, 'First', $client);
        $second = $this->createProjectIn($this->workspace, 'Second', $client);
        $untouched = $this->createProjectIn($this->workspace, 'Untouched', $this->createClientIn($this->workspace, 'Other client'));

        $this->service->archiveClient($client);

        $em = $this->entityManager();
        $em->clear();
        self::assertTrue($em->find(Client::class, $client->getId())?->isArchived());
        self::assertSame(ProjectStatus::Archived, $em->find(Project::class, $first->getId())?->getStatus());
        self::assertSame(ProjectStatus::Archived, $em->find(Project::class, $second->getId())?->getStatus());
        self::assertSame(ProjectStatus::Active, $em->find(Project::class, $untouched->getId())?->getStatus());
    }

    public function testRestoringAClientRestoresItsProjects(): void
    {
        $client = $this->createClientIn($this->workspace);
        $project = $this->createProjectIn($this->workspace, 'First', $client);
        $this->service->archiveClient($client);

        $this->service->restoreClient($client);

        self::assertFalse($client->isArchived());
        self::assertFalse($project->isArchived());
    }

    public function testAProjectCanBeArchivedAndRestored(): void
    {
        $project = $this->createProjectIn($this->workspace);

        $this->service->archiveProject($project);
        self::assertTrue($project->isArchived());

        $this->service->restoreProject($project);
        self::assertFalse($project->isArchived());
    }

    public function testAProjectOfAnArchivedClientCannotBeRestoredOnItsOwn(): void
    {
        $client = $this->createClientIn($this->workspace);
        $project = $this->createProjectIn($this->workspace, 'First', $client);
        $this->service->archiveClient($client);

        $this->expectException(ArchiveException::class);

        $this->service->restoreProject($project);
    }

    public function testATagCanBeArchivedAndRestored(): void
    {
        $tag = $this->createTagIn($this->workspace, 'urgent');

        $this->service->archiveTag($tag);
        self::assertTrue($tag->isArchived());

        $this->service->restoreTag($tag);
        self::assertFalse($tag->isArchived());
    }

    public function testArchivedItemsAreRefusedForNewEntries(): void
    {
        $project = $this->createProjectIn($this->workspace);
        $tag = $this->createTagIn($this->workspace, 'old');
        $entry = (new TimeEntry())->setProject($project)
            ->addTag($tag);

        $this->service->assertCanTrack($entry);

        $this->service->archiveTag($tag);
        try {
            $this->service->assertCanTrack($entry);
            self::fail('An archived tag must be refused.');
        } catch (ArchiveException) {
            self::assertSame(['old'], $entry->archivedItemNames());
        }

        $this->service->restoreTag($tag);
        $this->service->archiveProject($project);
        self::assertSame(['Website'], $entry->archivedItemNames());
    }

    public function testArchivedTimeStaysInReports(): void
    {
        $client = $this->createClientIn($this->workspace);
        $project = $this->createProjectIn($this->workspace, 'Website', $client);
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);
        $this->service->archiveClient($client);

        $reports = static::getContainer()->get(ReportQuery::class);
        $scope = new ReportScope($this->member);

        self::assertSame(3600, $reports->periodTotals($scope)->totalSeconds);
        $rows = $reports->totals($scope, ReportDimension::Project);
        self::assertCount(1, $rows);
        self::assertSame('Website', $rows[0]->projectName);
    }

    public function testUsageStaysInsideTheWorkspace(): void
    {
        $project = $this->createProjectIn($this->workspace);
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);

        $other = $this->createWorkspace('Other');
        $this->enterWorkspace($other);

        self::assertSame([], $this->service->usageByProject());
    }
}
