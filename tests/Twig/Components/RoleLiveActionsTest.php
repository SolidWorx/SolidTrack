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

use App\Entity\TimeEntry;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Components\InlineRateEdit;
use App\Twig\Components\UserActivity;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The live actions ask the voters too: people change their own time, owners and admins change anyone's,
 * and only owners and admins change a rate.
 */
#[CoversClass(UserActivity::class)]
#[CoversClass(InlineRateEdit::class)]
final class RoleLiveActionsTest extends WorkspaceTestCase
{
    use InteractsWithLiveComponents;
    use CreatesWorkspaceData;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace();
    }

    private \Symfony\Bundle\FrameworkBundle\KernelBrowser $browser;

    public function testAnAdminChangesAMembersEntry(): void
    {
        $admin = $this->createMember($this->workspace, workspaceRole: 'admin');
        $member = $this->createMember($this->workspace);
        $entry = $this->createCompletedEntryIn($this->workspace, $member, $this->createProjectIn($this->workspace));
        $this->loginAs($this->browser, $admin);

        $this->createLiveComponent('UserActivity')
            ->actingAs($admin)
            ->call('toggleBillable', ['id' => (string) $entry->getId()]);

        self::assertFalse($this->reload($entry)?->isBillable());
    }

    public function testAMemberChangesTheirOwnEntry(): void
    {
        $member = $this->createMember($this->workspace);
        $entry = $this->createCompletedEntryIn($this->workspace, $member, $this->createProjectIn($this->workspace));
        $this->loginAs($this->browser, $member);

        $this->createLiveComponent('UserActivity')
            ->actingAs($member)
            ->call('toggleBillable', ['id' => (string) $entry->getId()]);

        self::assertFalse($this->reload($entry)?->isBillable());
    }

    public function testAManagerWithoutThatProjectCannotChangeAnotherMembersEntry(): void
    {
        $manager = $this->createMember($this->workspace, workspaceRole: 'manager');
        $member = $this->createMember($this->workspace);
        $entry = $this->createCompletedEntryIn($this->workspace, $member, $this->createProjectIn($this->workspace));
        $this->loginAs($this->browser, $manager);

        $this->expectException(AccessDeniedException::class);
        try {
            $this->createLiveComponent('UserActivity')
                ->actingAs($manager)
                ->call('removeItem', ['id' => (string) $entry->getId()]);
        } finally {
            self::assertInstanceOf(TimeEntry::class, $this->reload($entry));
        }
    }

    public function testAMemberCannotEditARate(): void
    {
        $member = $this->createMember($this->workspace);
        $project = $this->createProjectIn($this->workspace);
        $this->loginAs($this->browser, $member);

        $this->expectException(AccessDeniedException::class);
        $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($member)
            ->call('startEdit');
    }

    public function testAnAdminEditsARate(): void
    {
        $admin = $this->createMember($this->workspace, workspaceRole: 'admin');
        $project = $this->createProjectIn($this->workspace);
        $this->loginAs($this->browser, $admin);

        $this->createLiveComponent('InlineRateEdit', ['project' => $project])
            ->actingAs($admin)
            ->call('startEdit')
            ->set('rate', '90')
            ->call('save');

        $this->entityManager()
            ->clear();
        self::assertSame(9000, $this->entityManager()->getRepository($project::class)->find($project->getId())?->getRateMinor());
    }

    private function reload(TimeEntry $entry): ?TimeEntry
    {
        $this->entityManager()
            ->clear();

        return $this->entityManager()
            ->getRepository(TimeEntry::class)
            ->find($entry->getId());
    }
}
