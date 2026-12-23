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

use App\Domain\Seed\DemoWorkspaceSeeder;
use App\Domain\Workspace\WorkspaceContext;
use App\Domain\Workspace\WorkspaceDefaults;
use App\Domain\Workspace\WorkspaceProvisioner;
use App\Domain\Workspace\WorkspaceSetup;
use App\Entity\MemberProfile;
use App\Entity\WorkspaceSettings;
use App\EventListener\InvitationAcceptedListener;
use App\Repository\MemberProfileRepository;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationAcceptedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberManager;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;

#[CoversClass(WorkspaceSetup::class)]
#[CoversClass(WorkspaceContext::class)]
#[CoversClass(WorkspaceProvisioner::class)]
#[CoversClass(InvitationAcceptedListener::class)]
final class WorkspaceSetupTest extends WorkspaceTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testSettingsStartWithTheDefaultsAndAreCreatedOnce(): void
    {
        $workspace = $this->createWorkspace();
        $setup = self::getContainer()->get(WorkspaceSetup::class);

        $first = $setup->ensureSettings($workspace, new WorkspaceDefaults('EUR', 'Europe/Berlin', 2));
        $again = $setup->ensureSettings($workspace, new WorkspaceDefaults('GBP', 'UTC', 1));

        self::assertSame($first, $again);
        self::assertSame('USD', $first->getCurrency(), 'The settings made when the workspace was created stay.');
        self::assertSame(1, $first->getWeekStart());
        self::assertTrue($first->isDefaultBillable());
        self::assertSame(43_200, $first->getPolicyMaxDailySeconds());
        self::assertSame(0, $first->getRounding()->getIntervalSeconds());
    }

    public function testAProfileGetsTheDefaultsAndIsCreatedOnce(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $membership = $this->entityManager()->getRepository(UserTenant::class)->findOneBy(['user' => $member]);
        self::assertInstanceOf(UserTenant::class, $membership);

        $setup = self::getContainer()->get(WorkspaceSetup::class);
        $profile = $setup->ensureProfile($membership);

        self::assertSame($profile, $setup->ensureProfile($membership));
        self::assertSame(144_000, $profile->getCapacitySecondsPerWeek());
        self::assertSame([1, 2, 3, 4, 5], $profile->getWorkingDayList());
        self::assertNull($profile->getDefaultRateMinor());
        self::assertFalse($profile->isDeactivated());
    }

    public function testAWorkspaceIsSoloWithOneActiveMember(): void
    {
        $workspace = $this->createWorkspace();
        $owner = $this->createMember($workspace, workspaceRole: 'owner');
        $member = $this->createMember($workspace);
        $this->enterWorkspace($workspace);
        $context = self::getContainer()->get(WorkspaceContext::class);

        self::assertFalse($context->isSolo());

        $membership = $this->entityManager()->getRepository(UserTenant::class)->findOneBy(['user' => $member]);
        self::assertInstanceOf(UserTenant::class, $membership);
        self::getContainer()->get(MemberManager::class)->deactivate($membership, $owner);

        self::assertTrue($context->isSolo());
        self::assertInstanceOf(WorkspaceSettings::class, $context->settings());
    }

    public function testAnAcceptedInvitationGivesTheNewMemberAProfile(): void
    {
        $workspace = $this->createWorkspace();
        $user = $this->createMember($workspace);
        $em = $this->entityManager();
        $membership = $em->getRepository(UserTenant::class)->findOneBy(['user' => $user]);
        self::assertInstanceOf(UserTenant::class, $membership);
        $existing = $em->getRepository(MemberProfile::class)->findOneBy(['membership' => $membership]);
        self::assertInstanceOf(MemberProfile::class, $existing);
        $em->remove($existing);
        $em->flush();

        $invitation = new Invitation($workspace, 'new@example.test', 'member', str_repeat('a', 64), null, new CarbonImmutable('+1 day'));
        self::getContainer()->get('event_dispatcher')
            ->dispatch(new InvitationAcceptedEvent($invitation, $membership, false));

        $profile = self::getContainer()->get(TenantManager::class)->runAs($workspace, static fn (): ?MemberProfile => self::getContainer()->get(MemberProfileRepository::class)->findForMembership($membership));
        self::assertInstanceOf(MemberProfile::class, $profile);
        self::assertSame(144_000, $profile->getCapacitySecondsPerWeek());
    }

    public function testNoWorkspaceInScopeIsNeverSolo(): void
    {
        self::assertFalse(self::getContainer()->get(WorkspaceContext::class)->isSolo());
        self::assertNotInstanceOf(WorkspaceSettings::class, self::getContainer()->get(WorkspaceContext::class)->settings());
    }

    public function testTheDemoSeedHasOneMemberOfEachRoleWithProfiles(): void
    {
        $seeder = self::getContainer()->get(DemoWorkspaceSeeder::class);
        $seeder->seed(members: 4, weeks: 1);

        $em = $this->entityManager();
        $tenant = $em->getRepository(Tenant::class)->findOneBy(['name' => DemoWorkspaceSeeder::WORKSPACE_NAME]);
        self::assertInstanceOf(Tenant::class, $tenant);

        $roles = [];
        foreach ($em->getRepository(UserTenant::class)->findBy(['tenant' => $tenant]) as $membership) {
            $roles[] = $membership->getRole();
        }

        $profiles = self::getContainer()->get(TenantManager::class)->runAs($tenant, static fn (): array => self::getContainer()->get(MemberProfileRepository::class)->findAll());

        sort($roles);
        self::assertSame(['admin', 'manager', 'member', 'member', 'owner'], $roles);
        self::assertCount(5, $profiles);
        self::assertContainsOnlyInstancesOf(MemberProfile::class, $profiles);
    }
}
