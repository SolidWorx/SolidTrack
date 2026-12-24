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

use App\Domain\TimeTracking\TimeTracker as Timer;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Repository\TimeEntryRepository;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Components\ShowsEntryViolations;
use App\Twig\Components\TimeTracker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The timer bar starts and stops timers through the time-entry services, so it keeps the
 * workspace's rules and never reaches another workspace's timers.
 */
#[CoversClass(TimeTracker::class)]
#[CoversClass(Timer::class)]
#[CoversTrait(ShowsEntryViolations::class)]
final class TimeTrackerComponentTest extends WorkspaceTestCase
{
    use InteractsWithLiveComponents;
    use CreatesWorkspaceData;

    private KernelBrowser $browser;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace('Acme Workspace');

        // The timer form is mounted outside a request; its CSRF token needs a session.
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = self::getContainer()->get(RequestStack::class);
        \assert($requestStack instanceof RequestStack);
        $requestStack->push($request);
    }

    public function testStartAndStopATimer(): void
    {
        $member = $this->createMember($this->workspace);
        $this->loginAs($this->browser, $member);

        $component = $this->createLiveComponent('TimeTracker')
            ->actingAs($member)
            ->call('startTracker');

        $running = $this->running($member);
        self::assertInstanceOf(TimeEntry::class, $running);
        self::assertSame(TimeEntrySource::Timer, $running->getSource());

        $component->call('stopTimer');

        self::assertNull($this->running($member));
        $stopped = $this->reload($running);
        self::assertSame(TimeEntryStatus::COMPLETED, $stopped->getStatus());
        self::assertNotNull($stopped->getDurationSeconds());
    }

    public function testStopIsRefusedWhileTheTimerBreaksAWorkspaceRule(): void
    {
        $member = $this->createMember($this->workspace);
        $timer = $this->createRunningEntryIn($this->workspace, $member);
        $this->inWorkspace($this->workspace, function (): void {
            $settings = $this->entityManager()
                ->getRepository(WorkspaceSettings::class)
                ->findOneBy([]);
            self::assertInstanceOf(WorkspaceSettings::class, $settings);
            $settings->setPolicyRequireTag(true);
            $this->entityManager()
                ->flush();
        });

        $this->loginAs($this->browser, $member);
        $component = $this->createLiveComponent('TimeTracker')
            ->actingAs($member);

        try {
            $component->call('stopTimer');
            self::fail('A timer without a tag must not stop when tags are required.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertSame('This workspace requires at least one tag on every entry.', $exception->getMessage());
        }

        self::assertSame(TimeEntryStatus::RUNNING, $this->reload($timer)->getStatus());
    }

    public function testAMemberOfAnotherWorkspaceNeverStopsThisWorkspacesTimer(): void
    {
        $member = $this->createMember($this->workspace);
        $timer = $this->createRunningEntryIn($this->workspace, $member);

        $elsewhere = $this->createWorkspace('Other Workspace');
        $outsider = $this->createMember($elsewhere);
        $this->loginAs($this->browser, $outsider);

        $this->createLiveComponent('TimeTracker')
            ->actingAs($outsider)
            ->call('stopTimer');

        self::assertSame(TimeEntryStatus::RUNNING, $this->reload($timer)->getStatus());
    }

    private function running(User $member): ?TimeEntry
    {
        $this->entityManager()
            ->clear();

        return $this->inWorkspace($this->workspace, function () use ($member): ?TimeEntry {
            $repository = $this->entityManager()
                ->getRepository(TimeEntry::class);
            \assert($repository instanceof TimeEntryRepository);

            return $repository->findActiveTrackersForUser($member);
        });
    }

    private function reload(TimeEntry $entry): TimeEntry
    {
        static::getContainer()->get('security.token_storage')
            ->setToken(null);
        $this->entityManager()
            ->clear();
        $reloaded = $this->inWorkspace($this->workspace, fn (): ?TimeEntry => $this->entityManager()->find(TimeEntry::class, $entry->getId()));
        self::assertInstanceOf(TimeEntry::class, $reloaded);

        return $reloaded;
    }
}
