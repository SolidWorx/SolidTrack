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
use App\Domain\Archive\EntryLocks;
use App\Domain\Archive\NoLockedEntries;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\Task;
use App\Entity\User;
use App\Repository\ClientRepository;
use App\Repository\ProjectRepository;
use App\Repository\TagRepository;
use App\Repository\TaskRepository;
use App\Repository\TimeEntryRepository;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

/**
 * Clients, projects, tasks and tags go to the trash instead of being deleted, and come back from it.
 */
#[CoversClass(ArchiveService::class)]
#[CoversClass(ArchiveException::class)]
#[CoversClass(NoLockedEntries::class)]
final class SoftDeleteTest extends WorkspaceTestCase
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

    public function testASoftDeletedClientIsHiddenAndRestoredWithItsProjectsAndTasks(): void
    {
        $client = $this->createClientIn($this->workspace, 'Acme');
        $project = $this->createProjectIn($this->workspace, 'Website', $client);
        $task = $this->createTaskIn($this->workspace, $project);

        $this->service->deleteClient($client);
        $this->entityManager()->clear();

        self::assertNull($this->entityManager()->find(Client::class, $client->getId()), 'Hidden from find().');
        self::assertSame([], static::getContainer()->get(ClientRepository::class)->listing(includeArchived: true));
        self::assertSame([], static::getContainer()->get(ProjectRepository::class)->listing(includeArchived: true));
        self::assertNull($this->entityManager()->find(Task::class, $task->getId()));
        self::assertCount(1, static::getContainer()->get(ClientRepository::class)->trashed());

        $trashed = static::getContainer()->get(ClientRepository::class)->trashed()[0];
        $this->service->undeleteClient($trashed);
        $this->entityManager()->clear();

        self::assertNotNull($this->entityManager()->find(Client::class, $client->getId()));
        self::assertNotNull($this->entityManager()->find(Project::class, $project->getId()));
        self::assertNotNull($this->entityManager()->find(Task::class, $task->getId()));
    }

    public function testARestoredClientDoesNotBringBackAProjectDeletedEarlier(): void
    {
        $client = $this->createClientIn($this->workspace, 'Acme');
        $old = $this->createProjectIn($this->workspace, 'Old', $client);
        $this->createProjectIn($this->workspace, 'Current', $client);

        $this->service->deleteProject($old);
        $this->entityManager()->clear();

        // The project was deleted long before the client.
        $this->entityManager()->getConnection()->executeStatement('UPDATE projects SET deleted_at = ? WHERE name = ?', ['2020-01-01 00:00:00', 'Old']);

        $this->service->deleteClient($this->entityManager()->find(Client::class, $client->getId()) ?? self::fail('The client is gone.'));
        $this->entityManager()->clear();
        $trashed = static::getContainer()->get(ClientRepository::class)->trashed()[0];
        $this->service->undeleteClient($trashed);
        $this->entityManager()->clear();

        $names = array_map(static fn (Project $project): string => $project->getName(), static::getContainer()->get(ProjectRepository::class)->listing());
        self::assertSame(['Current'], $names);
    }

    public function testAProjectIsSoftDeletedWithItsTasksAndRestored(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website');
        $this->createTaskIn($this->workspace, $project, 'Design');
        $this->createTaskIn($this->workspace, $project, 'Build');

        $this->service->deleteProject($project);
        $this->entityManager()->clear();

        self::assertSame([], static::getContainer()->get(ProjectRepository::class)->listing(includeArchived: true));
        self::assertSame([], static::getContainer()->get(TaskRepository::class)->findAll());
        self::assertCount(2, static::getContainer()->get(TaskRepository::class)->trashed());

        $trashed = static::getContainer()->get(ProjectRepository::class)->trashed()[0];
        self::assertInstanceOf(Project::class, $trashed);
        self::assertTrue($trashed->isDeleted());
        $this->service->undeleteProject($trashed);
        $this->entityManager()->clear();

        self::assertCount(1, static::getContainer()->get(ProjectRepository::class)->findAll());
        self::assertCount(2, static::getContainer()->get(TaskRepository::class)->findAll());
    }

    public function testAProjectCannotBeRestoredWhileItsClientIsInTheTrash(): void
    {
        $client = $this->createClientIn($this->workspace, 'Acme');
        $project = $this->createProjectIn($this->workspace, 'Website', $client);
        $this->service->deleteProject($project);
        $this->service->deleteClient($client);
        $this->entityManager()->clear();

        $trashed = static::getContainer()->get(ProjectRepository::class)->trashed()[0];

        $this->expectException(ArchiveException::class);

        $this->service->undeleteProject($trashed);
    }

    public function testATaskIsSoftDeletedAndRestored(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website');
        $task = $this->createTaskIn($this->workspace, $project, 'Design');

        $this->service->deleteTask($task);
        $this->entityManager()->clear();

        self::assertNull($this->entityManager()->find(Task::class, $task->getId()));
        $trashed = static::getContainer()->get(TaskRepository::class)->trashed()[0];
        $this->service->undeleteTask($trashed);
        $this->entityManager()->clear();

        self::assertNotNull($this->entityManager()->find(Task::class, $task->getId()));
    }

    public function testATagIsSoftDeletedAndRestored(): void
    {
        $tag = $this->createTagIn($this->workspace, 'urgent');

        $this->service->deleteTag($tag);
        $this->entityManager()->clear();

        self::assertNull($this->entityManager()->find(Tag::class, $tag->getId()));
        self::assertSame([], static::getContainer()->get(TagRepository::class)->listing(includeArchived: true));
        $trashed = static::getContainer()->get(TagRepository::class)->trashed()[0];
        $this->service->undeleteTag($trashed);
        $this->entityManager()->clear();

        self::assertNotNull($this->entityManager()->find(Tag::class, $tag->getId()));
    }

    public function testASoftDeletedItemRemembersWhenItWasDeleted(): void
    {
        $tag = $this->createTagIn($this->workspace, 'urgent');

        $this->service->deleteTag($tag);

        self::assertTrue($tag->isDeleted());
        self::assertNotNull($tag->getDeletedAt());
    }

    public function testAProjectWithEntriesCannotBeSoftDeleted(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website');
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);

        try {
            $this->service->deleteProject($project);
            self::fail('A project with entries cannot be deleted.');
        } catch (ArchiveException) {
            // Expected.
        }

        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(Project::class, $project->getId()));
    }

    public function testAClientWhoseProjectHasEntriesCannotBeSoftDeleted(): void
    {
        $client = $this->createClientIn($this->workspace, 'Acme');
        $project = $this->createProjectIn($this->workspace, 'Website', $client);
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);

        try {
            $this->service->deleteClient($client);
            self::fail('A client with entries cannot be deleted.');
        } catch (ArchiveException) {
            // Expected.
        }

        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(Client::class, $client->getId()));
        self::assertNotNull($this->entityManager()->find(Project::class, $project->getId()));
    }

    public function testATaskWithEntriesCannotBeSoftDeleted(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website');
        $task = $this->createTaskIn($this->workspace, $project);
        $entry = $this->createCompletedEntryIn($this->workspace, $this->member, $project);
        $entry->setTask($task);
        $this->entityManager()->flush();

        $this->expectException(ArchiveException::class);

        $this->service->deleteTask($task);
    }

    public function testAnItemWithLockedEntriesCannotBeSoftDeleted(): void
    {
        $locked = new class() implements EntryLocks {
            public function hasLockedEntries(Client|Project|Task|Tag $item): bool
            {
                return true;
            }
        };
        $service = new ArchiveService(
            static::getContainer()->get(ClientRepository::class),
            static::getContainer()->get(ProjectRepository::class),
            static::getContainer()->get(TaskRepository::class),
            static::getContainer()->get(TagRepository::class),
            $locked,
            static::getContainer()->get(TimeEntryRepository::class),
            $this->entityManager(),
            static::getContainer()->get(ClockInterface::class),
        );
        $client = $this->createClientIn($this->workspace, 'Acme');
        $project = $this->createProjectIn($this->workspace, 'Website', $client);
        $task = $this->createTaskIn($this->workspace, $project);
        $tag = $this->createTagIn($this->workspace, 'urgent');

        foreach ([
            static fn () => $service->deleteClient($client),
            static fn () => $service->deleteProject($project),
            static fn () => $service->deleteTask($task),
            static fn () => $service->deleteTag($tag),
        ] as $delete) {
            try {
                $delete();
                self::fail('Locked or invoiced entries must block the delete.');
            } catch (ArchiveException $exception) {
                self::assertStringContainsString('locked or invoiced', $exception->getMessage());
            }
        }

        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(Project::class, $project->getId()));
    }

    public function testTheTrashOfOneWorkspaceIsNotVisibleFromAnother(): void
    {
        $client = $this->createClientIn($this->workspace, 'Acme');
        $this->service->deleteClient($client);
        $this->entityManager()->clear();

        $other = $this->createWorkspace('Other');
        $this->enterWorkspace($other);

        self::assertSame([], static::getContainer()->get(ClientRepository::class)->trashed());
        self::assertNull($this->entityManager()->find(Client::class, $client->getId()));
    }
}
