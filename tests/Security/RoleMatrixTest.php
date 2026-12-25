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

namespace App\Tests\Security;

use App\Domain\Workspace\WorkspaceContext;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Repository\ProjectMemberRepository;
use App\Security\ClientVoter;
use App\Security\ProjectManagerLookup;
use App\Security\ProjectVoter;
use App\Security\RateVisibilityVoter;
use App\Security\ReportVoter;
use App\Security\TagVoter;
use App\Security\TimeEntryVoter;
use App\Security\WorkspaceAccess;
use App\Security\WorkspaceVoter;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Every cell of the role matrix, asked of the voters directly: each role, the project manager
 * elevation through {@see ProjectManagerLookup}, each workspace toggle on and off, and the people who
 * are not (or no longer) members.
 */
#[CoversClass(WorkspaceVoter::class)]
#[CoversClass(ClientVoter::class)]
#[CoversClass(ProjectVoter::class)]
#[CoversClass(TagVoter::class)]
#[CoversClass(TimeEntryVoter::class)]
#[CoversClass(ReportVoter::class)]
#[CoversClass(RateVisibilityVoter::class)]
#[CoversClass(WorkspaceAccess::class)]
final class RoleMatrixTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private const array ROLES = ['owner', 'admin', 'manager', 'member'];

    private Tenant $workspace;

    /**
     * @var array<string, User>
     */
    private array $people = [];

    private User $outsider;

    private Project $project;

    private Project $otherProject;

    private FakeProjectManagers $managers;

    protected function setUp(): void
    {
        static::createClient();
        $this->workspace = $this->createWorkspace();
        foreach (self::ROLES as $role) {
            $this->people[$role] = $this->createMember($this->workspace, workspaceRole: $role);
        }

        $this->outsider = $this->createMember($this->createWorkspace('Elsewhere'), workspaceRole: 'owner');
        $this->project = $this->createProjectIn($this->workspace, 'Managed');
        $this->otherProject = $this->createProjectIn($this->workspace, 'Other', $this->createClientIn($this->workspace, 'Globex'));
        $this->managers = new FakeProjectManagers();
        $this->enterWorkspace($this->workspace);
    }

    /**
     * @return iterable<string, array{string, array{bool, bool, bool, bool}}>
     */
    public static function workspaceMatrix(): iterable
    {
        yield 'settings' => [WorkspaceVoter::SETTINGS, [true, true, false, false]];
        yield 'manage members' => [WorkspaceVoter::MANAGE_MEMBERS, [true, true, false, false]];
        yield 'lock date' => [WorkspaceVoter::LOCK, [true, true, false, false]];
        yield 'hand off without a project' => [WorkspaceVoter::HAND_OFF, [true, true, false, false]];
        yield 'billing' => [WorkspaceVoter::BILLING, [true, false, false, false]];
        yield 'delete workspace' => [WorkspaceVoter::DELETE, [true, false, false, false]];
        yield 'transfer ownership' => [WorkspaceVoter::TRANSFER_OWNERSHIP, [true, false, false, false]];
    }

    /**
     * @param array{bool, bool, bool, bool} $expected owner, admin, manager, member
     */
    #[DataProvider('workspaceMatrix')]
    public function testTheWorkspaceRows(string $attribute, array $expected): void
    {
        $this->assertRoles($expected, $attribute, null);
    }

    /**
     * @return iterable<string, array{string, array{bool, bool, bool, bool}}>
     */
    public static function clientMatrix(): iterable
    {
        yield 'view' => [ClientVoter::VIEW, [true, true, true, true]];
        yield 'create' => [ClientVoter::CREATE, [true, true, false, false]];
        yield 'edit' => [ClientVoter::EDIT, [true, true, false, false]];
        yield 'archive' => [ClientVoter::ARCHIVE, [true, true, false, false]];
        yield 'delete' => [ClientVoter::DELETE, [true, true, false, false]];
    }

    /**
     * @param array{bool, bool, bool, bool} $expected
     */
    #[DataProvider('clientMatrix')]
    public function testTheClientRows(string $attribute, array $expected): void
    {
        $client = $this->project->getClient();
        self::assertInstanceOf(Client::class, $client);

        $this->assertRoles($expected, $attribute, $client);
    }

    /**
     * @return iterable<string, array{string, array{bool, bool, bool, bool}}>
     */
    public static function projectMatrix(): iterable
    {
        yield 'view' => [ProjectVoter::VIEW, [true, true, true, true]];
        yield 'create' => [ProjectVoter::CREATE, [true, true, false, false]];
        yield 'edit' => [ProjectVoter::EDIT, [true, true, false, false]];
        yield 'archive' => [ProjectVoter::ARCHIVE, [true, true, false, false]];
        yield 'delete' => [ProjectVoter::DELETE, [true, true, false, false]];
        yield 'manage tasks, not managing the project' => [ProjectVoter::MANAGE_TASKS, [true, true, false, false]];
    }

    /**
     * @param array{bool, bool, bool, bool} $expected
     */
    #[DataProvider('projectMatrix')]
    public function testTheProjectRows(string $attribute, array $expected): void
    {
        $this->assertRoles($expected, $attribute, $this->project);
    }

    /**
     * @return iterable<string, array{string, array{bool, bool, bool, bool}}>
     */
    public static function tagMatrix(): iterable
    {
        yield 'view' => [TagVoter::VIEW, [true, true, true, true]];
        yield 'edit' => [TagVoter::EDIT, [true, true, false, false]];
        yield 'archive' => [TagVoter::ARCHIVE, [true, true, false, false]];
        yield 'delete' => [TagVoter::DELETE, [true, true, false, false]];
    }

    /**
     * @param array{bool, bool, bool, bool} $expected
     */
    #[DataProvider('tagMatrix')]
    public function testTheTagRows(string $attribute, array $expected): void
    {
        $this->assertRoles($expected, $attribute, $this->tag());
    }

    public function testCreatingTagsFollowsTheWorkspaceSetting(): void
    {
        // On by default.
        $this->assertRoles([true, true, true, true], TagVoter::CREATE, null);

        $this->settings()
            ->setMembersCreateTags(false);
        $this->entityManager()
            ->flush();

        $this->assertRoles([true, true, false, false], TagVoter::CREATE, null);
    }

    public function testReportsAreOwnForEveryoneAndTeamOnlyForOwnersAndAdmins(): void
    {
        $this->assertRoles([true, true, true, true], ReportVoter::VIEW_OWN, null);
        $this->assertRoles([true, true, false, false], ReportVoter::VIEW_TEAM, null);
        $this->assertRoles([true, true, false, false], ReportVoter::VIEW_TEAM, $this->project);
    }

    public function testTheOtherPeoplesTimeBelongsToOwnersAndAdmins(): void
    {
        $entry = $this->createCompletedEntryIn($this->workspace, $this->people['member'], $this->project);

        // Everybody sees and edits their own time; the member is the author here.
        self::assertTrue($this->can($this->people['member'], TimeEntryVoter::VIEW, $entry));
        self::assertTrue($this->can($this->people['member'], TimeEntryVoter::EDIT, $entry));

        foreach ([['owner', true], ['admin', true], ['manager', false]] as [$role, $allowed]) {
            self::assertSame($allowed, $this->can($this->people[$role], TimeEntryVoter::VIEW, $entry), $role . ' views');
            self::assertSame($allowed, $this->can($this->people[$role], TimeEntryVoter::EDIT, $entry), $role . ' edits');
        }

        $own = $this->createCompletedEntryIn($this->workspace, $this->people['manager'], $this->project);
        self::assertTrue($this->can($this->people['manager'], TimeEntryVoter::EDIT, $own));
        self::assertFalse($this->can($this->people['member'], TimeEntryVoter::VIEW, $own));
        self::assertFalse($this->can($this->people['member'], TimeEntryVoter::EDIT, $own));
    }

    public function testLockedEntriesOnlyChangeForOwnersAndAdmins(): void
    {
        $entry = $this->createCompletedEntryIn($this->workspace, $this->people['member'], $this->project);

        $this->assertRoles([true, true, false, false], TimeEntryVoter::EDIT_LOCKED, $entry);
    }

    public function testAProjectManagerGetsTheManagerColumnOnThatProjectOnly(): void
    {
        foreach (['manager', 'member'] as $role) {
            $person = $this->people[$role];
            $this->managers->add($person, $this->project);
            $entry = $this->createCompletedEntryIn($this->workspace, $this->people['admin'], $this->project);
            $elsewhere = $this->createCompletedEntryIn($this->workspace, $this->people['admin'], $this->otherProject);

            self::assertTrue($this->can($person, ProjectVoter::MANAGE_TASKS, $this->project), $role . ' manages tasks');
            self::assertFalse($this->can($person, ProjectVoter::MANAGE_TASKS, $this->otherProject), $role . ' on another project');
            self::assertFalse($this->can($person, ProjectVoter::EDIT, $this->project), $role . ' still cannot edit the project');
            self::assertTrue($this->can($person, TimeEntryVoter::VIEW, $entry), $role . ' sees time');
            self::assertTrue($this->can($person, TimeEntryVoter::EDIT, $entry), $role . ' edits time');
            self::assertFalse($this->can($person, TimeEntryVoter::EDIT, $elsewhere), $role . ' on other time');
            self::assertFalse($this->can($person, TimeEntryVoter::EDIT_LOCKED, $entry), $role . ' cannot edit locked time');
            self::assertTrue($this->can($person, ReportVoter::VIEW_TEAM, $this->project), $role . ' team report of the project');
            self::assertFalse($this->can($person, ReportVoter::VIEW_TEAM, $this->otherProject), $role . ' team report elsewhere');
            self::assertFalse($this->can($person, ReportVoter::VIEW_TEAM, null), $role . ' workspace-wide team report');
            self::assertFalse($this->can($person, WorkspaceVoter::SETTINGS, null), $role . ' settings');
        }
    }

    public function testHandOffForManagersFollowsTheSetting(): void
    {
        $manager = $this->people['manager'];
        $this->managers->add($manager, $this->project);

        // Off by default.
        self::assertFalse($this->can($manager, WorkspaceVoter::HAND_OFF, $this->project));
        self::assertTrue($this->can($this->people['admin'], WorkspaceVoter::HAND_OFF, $this->project));

        $this->settings()
            ->setManagersHandOff(true);
        $this->entityManager()
            ->flush();

        self::assertTrue($this->can($manager, WorkspaceVoter::HAND_OFF, $this->project));
        self::assertFalse($this->can($manager, WorkspaceVoter::HAND_OFF, $this->otherProject));
        self::assertFalse($this->can($this->people['member'], WorkspaceVoter::HAND_OFF, $this->project));
    }

    public function testRatesAreForOwnersAndAdminsAndManagersOfTheProject(): void
    {
        $this->assertRoles([true, true, false, false], RateVisibilityVoter::RATE, $this->project);
        $this->assertRoles([true, true, false, false], RateVisibilityVoter::RATE, null);

        $this->managers->add($this->people['manager'], $this->project);
        $this->managers->add($this->people['member'], $this->project);

        foreach (['manager', 'member'] as $role) {
            // On by default.
            self::assertTrue($this->can($this->people[$role], RateVisibilityVoter::RATE, $this->project), $role);
            self::assertFalse($this->can($this->people[$role], RateVisibilityVoter::RATE, $this->otherProject), $role);
        }

        $this->settings()
            ->setManagersSeeRates(false);
        $this->entityManager()
            ->flush();

        $this->assertRoles([true, true, false, false], RateVisibilityVoter::RATE, $this->project);
    }

    public function testAmountsOnOwnEntriesFollowTheSetting(): void
    {
        $mine = $this->createCompletedEntryIn($this->workspace, $this->people['member'], $this->project);
        $theirs = $this->createCompletedEntryIn($this->workspace, $this->people['admin'], $this->project);

        // Off by default: only owners and admins see amounts.
        $this->assertRoles([true, true, false, false], RateVisibilityVoter::AMOUNT, $mine);
        $this->assertRoles([true, true, false, false], RateVisibilityVoter::AMOUNT, null);
        $this->assertRoles([true, true, false, false], RateVisibilityVoter::AMOUNT, $this->project);

        $this->settings()
            ->setMembersSeeOwnAmounts(true);
        $this->entityManager()
            ->flush();

        // On: anyone sees the amounts of their own time, never of someone else's.
        self::assertTrue($this->can($this->people['member'], RateVisibilityVoter::AMOUNT, $mine));
        self::assertFalse($this->can($this->people['member'], RateVisibilityVoter::AMOUNT, $theirs));
        self::assertTrue($this->can($this->people['member'], RateVisibilityVoter::AMOUNT, null));
        self::assertTrue($this->can($this->people['manager'], RateVisibilityVoter::AMOUNT, $this->project));
        // ... but never a rate.
        self::assertFalse($this->can($this->people['member'], RateVisibilityVoter::RATE, $this->project));
    }

    public function testAProjectManagerSeesAmountsOnTheProjectWithTheRatesSetting(): void
    {
        $theirs = $this->createCompletedEntryIn($this->workspace, $this->people['admin'], $this->project);
        $this->managers->add($this->people['manager'], $this->project);

        self::assertTrue($this->can($this->people['manager'], RateVisibilityVoter::AMOUNT, $theirs));

        $this->settings()
            ->setManagersSeeRates(false);
        $this->entityManager()
            ->flush();

        self::assertFalse($this->can($this->people['manager'], RateVisibilityVoter::AMOUNT, $theirs));
    }

    public function testSomeoneWhoIsNotAMemberIsRefusedEverything(): void
    {
        $entry = $this->createCompletedEntryIn($this->workspace, $this->people['member'], $this->project);
        $this->managers->add($this->outsider, $this->project);

        foreach ($this->everyCheck($entry) as [$attribute, $subject]) {
            self::assertFalse($this->can($this->outsider, $attribute, $subject), $attribute);
        }
    }

    public function testADeactivatedMemberIsRefusedEverything(): void
    {
        $entry = $this->createCompletedEntryIn($this->workspace, $this->people['member'], $this->project);
        $this->managers->add($this->people['admin'], $this->project);
        $membership = $this->entityManager()
            ->getRepository(UserTenant::class)
            ->findOneBy(['user' => $this->people['admin'], 'tenant' => $this->workspace]);
        self::assertInstanceOf(UserTenant::class, $membership);
        $membership->deactivate();
        $this->entityManager()
            ->flush();

        foreach ($this->everyCheck($entry) as [$attribute, $subject]) {
            self::assertFalse($this->can($this->people['admin'], $attribute, $subject), $attribute);
        }
    }

    /**
     * @return list<array{string, mixed}>
     */
    private function everyCheck(TimeEntry $entry): array
    {
        $client = $this->project->getClient();

        return [
            [WorkspaceVoter::SETTINGS, null],
            [WorkspaceVoter::HAND_OFF, $this->project],
            [ClientVoter::VIEW, $client],
            [ClientVoter::EDIT, $client],
            [ProjectVoter::VIEW, $this->project],
            [ProjectVoter::MANAGE_TASKS, $this->project],
            [TagVoter::VIEW, null],
            [TagVoter::CREATE, null],
            [TimeEntryVoter::VIEW, $entry],
            [TimeEntryVoter::EDIT, $entry],
            [ReportVoter::VIEW_OWN, null],
            [ReportVoter::VIEW_TEAM, $this->project],
            [RateVisibilityVoter::RATE, $this->project],
            [RateVisibilityVoter::AMOUNT, $entry],
        ];
    }

    /**
     * @param array{bool, bool, bool, bool} $expected owner, admin, manager, member
     */
    private function assertRoles(array $expected, string $attribute, mixed $subject): void
    {
        foreach (self::ROLES as $index => $role) {
            self::assertSame($expected[$index], $this->can($this->people[$role], $attribute, $subject), sprintf('%s on %s', $role, $attribute));
        }
    }

    private function can(User $user, string $attribute, mixed $subject): bool
    {
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        $access = new WorkspaceAccess(
            $this->service(TenantContext::class),
            $this->service(UserTenantRepository::class),
            $this->service(TenantRoleProviderInterface::class),
            $this->service(WorkspaceContext::class),
            $this->managers,
        );

        foreach ($this->voters($access) as $voter) {
            $vote = $voter->vote($token, $subject, [$attribute]);
            if ($vote !== VoterInterface::ACCESS_ABSTAIN) {
                return $vote === VoterInterface::ACCESS_GRANTED;
            }
        }

        self::fail(sprintf('No voter answers %s.', $attribute));
    }

    /**
     * @return list<VoterInterface>
     */
    private function voters(WorkspaceAccess $access): array
    {
        return [
            new WorkspaceVoter($access),
            new ClientVoter($access),
            new ProjectVoter($access, $this->service(ProjectMemberRepository::class)),
            new TagVoter($access),
            new TimeEntryVoter($access),
            new ReportVoter($access),
            new RateVisibilityVoter($access),
        ];
    }

    private function settings(): \App\Entity\WorkspaceSettings
    {
        $settings = $this->service(WorkspaceContext::class)
            ->settings();
        self::assertNotNull($settings);

        return $settings;
    }

    private function tag(): Tag
    {
        return $this->createTagIn($this->workspace, 'billable');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}

final class FakeProjectManagers implements ProjectManagerLookup
{
    /**
     * @var array<string, true>
     */
    private array $pairs = [];

    public function add(User $user, Project $project): void
    {
        $this->pairs[$user->getId() . '|' . $project->getId()] = true;
    }

    #[Override]
    public function manages(User $user, Project $project): bool
    {
        return isset($this->pairs[$user->getId() . '|' . $project->getId()]);
    }
}
