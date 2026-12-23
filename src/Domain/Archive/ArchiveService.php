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

namespace App\Domain\Archive;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Repository\ProjectRepository;
use App\Repository\TagRepository;
use App\Repository\TimeEntryRepository;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The archive lifecycle of clients, projects and tags.
 *
 * Nothing that has tracked time can be deleted. It is archived instead: hidden from the pickers and the
 * default lists, but still counted in reports and history.
 */
/**
 * @see \App\Tests\Domain\Archive\ArchiveServiceTest
 */
final readonly class ArchiveService
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private TagRepository $tagRepository,
        private TimeEntryRepository $timeEntryRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function usageForClient(Client $client): ItemUsage
    {
        return $this->timeEntryRepository->usageByClient($client)[(string) $client->getId()] ?? new ItemUsage();
    }

    public function usageForProject(Project $project): ItemUsage
    {
        return $this->timeEntryRepository->usageByProject($project)[(string) $project->getId()] ?? new ItemUsage();
    }

    public function usageForTag(Tag $tag): ItemUsage
    {
        return $this->timeEntryRepository->usageByTag($tag)[(string) $tag->getId()] ?? new ItemUsage();
    }

    /**
     * @return array<string, ItemUsage> keyed by client id
     */
    public function usageByClient(): array
    {
        return $this->timeEntryRepository->usageByClient();
    }

    /**
     * @return array<string, ItemUsage> keyed by project id
     */
    public function usageByProject(): array
    {
        return $this->timeEntryRepository->usageByProject();
    }

    /**
     * @return array<string, ItemUsage> keyed by tag id
     */
    public function usageByTag(): array
    {
        return $this->timeEntryRepository->usageByTag();
    }

    /**
     * Archives the client and all of its projects.
     */
    public function archiveClient(Client $client): void
    {
        $now = CarbonImmutable::instance($this->clock->now());

        $this->entityManager->wrapInTransaction(function () use ($client, $now): void {
            $client->archive($now);
            foreach ($this->projectRepository->findBy(['client' => $client]) as $project) {
                $project->archive();
            }

            $this->entityManager->flush();
        });
    }

    /**
     * Restores the client together with its projects, the reverse of archiving it.
     */
    public function restoreClient(Client $client): void
    {
        $this->entityManager->wrapInTransaction(function () use ($client): void {
            $client->restore();
            foreach ($this->projectRepository->findBy(['client' => $client]) as $project) {
                $project->restore();
            }

            $this->entityManager->flush();
        });
    }

    public function archiveProject(Project $project): void
    {
        $project->archive();
        $this->projectRepository->save($project);
    }

    public function restoreProject(Project $project): void
    {
        $client = $project->getClient();
        if ($client?->isArchived() === true) {
            throw ArchiveException::clientArchived((string) $client);
        }

        $project->restore();
        $this->projectRepository->save($project);
    }

    public function archiveTag(Tag $tag): void
    {
        $tag->archive(CarbonImmutable::instance($this->clock->now()));
        $this->tagRepository->save($tag);
    }

    public function restoreTag(Tag $tag): void
    {
        $tag->restore();
        $this->tagRepository->save($tag);
    }

    /**
     * Deletes a client that has no tracked time, together with its projects (which have none either).
     */
    public function deleteClient(Client $client): void
    {
        $usage = $this->usageForClient($client);
        if ($usage->isUsed()) {
            throw ArchiveException::inUse('client', $usage);
        }

        $this->entityManager->wrapInTransaction(function () use ($client): void {
            foreach ($this->projectRepository->findBy(['client' => $client]) as $project) {
                $this->entityManager->remove($project);
            }

            $this->entityManager->remove($client);
            $this->entityManager->flush();
        });
    }

    public function deleteProject(Project $project): void
    {
        $usage = $this->usageForProject($project);
        if ($usage->isUsed()) {
            throw ArchiveException::inUse('project', $usage);
        }

        $this->projectRepository->remove($project);
    }

    public function deleteTag(Tag $tag): void
    {
        $usage = $this->usageForTag($tag);
        if ($usage->isUsed()) {
            throw ArchiveException::inUse('tag', $usage);
        }

        $this->tagRepository->remove($tag);
    }

    /**
     * Refuses a new entry that points at an archived project, client or tag.
     */
    public function assertCanTrack(TimeEntry $entry): void
    {
        $archived = $entry->archivedItemNames();
        if ($archived !== []) {
            throw ArchiveException::archivedItems($archived);
        }
    }
}
