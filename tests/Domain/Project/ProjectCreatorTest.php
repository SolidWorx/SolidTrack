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

namespace App\Tests\Domain\Project;

use App\Domain\Project\ProjectCreator;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\WorkspaceSettings;
use App\Repository\TaskRepository;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ProjectCreator::class)]
#[CoversClass(WorkspaceSettings::class)]
final class ProjectCreatorTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testANewProjectStartsWithTheWorkspacesDefaultTasks(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $this->settings()->setDefaultTasks(['Design', 'Development', ' Meetings ', 'Design', '']);
        $this->entityManager()->flush();

        $project = $this->creator()->create((new Project())->setName('Website')->setClient($this->createClientIn($workspace, 'Acme')));

        $names = array_map(static fn (Task $task): string => $task->getName(), array_values($project->getTasks()->toArray()));
        self::assertSame(['Design', 'Development', 'Meetings'], $names);
        $this->entityManager()->clear();
        self::assertCount(3, static::getContainer()->get(TaskRepository::class)->findAll());
    }

    public function testTheDefaultTaskListIsEmptyUnlessSet(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);

        $project = $this->creator()->create((new Project())->setName('Website')->setClient($this->createClientIn($workspace, 'Acme')));

        self::assertSame([], $this->settings()->getDefaultTasks());
        self::assertCount(0, $project->getTasks());
    }

    public function testEditingTheListLaterLeavesExistingProjectsAlone(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);
        $acme = $this->createClientIn($workspace, 'Acme');
        $this->settings()->setDefaultTasks(['Design']);
        $first = $this->creator()->create((new Project())->setName('First')->setClient($acme));
        $this->settings()->setDefaultTasks(['Build']);
        $second = $this->creator()->create((new Project())->setName('Second')->setClient($acme));

        self::assertSame('Design', $first->getTasks()->get(0)?->getName());
        self::assertSame('Build', $second->getTasks()->get(0)?->getName());
        self::assertCount(1, $first->getTasks());
    }

    public function testAClientProjectIsBillableAndAnInternalOneIsNot(): void
    {
        $workspace = $this->createWorkspace();
        $this->enterWorkspace($workspace);

        $client = $this->creator()->create((new Project())->setName('Website')->setClient($this->createClientIn($workspace, 'Acme')));
        $internal = $this->creator()->create((new Project())->setName('Admin'));
        $chosen = $this->creator()->create((new Project())->setName('Pro bono')->setClient($this->createClientIn($workspace, 'Charity')), billableDefault: false);

        self::assertTrue($client->isBillableDefault());
        self::assertFalse($internal->isBillableDefault());
        self::assertFalse($chosen->isBillableDefault());
    }

    private function creator(): ProjectCreator
    {
        return static::getContainer()->get(ProjectCreator::class);
    }

    private function settings(): WorkspaceSettings
    {
        $settings = $this->entityManager()->getRepository(WorkspaceSettings::class)->findOneBy([]);
        self::assertNotNull($settings);

        return $settings;
    }
}
