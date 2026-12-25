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
use App\Entity\Task;
use App\Entity\TimeEntry;
use App\Repository\ClientRepository;
use App\Repository\ProjectRepository;
use App\Repository\TagRepository;
use App\Repository\TaskRepository;
use App\Repository\TimeEntryRepository;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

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
        private ClientRepository $clientRepository,
        private ProjectRepository $projectRepository,
        private TaskRepository $taskRepository,
        private TagRepository $tagRepository,
        private EntryLocks $locks,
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

    public function archiveTask(Task $task): void
    {
        $task->archive(CarbonImmutable::instance($this->clock->now()));
        $this->taskRepository->save($task);
    }

    public function restoreTask(Task $task): void
    {
        $task->restore();
        $this->taskRepository->save($task);
    }

    public function usageForTask(Task $task): ItemUsage
    {
        return $this->timeEntryRepository->usageByTask($task)[(string) $task->getId()] ?? new ItemUsage();
    }

    /**
     * Soft-deletes a client that has no tracked time, together with its projects and their tasks
     * (which have none either). They can be brought back with {@see self::undeleteClient()} or from
     * the trash.
     *
     * @throws ArchiveException when the client has time entries, or any of them is locked or invoiced
     */
    public function deleteClient(Client $client): void
    {
        $this->assertCanDelete('client', $client, $this->usageForClient($client));

        $this->entityManager->wrapInTransaction(function () use ($client): void {
            foreach ($this->projectRepository->findBy(['client' => $client]) as $project) {
                $this->removeProjectTree($project);
            }

            $this->entityManager->remove($client);
            $this->entityManager->flush();
        });
    }

    /**
     * Soft-deletes a project that has no tracked time, together with its tasks.
     *
     * @throws ArchiveException when the project has time entries, or any of them is locked or invoiced
     */
    public function deleteProject(Project $project): void
    {
        $this->assertCanDelete('project', $project, $this->usageForProject($project));

        $this->entityManager->wrapInTransaction(function () use ($project): void {
            $this->removeProjectTree($project);
            $this->entityManager->flush();
        });
    }

    /**
     * @throws ArchiveException when the task has time entries, or any of them is locked or invoiced
     */
    public function deleteTask(Task $task): void
    {
        $this->assertCanDelete('task', $task, $this->usageForTask($task));

        $this->taskRepository->remove($task);
    }

    /**
     * @throws ArchiveException when the tag is on time entries, or any of them is locked or invoiced
     */
    public function deleteTag(Tag $tag): void
    {
        $this->assertCanDelete('tag', $tag, $this->usageForTag($tag));

        $this->tagRepository->remove($tag);
    }

    /**
     * Brings a soft-deleted client back with the projects and tasks that were deleted along with it.
     */
    public function undeleteClient(Client $client): void
    {
        $this->entityManager->wrapInTransaction(function () use ($client): void {
            $deletedAt = $client->getDeletedAt();
            $this->clientRepository->restore($client, flush: false);

            foreach ($this->projectRepository->trashedOfClient($client) as $project) {
                if ($this->deletedTogether($project, $deletedAt)) {
                    $this->restoreProjectTree($project);
                }
            }

            $this->entityManager->flush();
        });
    }

    /**
     * Brings a soft-deleted project back with the tasks that were deleted along with it.
     *
     * @throws ArchiveException when its client is still in the trash
     */
    public function undeleteProject(Project $project): void
    {
        // The client is read with the trash included: a reference to a trashed row cannot be loaded.
        $clientId = $project->getClient()?->getId();
        if ($clientId instanceof Ulid) {
            $client = $this->clientRepository->withTrashed('c')
                ->andWhere('c.id = :id')
                ->setParameter('id', $clientId, UlidType::NAME)
                ->getQuery()
                ->getOneOrNullResult();
            if ($client instanceof Client && $client->isDeleted()) {
                throw ArchiveException::clientDeleted((string) $client->getName());
            }
        }

        $this->entityManager->wrapInTransaction(function () use ($project): void {
            $this->restoreProjectTree($project);
            $this->entityManager->flush();
        });
    }

    /**
     * @throws ArchiveException when its project is still in the trash
     */
    public function undeleteTask(Task $task): void
    {
        $projectId = $task->getProject()?->getId();
        if ($projectId instanceof Ulid) {
            $project = $this->projectRepository->withTrashed('p')
                ->andWhere('p.id = :id')
                ->setParameter('id', $projectId, UlidType::NAME)
                ->getQuery()
                ->getOneOrNullResult();
            if ($project instanceof Project && $project->isDeleted()) {
                throw ArchiveException::projectDeleted($project->getName());
            }
        }

        $this->taskRepository->restore($task);
    }

    public function undeleteTag(Tag $tag): void
    {
        $this->tagRepository->restore($tag);
    }

    private function assertCanDelete(string $kind, Client|Project|Task|Tag $item, ItemUsage $usage): void
    {
        if ($usage->isUsed()) {
            throw ArchiveException::inUse($kind, $usage);
        }

        if ($this->locks->hasLockedEntries($item)) {
            throw ArchiveException::locked($kind);
        }
    }

    private function removeProjectTree(Project $project): void
    {
        foreach ($this->taskRepository->findBy(['project' => $project]) as $task) {
            $this->entityManager->remove($task);
        }

        $this->entityManager->remove($project);
    }

    private function restoreProjectTree(Project $project): void
    {
        $deletedAt = $project->getDeletedAt();
        $this->projectRepository->restore($project, flush: false);

        foreach ($this->taskRepository->trashedOfProject($project) as $task) {
            if ($this->deletedTogether($task, $deletedAt)) {
                $this->taskRepository->restore($task, flush: false);
            }
        }
    }

    /**
     * Whether the child was moved to the trash in the same step as its parent.
     */
    private function deletedTogether(Project|Task $child, ?DateTimeImmutable $parentDeletedAt): bool
    {
        return $parentDeletedAt instanceof DateTimeImmutable
            && $child->getDeletedAt()?->getTimestamp() === $parentDeletedAt->getTimestamp();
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
