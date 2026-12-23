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

namespace App\Tests\Twig\Components;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Repository\TimeEntryRepository;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Components\UserActivity;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * Covers the one-click "resume this entry" action on the recent-activity list, and the
 * other actions on its rows, through the Live Component HTTP endpoints.
 */
#[CoversClass(UserActivity::class)]
final class UserActivityResumeTest extends WorkspaceTestCase
{
    use InteractsWithLiveComponents;

    private KernelBrowser $browser;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace();
    }

    public function testResumeStartsANewTrackerCopyingTheOriginalEntry(): void
    {
        $user = $this->createMember($this->workspace);
        $project = $this->createProject('Website');
        $tag = $this->createTag('resume-test');

        $original = $this->createEntry($user, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00');
        $original->setDescription('Weekly sync')
            ->setBillable(false)
            ->addTag($tag);
        $this->flushInWorkspace();

        $this->loginAs($this->browser, $user);
        $response = $this->createLiveComponent('UserActivity')
            ->actingAs($user)
            ->call('resumeEntry', [
                'id' => (string) $original->getId(),
            ])
            ->response();

        self::assertTrue($response->isRedirect());

        $running = $this->inWorkspace($this->workspace, fn (): ?TimeEntry => $this->repository()->findActiveTrackersForUser($user));

        self::assertNotNull($running);
        self::assertNotSame($original->getId()?->toRfc4122(), $running->getId()?->toRfc4122());
        self::assertSame('Weekly sync', $running->getDescription());
        self::assertSame($project->getId()?->toRfc4122(), $running->getProject()?->getId()?->toRfc4122());
        self::assertFalse($running->isBillable());
        self::assertSame(TimeEntryStatus::RUNNING, $running->getStatus());
        self::assertSame(TimeEntrySource::Timer, $running->getSource());
        self::assertNull($running->getEndedAt());
        self::assertCount(1, $running->getTags());
        $firstTag = $running->getTags()
            ->first();
        self::assertInstanceOf(Tag::class, $firstTag);
        self::assertSame($tag->getName(), $firstTag->getName());

        // The entry that was resumed is untouched.
        $refreshed = $this->entityManager()
            ->find(TimeEntry::class, $original->getId());
        self::assertSame(TimeEntryStatus::COMPLETED, $refreshed?->getStatus());
    }

    public function testResumeIsRefusedForAnEntryOnAnArchivedProject(): void
    {
        $user = $this->createMember($this->workspace);
        $project = $this->createProject('Website');
        $original = $this->createEntry($user, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00');
        $project->archive();
        $this->flushInWorkspace();

        $this->loginAs($this->browser, $user);
        $response = $this->createLiveComponent('UserActivity')
            ->actingAs($user)
            ->call('resumeEntry', [
                'id' => (string) $original->getId(),
            ])
            ->response();

        self::assertTrue($response->isRedirect());
        $running = $this->inWorkspace($this->workspace, fn (): ?TimeEntry => $this->repository()->findActiveTrackersForUser($user));
        self::assertNull($running);
    }

    public function testResumeStopsATimerThatIsAlreadyRunning(): void
    {
        $user = $this->createMember($this->workspace);
        $project = $this->createProject('Website');

        $original = $this->createEntry($user, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00');
        $original->setDescription('Weekly sync');

        $alreadyRunning = $this->inWorkspace($this->workspace, function () use ($user, $project): TimeEntry {
            $running = new TimeEntry();
            $running->setUser($user)
                ->setProject($project)
                ->setDescription('Something else')
                ->setStartedAt(CarbonImmutable::now()->subHour())
                ->setStatus(TimeEntryStatus::RUNNING)
                ->setSource(TimeEntrySource::Timer);
            $this->entityManager()
                ->persist($running);

            return $running;
        });
        $this->flushInWorkspace();

        $this->loginAs($this->browser, $user);
        $this->createLiveComponent('UserActivity')
            ->actingAs($user)
            ->call('resumeEntry', [
                'id' => (string) $original->getId(),
            ]);

        $this->entityManager()
            ->clear();
        $stopped = $this->entityManager()
            ->find(TimeEntry::class, $alreadyRunning->getId());
        self::assertSame(TimeEntryStatus::COMPLETED, $stopped?->getStatus());
        self::assertNotNull($stopped->getEndedAt());

        $running = $this->inWorkspace($this->workspace, fn (): ?TimeEntry => $this->repository()->findActiveTrackersForUser($user));
        self::assertNotNull($running);
        self::assertSame('Weekly sync', $running->getDescription());
    }

    public function testResumeRefusesAnEntryBelongingToAnotherUser(): void
    {
        $owner = $this->createMember($this->workspace);
        $intruder = $this->createMember($this->workspace);
        $project = $this->createProject('Website');

        $entry = $this->createEntry($owner, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00');
        $this->flushInWorkspace();

        $this->loginAs($this->browser, $intruder);
        try {
            $this->createLiveComponent('UserActivity')
                ->actingAs($intruder)
                ->call('resumeEntry', [
                    'id' => (string) $entry->getId(),
                ]);
            self::fail('Resuming another user\'s entry should be refused.');
        } catch (AccessDeniedException) {
            // Expected: the entry belongs to someone else in the same workspace.
        }

        // No second tracker was started.
        $this->entityManager()
            ->clear();
        self::assertNull($this->inWorkspace($this->workspace, fn (): ?TimeEntry => $this->repository()->findActiveTrackersForUser($intruder)));
    }

    public function testRemovingAnEntryBelongingToAnotherUserIsRefused(): void
    {
        $owner = $this->createMember($this->workspace);
        $intruder = $this->createMember($this->workspace);
        $project = $this->createProject('Website');

        $entry = $this->createEntry($owner, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00');
        $this->flushInWorkspace();

        $this->loginAs($this->browser, $intruder);
        try {
            $this->createLiveComponent('UserActivity')
                ->actingAs($intruder)
                ->call('removeItem', [
                    'id' => (string) $entry->getId(),
                ]);
            self::fail('Removing another user\'s entry should be refused.');
        } catch (AccessDeniedException) {
            // Expected: the entry belongs to someone else in the same workspace.
        }

        $this->entityManager()
            ->clear();
        self::assertNotNull($this->entityManager()->find(TimeEntry::class, $entry->getId()));
    }

    public function testAMemberOfAnotherWorkspaceCannotActOnTheEntry(): void
    {
        $owner = $this->createMember($this->workspace);
        $project = $this->createProject('Website');

        $entry = $this->createEntry($owner, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00');
        $this->flushInWorkspace();

        $outsider = $this->createMember($this->createWorkspace('Other Workspace'));
        $this->loginAs($this->browser, $outsider);

        foreach (['resumeEntry', 'toggleBillable', 'removeItem'] as $action) {
            try {
                $this->createLiveComponent('UserActivity')
                    ->actingAs($outsider)
                    ->call($action, [
                        'id' => (string) $entry->getId(),
                    ]);
                self::fail(sprintf('%s should not find an entry from another workspace.', $action));
            } catch (NotFoundHttpException) {
                // Expected: the tenant filter hides the entry.
            }
        }

        // Back to the owning workspace without the outsider's token, so the platform does not
        // refuse the tenant switch.
        static::getContainer()->get('security.token_storage')
            ->setToken(null);
        $this->entityManager()
            ->clear();
        $untouched = $this->inWorkspace($this->workspace, fn (): ?TimeEntry => $this->entityManager()->find(TimeEntry::class, $entry->getId()));
        self::assertNotNull($untouched);
        self::assertTrue($untouched->isBillable());
        self::assertSame(TimeEntryStatus::COMPLETED, $untouched->getStatus());
    }

    private function repository(): TimeEntryRepository
    {
        $repository = $this->entityManager()
            ->getRepository(TimeEntry::class);
        \assert($repository instanceof TimeEntryRepository);

        return $repository;
    }

    private function flushInWorkspace(): void
    {
        $this->inWorkspace($this->workspace, fn () => $this->entityManager()->flush());
    }

    private function createProject(string $name): Project
    {
        return $this->inWorkspace($this->workspace, function () use ($name): Project {
            $client = new Client();
            $client->setName('Acme')
                ->setCurrency('USD');
            $this->entityManager()
                ->persist($client);

            $project = new Project();
            $project->setName($name);
            $project->setClient($client);
            $this->entityManager()
                ->persist($project);

            return $project;
        });
    }

    private function createTag(string $name): Tag
    {
        return $this->inWorkspace($this->workspace, function () use ($name): Tag {
            $tag = new Tag();
            $tag->setName($name);
            $this->entityManager()
                ->persist($tag);

            return $tag;
        });
    }

    private function createEntry(User $user, Project $project, string $start, string $end): TimeEntry
    {
        return $this->inWorkspace($this->workspace, function () use ($user, $project, $start, $end): TimeEntry {
            $entry = new TimeEntry();
            $entry->setUser($user)
                ->setProject($project)
                ->setStartedAt(CarbonImmutable::parse($start))
                ->setEndedAt(CarbonImmutable::parse($end))
                ->setBillable(true)
                ->setStatus(TimeEntryStatus::COMPLETED)
                ->setSource(TimeEntrySource::Timer);
            $this->entityManager()
                ->persist($entry);

            return $entry;
        });
    }
}
