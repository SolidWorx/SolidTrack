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

namespace App\Tests\Domain\Workspace;

use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Workspace\MemberDeactivation;
use App\Domain\Workspace\MemberLabel;
use App\Entity\TimeEntry;
use App\Enum\TimeEntryStatus;
use App\EventListener\MemberDeactivatedListener;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberManager;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;

#[CoversClass(MemberDeactivation::class)]
#[CoversClass(MemberDeactivatedListener::class)]
#[CoversClass(MemberLabel::class)]
final class MemberDeactivationTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    public function testDeactivatingStopsTheRunningTimerAndKeepsTheHistory(): void
    {
        self::bootKernel();
        $workspace = $this->createWorkspace();
        $owner = $this->createMember($workspace, workspaceRole: 'owner');
        $member = $this->createMember($workspace);
        $project = $this->createProjectIn($workspace);
        $done = $this->createCompletedEntryIn($workspace, $member, $project);
        $running = $this->createRunningEntryIn($workspace, $member, $project);
        $this->enterWorkspace($workspace);

        $manager = self::getContainer()->get(MemberManager::class);
        $manager->deactivate($this->membershipOf($member), $owner);

        $membership = $this->membershipOf($member);
        self::assertFalse($membership->isActive());

        $this->entityManager()
            ->clear();
        $stopped = $this->entityManager()
            ->find(TimeEntry::class, $running->getId());
        self::assertInstanceOf(TimeEntry::class, $stopped);
        self::assertSame(TimeEntryStatus::COMPLETED, $stopped->getStatus());
        self::assertSame($membership->getDeactivatedAt()?->getTimestamp(), $stopped->getEndedAt()?->getTimestamp());
        self::assertNotNull($stopped->getDurationSeconds());

        $history = $this->entityManager()
            ->find(TimeEntry::class, $done->getId());
        self::assertInstanceOf(TimeEntry::class, $history);
        self::assertSame(TimeEntryStatus::COMPLETED, $history->getStatus());
        self::assertSame($member->getId()->toRfc4122(), $history->getUser()?->getId()->toRfc4122());
    }

    public function testADeactivatedMemberStillAppearsInReportsWithALabel(): void
    {
        self::bootKernel();
        $workspace = $this->createWorkspace();
        $owner = $this->createMember($workspace, workspaceRole: 'owner');
        $member = $this->createMember($workspace);
        $member->setFirstName('Dana')->setLastName('Lee');
        $this->createCompletedEntryIn($workspace, $member, $this->createProjectIn($workspace));
        $this->enterWorkspace($workspace);

        $labels = self::getContainer()->get(MemberLabel::class);
        self::assertSame('Dana Lee', $labels->label($member));

        self::getContainer()->get(MemberManager::class)
            ->deactivate($this->membershipOf($member), $owner);
        $labels->reset();

        self::assertSame('Dana Lee (deactivated)', $labels->label($member));
        self::assertNotSame('', $labels->label($owner));
        self::assertStringNotContainsString('deactivated', $labels->label($owner));

        $totals = self::getContainer()->get(ReportQuery::class)
            ->totals(new ReportScope($member), \App\Domain\Report\ReportDimension::Project);
        self::assertNotSame([], $totals);
    }

    public function testADeactivatedMemberCannotEnterTheWorkspaceUntilReactivated(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $owner = $this->createMember($workspace, workspaceRole: 'owner');
        $member = $this->createMember($workspace);

        self::getContainer()->get(MemberManager::class)
            ->deactivate($this->membershipOf($member), $owner);

        $this->loginAs($browser, $member);
        $browser->request('GET', '/projects/');
        self::assertFalse($browser->getResponse()->isSuccessful(), 'A deactivated member must not reach the workspace.');

        self::getContainer()->get(MemberManager::class)
            ->reactivate($this->membershipOf($member), $owner);

        $this->loginAs($browser, $member);
        $browser->request('GET', '/projects/');
        self::assertResponseIsSuccessful();
    }

    private function membershipOf(\App\Entity\User $user): UserTenant
    {
        $membership = self::getContainer()->get(TenantManager::class)
            ->runWithoutFilter(fn (): ?object => $this->entityManager()->getRepository(UserTenant::class)->findOneBy(['user' => $user]));
        self::assertInstanceOf(UserTenant::class, $membership);

        return $membership;
    }
}
