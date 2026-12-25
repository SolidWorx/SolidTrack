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
use App\Entity\Task;
use App\Entity\TimeEntry;
use App\Enum\ProjectRole;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The rules of clients, projects, tasks and project members: what is unique, and which task belongs
 * to which entry.
 */
#[CoversClass(Client::class)]
#[CoversClass(Project::class)]
#[CoversClass(Task::class)]
#[CoversClass(ProjectMember::class)]
#[CoversClass(TimeEntry::class)]
final class WorkHierarchyConstraintsTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testATaskFromAnotherProjectIsRefusedOnATimeEntry(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $member = $this->createMember($workspace);
        $acme = $this->createClientIn($workspace, 'Acme');
        $website = $this->createProjectIn($workspace, 'Website', $acme);
        $other = $this->createProjectIn($workspace, 'Other', $acme);
        $task = $this->createTaskIn($workspace, $other, 'Design');
        $entry = $this->createCompletedEntryIn($workspace, $member, $website);

        $entry->setTask($task);
        $violations = $this->validator()->validate($entry);

        self::assertCount(1, $violations);
        $violation = $violations->get(0);
        self::assertSame('task', $violation->getPropertyPath());
        self::assertSame('This task does not belong to the chosen project.', $violation->getMessage());
    }

    public function testATaskOfTheEntrysProjectIsAccepted(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $member = $this->createMember($workspace);
        $website = $this->createProjectIn($workspace, 'Website');
        $task = $this->createTaskIn($workspace, $website, 'Design');
        $entry = $this->createCompletedEntryIn($workspace, $member, $website);

        $entry->setTask($task);

        self::assertCount(0, $this->validator()->validate($entry));
        $this->entityManager()->flush();
        self::assertSame($task, $entry->getTask());
    }

    public function testATaskNeedsAProjectOnTheEntry(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $member = $this->createMember($workspace);
        $task = $this->createTaskIn($workspace, $this->createProjectIn($workspace, 'Website'));
        $entry = $this->createRunningEntryIn($workspace, $member);

        $entry->setTask($task);

        self::assertCount(1, $this->validator()->validate($entry));
    }

    public function testATaskNameIsUniqueOnAProjectButNotAcrossProjects(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $acme = $this->createClientIn($workspace, 'Acme');
        $website = $this->createProjectIn($workspace, 'Website', $acme);
        $app = $this->createProjectIn($workspace, 'App', $acme);
        $this->createTaskIn($workspace, $website, 'Design');

        $duplicate = (new Task())->setName('Design')->setProject($website);
        $elsewhere = (new Task())->setName('Design')->setProject($app);

        self::assertCount(1, $this->validator()->validate($duplicate));
        self::assertCount(0, $this->validator()->validate($elsewhere));
    }

    public function testTheDatabaseRefusesADuplicateTaskName(): void
    {
        $workspace = $this->createWorkspace();
        $website = $this->createProjectIn($workspace, 'Website');
        $this->createTaskIn($workspace, $website, 'Design');

        $this->expectException(UniqueConstraintViolationException::class);

        $this->createTaskIn($workspace, $website, 'Design');
    }

    public function testAClientCodeIsUniquePerWorkspaceWhenSet(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $first = $this->createClientIn($workspace, 'First');
        $first->setCode('ACME');
        $this->entityManager()->flush();

        $second = (new Client())->setName('Second')->setCode('ACME');
        $third = (new Client())->setName('Third');
        $fourth = (new Client())->setName('Fourth');

        self::assertCount(1, $this->validator()->validate($second));
        self::assertCount(0, $this->validator()->validate($third), 'A client without a code is always fine.');

        $this->entityManager()->persist($third);
        $this->entityManager()->persist($fourth);
        $this->entityManager()->flush();
        self::assertNull($fourth->getCode(), 'Two clients may both have no code.');
    }

    public function testTheSameClientCodeIsFineInAnotherWorkspace(): void
    {
        $workspace = $this->createWorkspace('One');
        $other = $this->createWorkspace('Two');
        $this->createClientIn($workspace, 'First')->setCode('ACME');
        $this->entityManager()->flush();

        $client = $this->createClientIn($other, 'Second');
        $client->setCode('ACME');
        $this->entityManager()->flush();

        self::assertSame('ACME', $client->getCode());
    }

    public function testAProjectCodeIsUniquePerWorkspaceWhenSet(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $acme = $this->createClientIn($workspace, 'Acme');
        $this->createProjectIn($workspace, 'First', $acme)->setCode('WEB');
        $this->entityManager()->flush();

        $second = $this->createProjectIn($workspace, 'Second', $acme);
        $second->setCode('WEB');

        self::assertCount(1, $this->validator()->validate($second));

        $second->setCode(null);
        self::assertCount(0, $this->validator()->validate($second));
    }

    public function testAProjectNameIsUniquePerClient(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $acme = $this->createClientIn($workspace, 'Acme');
        $globex = $this->createClientIn($workspace, 'Globex');
        $this->createProjectIn($workspace, 'Website', $acme);

        self::assertCount(1, $this->validator()->validate((new Project())->setName('Website')->setClient($acme)));
        self::assertCount(0, $this->validator()->validate((new Project())->setName('Website')->setClient($globex)));
    }

    public function testAnInternalProjectNameIsUniquePerWorkspace(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $acme = $this->createClientIn($workspace, 'Acme');
        $this->createInternalProjectIn($workspace, 'Admin');

        self::assertCount(1, $this->validator()->validate((new Project())->setName('Admin')));
        self::assertCount(0, $this->validator()->validate((new Project())->setName('Admin')->setClient($acme)), 'The same name on a client project is a different project.');
    }

    public function testAProjectWithoutAClientIsInternalAndNotBillableByDefault(): void
    {
        $workspace = $this->createWorkspace();
        $project = $this->createInternalProjectIn($workspace, 'Admin');

        self::assertTrue($project->isInternal());
        self::assertFalse($project->isBillableDefault());
        self::assertNull($project->getClient());
    }

    public function testAProjectMemberIsUniquePerProject(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $user = $this->createMember($workspace);
        $project = $this->createPrivateProjectIn($workspace);
        $this->addProjectMemberIn($workspace, $project, $user);

        $duplicate = (new ProjectMember())->setProject($project)->setUser($user)->setRole(ProjectRole::Manager);

        self::assertCount(1, $this->validator()->validate($duplicate));
    }

    public function testTheDueDateCannotBeBeforeTheStartDate(): void
    {
        $project = (new Project())
            ->setName('Website')
            ->setStartsOn(new \DateTimeImmutable('2027-03-10'))
            ->setDueOn(new \DateTimeImmutable('2027-03-01'));

        self::assertCount(1, $this->validator()->validate($project));
    }

    public function testATaskInheritsTheProjectsBillableSettingUnlessItHasItsOwn(): void
    {
        $project = (new Project())->setName('Website')->setBillableDefault(false);
        $task = (new Task())->setName('Design')->setProject($project);

        self::assertFalse($task->isBillable());

        $task->setBillable(true);
        self::assertTrue($task->isBillable());
    }

    private function validator(): ValidatorInterface
    {
        return static::getContainer()->get(ValidatorInterface::class);
    }
}
