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

namespace App\Domain\Project;

use App\Domain\Workspace\WorkspaceContext;
use App\Entity\Project;
use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates a project with what a new project starts with: the workspace's default tasks and a
 * billable default that follows whether it has a client.
 *
 * @see \App\Tests\Domain\Project\ProjectCreatorTest
 */
final readonly class ProjectCreator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceContext $workspace,
    ) {
    }

    /**
     * @param bool|null $billableDefault null picks the default: billable for a client project, not
     *                                   billable for an internal one
     */
    public function create(Project $project, ?bool $billableDefault = null): Project
    {
        $project->setBillableDefault($billableDefault ?? ! $project->isInternal());

        $this->entityManager->wrapInTransaction(function () use ($project): void {
            $this->entityManager->persist($project);

            foreach ($this->workspace->settings()?->getDefaultTasks() ?? [] as $position => $name) {
                $task = new Task();
                $task->setName($name)
                    ->setPosition($position)
                    ->setProject($project);
                $project->getTasks()->add($task);
                $this->entityManager->persist($task);
            }

            $this->entityManager->flush();
        });

        return $project;
    }
}
