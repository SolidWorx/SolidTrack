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
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use App\Enum\TimeEntryType;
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
                ->setDateStart(CarbonImmutable::now()->subHours(3))
                ->setDateEnd(CarbonImmutable::now()->subHours(2))
                ->setBillable(true)
                ->setStatus(TimeEntryStatus::COMPLETED)
                ->setEntryType(TimeEntryType::TRACKING);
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
                ->setDateStart(CarbonImmutable::now()->subHour())
                ->setStatus(TimeEntryStatus::TRACKING)
                ->setEntryType(TimeEntryType::TRACKING);
            $this->entityManager()
                ->persist($entry);
            $this->entityManager()
                ->flush();

            return $entry;
        });
    }
}
