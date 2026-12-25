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

namespace App\Domain\Seed;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\ProjectMember;
use App\Entity\Task;
use App\Enum\ProjectRole;
use App\Enum\ProjectVisibility;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Random\Randomizer;

/**
 * Gives the demo workspace the parts of the client, project and task hierarchy the base seed leaves
 * out: tasks, a private project with members, an internal project, and an archived client and task.
 */
final readonly class ProjectStructureSeedContributor implements DemoSeedContributor
{
    public const string PRIVATE_PROJECT = 'Confidential audit';

    public const string INTERNAL_PROJECT = 'Internal admin';

    public const string ARCHIVED_CLIENT = 'Legacy Corporation';

    /**
     * @var list<string>
     */
    private const array TASKS = ['Design', 'Development', 'Meetings', 'Review'];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function seed(DemoWorkspace $demo, Randomizer $random): void
    {
        foreach (array_slice($demo->projects, 0, 3) as $project) {
            $this->addTasks($project, self::TASKS);
        }

        $first = $demo->projects[0] ?? null;
        if ($first instanceof Project) {
            $this->addTask($first, 'Retired phase', 99)->archive(CarbonImmutable::now());
        }

        $this->createPrivateProject($demo);
        $this->createInternalProject();
        $this->createArchivedClient();
    }

    private function createPrivateProject(DemoWorkspace $demo): void
    {
        $project = new Project();
        $project->setName(self::PRIVATE_PROJECT)
            ->setClient($demo->clients[0] ?? null)
            ->setVisibility(ProjectVisibility::Private)
            ->setDescription('Only its members can see this project.');
        $this->entityManager->persist($project);
        $this->addTasks($project, ['Interviews', 'Report']);

        foreach (array_slice($demo->members, 0, 2) as $index => $user) {
            $member = new ProjectMember();
            $member->setProject($project)
                ->setUser($user)
                ->setRole($index === 0 ? ProjectRole::Manager : ProjectRole::Member);
            $project->getMembers()->add($member);
            $this->entityManager->persist($member);
        }
    }

    private function createInternalProject(): void
    {
        $project = new Project();
        $project->setName(self::INTERNAL_PROJECT)
            ->setBillableDefault(billableDefault: false)
            ->setDescription('Work for the agency itself, not for a client.');
        $this->entityManager->persist($project);
        $this->addTasks($project, ['Admin', 'Training']);
    }

    private function createArchivedClient(): void
    {
        $client = new Client();
        $client->setName(self::ARCHIVED_CLIENT)
            ->setCurrency('USD')
            ->setCode('LEGACY')
            ->archive(CarbonImmutable::now());
        $this->entityManager->persist($client);

        $project = new Project();
        $project->setName('Old website')
            ->setClient($client)
            ->archive();
        $this->entityManager->persist($project);
    }

    /**
     * @param list<string> $names
     */
    private function addTasks(Project $project, array $names): void
    {
        foreach ($names as $position => $name) {
            $this->addTask($project, $name, $position);
        }
    }

    private function addTask(Project $project, string $name, int $position): Task
    {
        $task = new Task();
        $task->setName($name)
            ->setPosition($position)
            ->setProject($project);
        $project->getTasks()->add($task);
        $this->entityManager->persist($task);

        return $task;
    }
}
