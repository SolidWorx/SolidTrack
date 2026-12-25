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

namespace App\Tests\Entity;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\ProjectMember;
use App\Entity\Tag;
use App\Entity\Task;
use App\Repository\ProjectMemberRepository;
use App\Repository\TaskRepository;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tasks, project members and the soft-deletable items of one workspace are never reachable from
 * another, trashed or not.
 */
#[CoversClass(Task::class)]
#[CoversClass(ProjectMember::class)]
final class WorkHierarchyTenantIsolationTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    public function testTasksAndMembersStayInTheirWorkspace(): void
    {
        self::bootKernel();
        $one = $this->createWorkspace('One');
        $two = $this->createWorkspace('Two');
        $user = $this->createMember($one);
        $project = $this->createPrivateProjectIn($one, 'Secret');
        $task = $this->createTaskIn($one, $project, 'Design');
        $member = $this->addProjectMemberIn($one, $project, $user);
        $this->entityManager()->clear();

        $this->enterWorkspace($two);

        self::assertNull($this->entityManager()->find(Task::class, $task->getId()));
        self::assertNull($this->entityManager()->find(ProjectMember::class, $member->getId()));
        self::assertNull($this->entityManager()->find(Project::class, $project->getId()));
        self::assertSame([], static::getContainer()->get(TaskRepository::class)->findAll());
        self::assertSame([], static::getContainer()->get(ProjectMemberRepository::class)->findAll());
    }

    public function testTheTenantIsStampedOnEveryNewEntity(): void
    {
        self::bootKernel();
        $workspace = $this->createWorkspace('One');
        $user = $this->createMember($workspace);
        $project = $this->createProjectIn($workspace, 'Website');
        $task = $this->createTaskIn($workspace, $project);
        $member = $this->addProjectMemberIn($workspace, $project, $user);

        self::assertSame($workspace->getId()->toRfc4122(), $task->getTenant()?->getId()->toRfc4122());
        self::assertSame($workspace->getId()->toRfc4122(), $member->getTenant()?->getId()->toRfc4122());
    }

    public function testTrashedItemsOfAnotherWorkspaceCannotBeReachedEvenWithTheTrash(): void
    {
        self::bootKernel();
        $one = $this->createWorkspace('One');
        $two = $this->createWorkspace('Two');
        $this->enterWorkspace($one);
        $client = $this->createClientIn($one, 'Acme');
        $project = $this->createProjectIn($one, 'Website', $client);
        $task = $this->createTaskIn($one, $project);
        $tag = $this->createTagIn($one, 'urgent');
        foreach ([$task, $project, $client, $tag] as $item) {
            $this->entityManager()->remove($item);
        }

        $this->entityManager()->flush();
        $this->entityManager()->clear();

        $this->enterWorkspace($two);
        foreach ([Task::class, Project::class, Client::class, Tag::class] as $class) {
            $repository = $this->entityManager()->getRepository($class);
            self::assertSame([], $repository->withTrashed()->getQuery()->getResult(), $class);
        }
    }
}
