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

namespace App\Tests\Domain\TimeTracking\Fake;

use App\Domain\TimeTracking\EntryPolicy;
use App\Domain\TimeTracking\LockGuard;
use App\Domain\TimeTracking\OpenLockGuard;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use App\Enum\OverlapPolicy;
use Carbon\CarbonImmutable;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Symfony\Component\Uid\Ulid;

/**
 * A workspace in memory, for the time-entry services' unit tests: one active member, the
 * workspace's settings with every policy off, and a clock at 2026-06-10 12:00 UTC.
 */
trait EntryFixtures
{
    private InMemoryTimeEntryStore $store;

    private FakeEntryPolicyContext $context;

    private WorkspaceSettings $settings;

    private TenantInterface $tenant;

    private User $member;

    private function setUpWorkspace(): void
    {
        $workspace = new Ulid();
        $tenant = self::createStub(TenantInterface::class);
        $tenant->method('getId')
            ->willReturn($workspace);
        $this->tenant = $tenant;

        $this->settings = new WorkspaceSettings();
        $this->settings
            ->setPolicyFutureDays(null)
            ->setPolicyMaxDailySeconds(0)
            ->setPolicyOverlap(OverlapPolicy::Allow);

        $this->store = new InMemoryTimeEntryStore();
        $this->context = new FakeEntryPolicyContext($this->settings, $workspace, CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC'));
        $this->member = $this->activeMember();
    }

    private function activeMember(): User
    {
        $user = new User();
        $this->context->activeMembers[] = $user;

        return $user;
    }

    private function policy(?LockGuard $lockGuard = null): EntryPolicy
    {
        return new EntryPolicy($this->context, $this->store, $lockGuard ?? new OpenLockGuard());
    }

    private function project(string $name = 'Website', ?TenantInterface $tenant = null): Project
    {
        $project = new Project();
        $project->setName($name);
        $project->setTenant($tenant ?? $this->tenant);

        return $project;
    }

    private function tag(string $name = 'design'): Tag
    {
        $tag = new Tag();
        $tag->setName($name);
        $tag->setTenant($this->tenant);

        return $tag;
    }

    /**
     * A finished entry for the member, times in UTC.
     */
    private function entry(string $start, string $end, ?User $user = null): TimeEntry
    {
        $entry = new TimeEntry();
        $entry->setUser($user ?? $this->member);
        $entry->setDescription('Work');
        $entry->reschedule(CarbonImmutable::parse($start, 'UTC'), CarbonImmutable::parse($end, 'UTC'));

        return $entry;
    }

    /**
     * An entry already saved in the store.
     */
    private function saved(string $start, string $end, ?User $user = null): TimeEntry
    {
        $entry = $this->entry($start, $end, $user);
        $this->store->save($entry);

        return $entry;
    }
}
