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

use App\Controller\ClientController;
use App\Controller\Dashboard;
use App\Controller\ProjectController;
use App\Controller\ReportController;
use App\Controller\TagController;
use App\Entity\Project;
use App\Entity\WorkspaceSettings;
use App\Repository\WorkspaceSettingsRepository;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Iterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * What each role can open and do on clients, projects, tags and reports, and what the pages show:
 * rates and amounts are checked in the HTML, not only in the controller.
 */
#[CoversClass(ClientController::class)]
#[CoversClass(ProjectController::class)]
#[CoversClass(TagController::class)]
#[CoversClass(ReportController::class)]
#[CoversClass(Dashboard::class)]
final class RoleAccessTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private const string RATE = '137.25';

    /**
     * @return Iterator<string, array{string, bool}>
     */
    public static function managingRoles(): Iterator
    {
        yield 'owner' => ['owner', true];
        yield 'admin' => ['admin', true];
        yield 'manager' => ['manager', false];
        yield 'member' => ['member', false];
    }

    #[DataProvider('managingRoles')]
    public function testClients(string $role, bool $manages): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $client = $this->createClientIn($workspace);
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: $role));

        $browser->request('GET', '/clients/');
        self::assertResponseIsSuccessful();
        foreach (['a[href="/clients/new"]', sprintf('a[href="/clients/%s/edit"]', $client->getId())] as $selector) {
            $manages ? self::assertSelectorExists($selector) : self::assertSelectorNotExists($selector);
        }

        $this->assertAllowed($manages, $browser, 'GET', '/clients/new');
        $this->assertAllowed($manages, $browser, 'GET', sprintf('/clients/%s/edit', $client->getId()));
        $this->assertAllowed($manages, $browser, 'POST', sprintf('/clients/%s/archive', $client->getId()));
        $this->assertAllowed($manages, $browser, 'POST', sprintf('/clients/%s/delete', $client->getId()));
    }

    #[DataProvider('managingRoles')]
    public function testProjects(string $role, bool $manages): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $project = $this->createProjectIn($workspace);
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: $role));

        $browser->request('GET', '/projects/');
        self::assertResponseIsSuccessful();
        $browser->request('GET', '/projects/' . $project->getId());
        self::assertResponseIsSuccessful();

        $this->assertAllowed($manages, $browser, 'GET', '/projects/new');
        $this->assertAllowed($manages, $browser, 'GET', sprintf('/projects/%s/edit', $project->getId()));
        $this->assertAllowed($manages, $browser, 'POST', sprintf('/projects/%s/archive', $project->getId()));
        $this->assertAllowed($manages, $browser, 'POST', sprintf('/projects/%s/restore', $project->getId()));
        $this->assertAllowed($manages, $browser, 'POST', sprintf('/projects/%s/delete', $project->getId()));
    }

    #[DataProvider('managingRoles')]
    public function testTags(string $role, bool $manages): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $tag = $this->createTagIn($workspace, 'urgent');
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: $role));

        $browser->request('GET', '/tags/');
        self::assertResponseIsSuccessful();

        $this->assertAllowed($manages, $browser, 'GET', sprintf('/tags/%s/edit', $tag->getId()));
        $this->assertAllowed($manages, $browser, 'POST', sprintf('/tags/%s/archive', $tag->getId()));
        $this->assertAllowed($manages, $browser, 'POST', sprintf('/tags/%s/delete', $tag->getId()));
    }

    /**
     * @return Iterator<string, array{string, bool, bool}>
     */
    public static function tagCreation(): Iterator
    {
        yield 'owner, setting on' => ['owner', true, true];
        yield 'admin, setting on' => ['admin', true, true];
        yield 'manager, setting on' => ['manager', true, true];
        yield 'member, setting on' => ['member', true, true];
        yield 'owner, setting off' => ['owner', false, true];
        yield 'admin, setting off' => ['admin', false, true];
        yield 'manager, setting off' => ['manager', false, false];
        yield 'member, setting off' => ['member', false, false];
    }

    #[DataProvider('tagCreation')]
    public function testCreatingTagsFollowsTheWorkspaceSetting(string $role, bool $setting, bool $allowed): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $this->settingsOf($workspace)
            ->setMembersCreateTags($setting);
        $this->entityManager()
            ->flush();
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: $role));

        $browser->request('GET', '/tags/');
        $allowed ? self::assertSelectorExists('a[href="/tags/new"]') : self::assertSelectorNotExists('a[href="/tags/new"]');

        $this->assertAllowed($allowed, $browser, 'GET', '/tags/new');
    }

    public function testAMemberCreatesATagWhenTheWorkspaceAllowsIt(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $this->loginAs($browser, $this->createMember($workspace));

        $browser->request('GET', '/tags/new');
        $browser->submitForm('Save', ['tag[name]' => 'from-a-member']);

        self::assertResponseRedirects('/tags/');
    }

    #[DataProvider('everyRole')]
    public function testEveryRoleOpensItsOwnDashboardAndReports(string $role): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: $role));

        $browser->request('GET', '/dashboard');
        self::assertResponseIsSuccessful();
        $browser->request('GET', '/reports');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/reports"]');
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function everyRole(): Iterator
    {
        yield 'owner' => ['owner'];
        yield 'admin' => ['admin'];
        yield 'manager' => ['manager'];
        yield 'member' => ['member'];
    }

    public function testADeactivatedMemberIsRefusedEverywhere(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $project = $this->createProjectIn($workspace);
        $admin = $this->createMember($workspace, workspaceRole: 'admin');
        $membership = $this->entityManager()
            ->getRepository(UserTenant::class)
            ->findOneBy(['user' => $admin]);
        self::assertNotNull($membership);
        $membership->deactivate();
        $this->entityManager()
            ->flush();
        $this->loginAs($browser, $admin);

        foreach (['/clients/', '/projects/', '/projects/' . $project->getId(), '/tags/', '/reports', '/settings/workspace'] as $url) {
            $browser->request('GET', $url);
            // Sent to onboarding by the platform, or refused: never the page.
            self::assertFalse($browser->getResponse()->isSuccessful(), $url);
        }
    }

    #[DataProvider('visibleMoney')]
    public function testOwnersAndAdminsSeeRatesAndAmountsEverywhere(string $role): void
    {
        [$browser] = $this->amountsScenario($role);

        foreach (['/projects/', '/projects/%s'] as $url) {
            $crawler = $browser->request('GET', sprintf($url, $this->lastProject->getId()));
            self::assertResponseIsSuccessful($role . ' ' . $url);
            self::assertStringContainsString('137.25', $crawler->html(), $role . ' sees the rate on ' . $url);
        }

        $browser->request('GET', '/projects/');
        self::assertSelectorExists('th:contains("Rate")');
        self::assertSelectorExists('th:contains("Earned")');
        $browser->request('GET', '/clients/');
        self::assertSelectorExists('th:contains("Earned")');
        $browser->request('GET', '/reports');
        self::assertSelectorTextContains('body', 'Amount');
        $browser->request('GET', '/dashboard');
        self::assertSelectorTextContains('body', 'Earnings');
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function visibleMoney(): Iterator
    {
        yield 'owner' => ['owner'];
        yield 'admin' => ['admin'];
    }

    #[DataProvider('hiddenMoney')]
    public function testRatesAndAmountsAreNotInTheHtmlForRolesThatCannotSeeThem(string $role): void
    {
        [$browser] = $this->amountsScenario($role);

        foreach (['/projects/', '/projects/%s', '/clients/', '/reports', '/reports?type=detailed', '/dashboard'] as $url) {
            $crawler = $browser->request('GET', sprintf($url, $this->lastProject->getId()));
            self::assertResponseIsSuccessful($role . ' ' . $url);
            $html = $crawler->html();
            self::assertStringNotContainsString('137.25', $html, $role . ' ' . $url . ' shows the rate');
            self::assertStringNotContainsString('No rate set', $html, $role . ' ' . $url);
            self::assertSelectorNotExists('th:contains("Rate")');
            self::assertSelectorNotExists('th:contains("Earned")');
            self::assertSelectorNotExists('th:contains("Amount")');
            self::assertSelectorNotExists('.st-inline-edit');
        }

        $browser->request('GET', '/dashboard');
        self::assertSelectorTextNotContains('body', 'Earnings');
        $browser->request('GET', '/reports');
        self::assertSelectorTextNotContains('body', 'Amount');
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function hiddenMoney(): Iterator
    {
        yield 'manager' => ['manager'];
        yield 'member' => ['member'];
    }

    public function testMembersSeeTheAmountsOnTheirOwnTimeWhenTheWorkspaceAllowsItButNeverARate(): void
    {
        [$browser] = $this->amountsScenario('member', ownAmounts: true);

        $browser->request('GET', '/reports');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Amount');
        self::assertSelectorTextContains('body', '$');

        $browser->request('GET', '/projects/' . $this->lastProject->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Earned');
        // The hourly rate itself stays hidden, and so does the control that edits it.
        self::assertSelectorNotExists('.st-inline-edit');
        self::assertStringNotContainsString('/ hour', (string) $browser->getResponse()->getContent());

        $browser->request('GET', '/projects/');
        self::assertSelectorNotExists('th:contains("Rate")');
        self::assertSelectorExists('th:contains("Earned")');
    }

    private Project $lastProject;

    /**
     * A workspace with a project at $137.25 an hour and two hours of billable time by the person
     * who signs in, so every page has an amount to show or to hide.
     *
     * @return array{KernelBrowser, Tenant}
     */
    private function amountsScenario(string $role, bool $ownAmounts = false): array
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace('Money ' . $role);
        $this->settingsOf($workspace)
            ->setMembersSeeOwnAmounts($ownAmounts);
        $user = $this->createMember($workspace, workspaceRole: $role);
        $project = $this->createProjectIn($workspace);
        $project->setRate(Money::of(self::RATE, $project->getCurrency()));
        $this->entityManager()
            ->flush();
        $this->createCompletedEntryIn($workspace, $user, $project);
        $this->loginAs($browser, $user);
        $this->lastProject = $project;

        return [$browser, $workspace];
    }

    private function settingsOf(Tenant $workspace): WorkspaceSettings
    {
        $settings = self::getContainer()->get(TenantManager::class)
            ->runWithoutFilter(static fn (): ?WorkspaceSettings => self::getContainer()->get(WorkspaceSettingsRepository::class)
                ->findForTenant($workspace->getId()));
        self::assertInstanceOf(WorkspaceSettings::class, $settings);

        return $settings;
    }

    private function assertAllowed(bool $allowed, KernelBrowser $browser, string $method, string $url): void
    {
        $browser->request($method, $url);

        if (! $allowed) {
            self::assertResponseStatusCodeSame(403, $method . ' ' . $url);

            return;
        }

        self::assertNotSame(403, $browser->getResponse()->getStatusCode(), $method . ' ' . $url);
    }
}
