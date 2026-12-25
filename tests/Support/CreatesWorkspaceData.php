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

namespace App\Tests\Support;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\ProjectMember;
use App\Entity\Tag;
use App\Entity\Task;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\ProjectRole;
use App\Enum\ProjectVisibility;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use Carbon\CarbonImmutable;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

/**
 * Builds clients, projects, tags and time entries inside a given workspace.
 *
 * Use it from a {@see WorkspaceTestCase}.
 */
trait CreatesWorkspaceData
{
    protected function createClientIn(Tenant $workspace, string $name = 'Acme'): Client
    {
        return $this->inWorkspace($workspace, function () use ($name): Client {
            $client = new Client();
            $client->setName($name)
                ->setCurrency('USD');
            $this->entityManager()
                ->persist($client);
            $this->entityManager()
                ->flush();

            return $client;
        });
    }

    protected function createProjectIn(Tenant $workspace, string $name = 'Website', ?Client $client = null): Project
    {
        $client ??= $this->createClientIn($workspace);

        return $this->inWorkspace($workspace, function () use ($name, $client): Project {
            $project = new Project();
            $project->setName($name);
            $project->setClient($client);
            $this->entityManager()
                ->persist($project);
            $this->entityManager()
                ->flush();

            return $project;
        });
    }

    /**
     * A project without a client.
     */
    protected function createInternalProjectIn(Tenant $workspace, string $name = 'Internal'): Project
    {
        return $this->inWorkspace($workspace, function () use ($name): Project {
            $project = new Project();
            $project->setName($name)
                ->setBillableDefault(false);
            $this->entityManager()
                ->persist($project);
            $this->entityManager()
                ->flush();

            return $project;
        });
    }

    protected function createPrivateProjectIn(Tenant $workspace, string $name = 'Secret', ?Client $client = null): Project
    {
        $project = $this->createProjectIn($workspace, $name, $client);

        return $this->inWorkspace($workspace, function () use ($project): Project {
            $project->setVisibility(ProjectVisibility::Private);
            $this->entityManager()
                ->flush();

            return $project;
        });
    }

    protected function addProjectMemberIn(Tenant $workspace, Project $project, User $user, ProjectRole $role = ProjectRole::Member): ProjectMember
    {
        return $this->inWorkspace($workspace, function () use ($project, $user, $role): ProjectMember {
            $member = new ProjectMember();
            $member->setProject($project)
                ->setUser($user)
                ->setRole($role);
            $this->entityManager()
                ->persist($member);
            $this->entityManager()
                ->flush();

            return $member;
        });
    }

    protected function createTaskIn(Tenant $workspace, Project $project, string $name = 'Design'): Task
    {
        return $this->inWorkspace($workspace, function () use ($project, $name): Task {
            $task = new Task();
            $task->setName($name)
                ->setProject($project);
            $this->entityManager()
                ->persist($task);
            $this->entityManager()
                ->flush();

            return $task;
        });
    }

    protected function createTagIn(Tenant $workspace, string $name): Tag
    {
        return $this->inWorkspace($workspace, function () use ($name): Tag {
            $tag = new Tag();
            $tag->setName($name);
            $this->entityManager()
                ->persist($tag);
            $this->entityManager()
                ->flush();

            return $tag;
        });
    }

    protected function createCompletedEntryIn(Tenant $workspace, User $user, Project $project, string $description = 'Finished work'): TimeEntry
    {
        return $this->inWorkspace($workspace, function () use ($user, $project, $description): TimeEntry {
            $entry = new TimeEntry();
            $entry->setUser($user)
                ->setProject($project)
                ->setDescription($description)
                ->setStartedAt(CarbonImmutable::now()->subHours(3))
                ->setEndedAt(CarbonImmutable::now()->subHours(2))
                ->setBillable(true)
                ->setStatus(TimeEntryStatus::COMPLETED)
                ->setSource(TimeEntrySource::Timer);
            $this->entityManager()
                ->persist($entry);
            $this->entityManager()
                ->flush();

            return $entry;
        });
    }

    protected function createRunningEntryIn(Tenant $workspace, User $user, ?Project $project = null): TimeEntry
    {
        return $this->inWorkspace($workspace, function () use ($user, $project): TimeEntry {
            $entry = new TimeEntry();
            $entry->setUser($user)
                ->setProject($project)
                ->setStartedAt(CarbonImmutable::now()->subHour())
                ->setStatus(TimeEntryStatus::RUNNING)
                ->setSource(TimeEntrySource::Timer);
            $this->entityManager()
                ->persist($entry);
            $this->entityManager()
                ->flush();

            return $entry;
        });
    }
}
