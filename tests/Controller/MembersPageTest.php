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

namespace App\Tests\Controller;

use App\Controller\MemberProfileController;
use App\Domain\Time\TimeContext;
use App\Domain\Workspace\MemberActivity;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\EventListener\MembersTableListener;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\SeatLimitedFeatureGate;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Extension\MemberActivityExtension;
use Iterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The members page: the platform's table with SolidTrack's columns and actions, the invitation
 * flow with the seat limit, and the rule that an admin never acts on an owner.
 */
#[CoversClass(MemberProfileController::class)]
#[CoversClass(MembersTableListener::class)]
#[CoversClass(MemberActivity::class)]
#[CoversClass(MemberActivityExtension::class)]
final class MembersPageTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private KernelBrowser $browser;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace('Acme');
    }

    protected function tearDown(): void
    {
        SeatLimitedFeatureGate::reset();
        parent::tearDown();
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function managers(): Iterator
    {
        yield 'owner' => ['owner'];
        yield 'admin' => ['admin'];
    }

    #[DataProvider('managers')]
    public function testTheTableShowsRoleCapacityHoursLastEntryAndStatus(string $role): void
    {
        $actor = $this->createMember($this->workspace, workspaceRole: $role);
        $worker = $this->createMember($this->workspace);
        $worker->setFirstName('Wanda')
            ->setLastName('Worker');
        $this->entityManager()
            ->flush();
        $this->entryThisWeek($worker, hours: 2);
        $this->loginAs($this->browser, $actor);

        $this->browser->request('GET', '/settings/members');

        self::assertResponseIsSuccessful();
        foreach (['Role', 'Status', 'Capacity', 'This week', 'Last entry', 'Has access'] as $text) {
            self::assertSelectorTextContains('body', $text);
        }

        // 2 hours this week and the standard 40 hour capacity, in the worker's row.
        $row = $this->rowOf($worker);
        self::assertStringContainsString('2:00', $row);
        self::assertStringContainsString('40:00', $row);
        self::assertStringNotContainsString('No entries yet', $row);
        self::assertSelectorExists('a[href^="/settings/members/"]');
        self::assertSelectorTextContains('body', 'Edit profile');
        self::assertSelectorExists('form[action="/tenant/invitations"]');
    }

    public function testMembersWhoCannotManageAreRefusedTheSettingsPage(): void
    {
        foreach (['manager', 'member'] as $role) {
            $this->loginAs($this->browser, $this->createMember($this->workspace, workspaceRole: $role));

            $this->browser->request('GET', '/settings/members');
            self::assertResponseStatusCodeSame(403, $role);
        }
    }

    public function testThePlatformMembersPageShowsTheSameTableWithoutTheTeamColumnsData(): void
    {
        $worker = $this->createMember($this->workspace);
        $this->entryThisWeek($worker, hours: 3);
        $this->loginAs($this->browser, $worker);

        $this->browser->request('GET', '/tenant/members');

        // A member reads the list, but the hours and capacity of colleagues are for managers.
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Capacity');
        self::assertStringNotContainsString('3:00', $this->rowOf($worker));
        self::assertStringNotContainsString('40:00', $this->rowOf($worker));
        self::assertSelectorNotExists('form[action="/tenant/invitations"]');
    }

    public function testAnAdminInvitesSomeone(): void
    {
        $admin = $this->createMember($this->workspace, workspaceRole: 'admin');
        $this->loginAs($this->browser, $admin);

        $this->invite('new.person@example.test', 'member');

        self::assertResponseRedirects('/tenant/members');
        $this->browser->followRedirect();
        self::assertSelectorExists('.alert-success, .alert');
        self::assertSame(1, $this->invitationCount());
    }

    public function testNoInvitationIsSentWhenThePlanHasNoSeatLeft(): void
    {
        $admin = $this->createMember($this->workspace, workspaceRole: 'admin');
        $this->createMember($this->workspace);
        SeatLimitedFeatureGate::limitSeats(2);
        $this->loginAs($this->browser, $admin);

        $this->browser->request('GET', '/settings/members');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Your plan has no seat left');
        self::assertSelectorNotExists('form[action="/tenant/invitations"]');

        // The server refuses it too, whatever the page showed.
        $this->invite('over.the.limit@example.test', 'member');
        self::assertResponseRedirects('/tenant/members');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('body', 'no seat left');
        self::assertSame(0, $this->invitationCount());
    }

    public function testAMemberCannotInvite(): void
    {
        $this->createMember($this->workspace, workspaceRole: 'owner');
        $member = $this->createMember($this->workspace);
        $this->loginAs($this->browser, $member);

        $this->invite('sneaky@example.test', 'member', fromPage: false);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->invitationCount());
    }

    public function testAnAdminChangesAMembersRoleAndDeactivatesAndReactivatesThem(): void
    {
        $admin = $this->createMember($this->workspace, workspaceRole: 'admin');
        $member = $this->createMember($this->workspace);
        $this->loginAs($this->browser, $admin);
        $token = $this->token();
        $membership = $this->membershipOf($member);

        $this->browser->request('POST', sprintf('/tenant/members/%s/role', $membership->getId()), ['_token' => $token, 'role' => 'manager']);
        self::assertResponseRedirects('/tenant/members');
        self::assertSame('manager', $this->membershipOf($member)->getRole());

        $this->browser->request('POST', sprintf('/tenant/members/%s/deactivate', $membership->getId()), ['_token' => $token]);
        self::assertFalse($this->membershipOf($member)->isActive());

        $this->browser->request('GET', '/settings/members');
        self::assertSelectorTextContains('body', 'Deactivated');

        $this->browser->request('POST', sprintf('/tenant/members/%s/reactivate', $membership->getId()), ['_token' => $token]);
        self::assertTrue($this->membershipOf($member)->isActive());
    }

    public function testAnAdminCannotChangeAnOwner(): void
    {
        $owner = $this->createMember($this->workspace, workspaceRole: 'owner');
        $this->createMember($this->workspace, workspaceRole: 'owner');
        $admin = $this->createMember($this->workspace, workspaceRole: 'admin');
        $this->loginAs($this->browser, $admin);
        $token = $this->token();
        $membership = $this->membershipOf($owner);

        // Neither the page nor the server lets an admin touch an owner.
        self::assertStringNotContainsString(sprintf('/tenant/members/%s/role', $membership->getId()), (string) $this->browser->getResponse()->getContent());

        $this->browser->request('POST', sprintf('/tenant/members/%s/role', $membership->getId()), ['_token' => $token, 'role' => 'member']);
        $this->browser->request('POST', sprintf('/tenant/members/%s/deactivate', $membership->getId()), ['_token' => $token]);
        $this->browser->request('POST', sprintf('/tenant/members/%s/remove', $membership->getId()), ['_token' => $token]);

        $after = $this->membershipOf($owner);
        self::assertSame('owner', $after->getRole());
        self::assertTrue($after->isActive());
    }

    public function testAMemberCannotChangeRoles(): void
    {
        $this->createMember($this->workspace, workspaceRole: 'owner');
        $member = $this->createMember($this->workspace);
        $this->loginAs($this->browser, $member);
        $this->browser->request('GET', '/tenant/members');
        $token = $this->token();

        $this->browser->request('POST', sprintf('/tenant/members/%s/role', $this->membershipOf($member)->getId()), ['_token' => $token, 'role' => 'owner']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('member', $this->membershipOf($member)->getRole());
    }

    public function testAnAdminOfAnotherWorkspaceCannotReachThisOnesMembers(): void
    {
        $victim = $this->createMember($this->workspace);
        $other = $this->createWorkspace('Other');
        $outsider = $this->createMember($other, workspaceRole: 'admin');
        $this->loginAs($this->browser, $outsider);
        $token = $this->token();

        $this->browser->request('POST', sprintf('/tenant/members/%s/deactivate', $this->membershipOf($victim)->getId()), ['_token' => $token]);

        self::assertResponseStatusCodeSame(404);
        self::assertTrue($this->membershipOf($victim)->isActive());

        $this->browser->request('GET', '/settings/members');
        self::assertStringNotContainsString((string) $victim->getEmail(), (string) $this->browser->getResponse()->getContent());
    }

    private function invite(string $email, string $role, bool $fromPage = true): void
    {
        $token = $this->token($fromPage);
        $this->browser->request('POST', '/tenant/invitations', ['_token' => $token, 'email' => $email, 'role' => $role]);
    }

    /**
     * The CSRF token of the members page, read from a form on it.
     */
    private function token(bool $fromPage = true): string
    {
        $crawler = $this->browser->request('GET', '/tenant/members');
        $inputs = $crawler->filter('form[action^="/tenant/members"] input[name="_token"], form[action^="/tenant/invitations"] input[name="_token"]');

        return $fromPage && $inputs->count() > 0 ? (string) $inputs->first()->attr('value') : 'not-a-token';
    }

    private function rowOf(User $user): string
    {
        $crawler = $this->browser->getCrawler();
        $rows = $crawler->filter('tbody tr')->reduce(static fn (Crawler $row): bool => str_contains($row->text(), (string) $user->getEmail()));
        self::assertCount(1, $rows);

        return $rows->text();
    }

    private function membershipOf(User $user): UserTenant
    {
        $this->entityManager()
            ->clear();
        $membership = self::getContainer()->get(TenantManager::class)
            ->runWithoutFilter(fn (): ?object => $this->entityManager()->getRepository(UserTenant::class)->findOneBy(['user' => $user]));
        self::assertInstanceOf(UserTenant::class, $membership);

        return $membership;
    }

    private function invitationCount(): int
    {
        return self::getContainer()->get(TenantManager::class)
            ->runWithoutFilter(fn (): int => $this->entityManager()->getRepository(Invitation::class)->count([]));
    }

    private function entryThisWeek(User $user, int $hours): void
    {
        $project = $this->createProjectIn($this->workspace);
        $this->inWorkspace($this->workspace, function () use ($user, $project, $hours): void {
            $time = self::getContainer()->get(TimeContext::class);
            $start = $time->week()->start->addHour();

            $entry = new TimeEntry();
            $entry->setUser($user)
                ->setProject($project)
                ->setStartedAt($start)
                ->setEndedAt($start->addHours($hours))
                ->setBillable(true)
                ->setStatus(TimeEntryStatus::COMPLETED)
                ->setSource(TimeEntrySource::Manual);
            $this->entityManager()
                ->persist($entry);
            $this->entityManager()
                ->flush();
        });
    }
}
