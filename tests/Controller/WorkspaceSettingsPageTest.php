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

use App\Controller\WorkspaceSettingsController;
use App\Entity\WorkspaceSettings;
use App\Enum\EntryMode;
use App\Repository\WorkspaceSettingsRepository;
use App\Tests\Support\WorkspaceTestCase;
use Iterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;

#[CoversClass(WorkspaceSettingsController::class)]
final class WorkspaceSettingsPageTest extends WorkspaceTestCase
{
    #[DataProvider('allowedRoles')]
    public function testOwnersAndAdminsSeeTheSettings(string $role): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: $role));

        $browser->request('GET', '/settings/workspace');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Time entry policies');
        self::assertSelectorTextContains('body', 'only affects clients you create from now on');
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function allowedRoles(): Iterator
    {
        yield 'owner' => ['owner'];
        yield 'admin' => ['admin'];
    }

    #[DataProvider('refusedRoles')]
    public function testManagersAndMembersAreRefused(string $role): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: $role));

        $browser->request('GET', '/settings/workspace');
        self::assertResponseStatusCodeSame(403);

        $browser->request('POST', '/settings/workspace', ['workspace_settings' => ['name' => 'Hijacked']]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheDefaultTasksAreSavedOneNamePerLine(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: 'owner'));

        $crawler = $browser->request('GET', '/settings/workspace');
        self::assertSame('', $crawler->filter('textarea[name="workspace_settings[defaultTasks]"]')->text());

        $browser->submitForm('Save', ['workspace_settings[defaultTasks]' => "Design\r\n  Development \r\n\r\nDesign\r\nMeetings"]);

        self::assertResponseRedirects('/settings/workspace');
        $this->entityManager()->clear();
        self::assertSame(['Design', 'Development', 'Meetings'], $this->settingsOf($workspace)->getDefaultTasks());

        $crawler = $browser->request('GET', '/settings/workspace');
        self::assertSame("Design\nDevelopment\nMeetings", $crawler->filter('textarea[name="workspace_settings[defaultTasks]"]')->getNode(0)?->textContent);
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function refusedRoles(): Iterator
    {
        yield 'manager' => ['manager'];
        yield 'member' => ['member'];
    }

    public function testSavingChangesTheSettingsAndTheWorkspace(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace('Before');
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: 'owner'));

        $browser->request('GET', '/settings/workspace');
        $browser->submitForm('Save', [
            'workspace_settings[name]' => 'After',
            'workspace_settings[currency]' => 'EUR',
            'workspace_settings[timezone]' => 'Africa/Johannesburg',
            'workspace_settings[weekStart]' => '7',
            'workspace_settings[entryMode]' => EntryMode::DurationOnly->value,
            'workspace_settings[defaultRateMinor]' => '85.50',
            'workspace_settings[policyMaxDailySeconds]' => '10:30',
        ]);

        self::assertResponseRedirects('/settings/workspace');

        $this->entityManager()
            ->clear();
        $settings = $this->settingsOf($workspace);
        self::assertSame('EUR', $settings->getCurrency());
        self::assertSame('Africa/Johannesburg', $settings->getTimezone());
        self::assertSame(7, $settings->getWeekStart());
        self::assertSame(EntryMode::DurationOnly, $settings->getEntryMode());
        self::assertSame(8550, $settings->getDefaultRateMinor());
        self::assertSame(37_800, $settings->getPolicyMaxDailySeconds());

        $tenant = $this->entityManager()
            ->find(Tenant::class, $workspace->getId());
        self::assertInstanceOf(Tenant::class, $tenant);
        self::assertSame('After', $tenant->getName());
        self::assertSame('Africa/Johannesburg', $tenant->getTimezone());
    }

    public function testThePermissionTogglesStartAtTheirDefaultsAndAreSaved(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace();
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: 'owner'));

        $settings = $this->settingsOf($workspace);
        self::assertFalse($settings->canMembersSeeOwnAmounts());
        self::assertTrue($settings->canManagersSeeRates());
        self::assertTrue($settings->canMembersCreateTags());
        self::assertFalse($settings->canManagersHandOff());

        $browser->request('GET', '/settings/workspace');
        self::assertSelectorTextContains('body', 'Members can see amounts on their own entries');
        self::assertSelectorTextContains('body', 'Managers can see rates on the projects they manage');
        self::assertSelectorTextContains('body', 'Members can create tags');
        self::assertSelectorTextContains('body', 'Managers can hand off to SolidInvoice');

        $form = $browser->getCrawler()
            ->selectButton('Save')
            ->form();
        $this->checkbox($form, 'membersSeeOwnAmounts')->tick();
        $this->checkbox($form, 'managersSeeRates')->untick();
        $this->checkbox($form, 'membersCreateTags')->untick();
        $this->checkbox($form, 'managersHandOff')->tick();
        $browser->submit($form);
        self::assertResponseRedirects('/settings/workspace');

        $this->entityManager()
            ->clear();
        $settings = $this->settingsOf($workspace);
        self::assertTrue($settings->canMembersSeeOwnAmounts());
        self::assertFalse($settings->canManagersSeeRates());
        self::assertFalse($settings->canMembersCreateTags());
        self::assertTrue($settings->canManagersHandOff());
    }

    public function testInvalidValuesAreRefusedAndNothingIsSaved(): void
    {
        $browser = static::createClient();
        $workspace = $this->createWorkspace('Keep me');
        $this->loginAs($browser, $this->createMember($workspace, workspaceRole: 'admin'));

        $browser->request('GET', '/settings/workspace');
        $browser->submitForm('Save', [
            'workspace_settings[name]' => '',
            'workspace_settings[policyMaxDailySeconds]' => 'a lot',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback, .form-error-message');

        $this->entityManager()
            ->clear();
        $tenant = $this->entityManager()
            ->find(Tenant::class, $workspace->getId());
        self::assertInstanceOf(Tenant::class, $tenant);
        self::assertSame('Keep me', $tenant->getName());
        self::assertSame(43_200, $this->settingsOf($workspace)->getPolicyMaxDailySeconds());
    }

    public function testAnAdminOfAnotherWorkspaceChangesOnlyTheirOwnSettings(): void
    {
        $browser = static::createClient();
        $workspaceA = $this->createWorkspace('A');
        $workspaceB = $this->createWorkspace('B');
        $this->loginAs($browser, $this->createMember($workspaceB, workspaceRole: 'admin'));

        $browser->request('GET', '/settings/workspace');
        $browser->submitForm('Save', [
            'workspace_settings[name]' => 'B renamed',
            'workspace_settings[currency]' => 'GBP',
        ]);
        self::assertResponseRedirects();

        $this->entityManager()
            ->clear();
        self::assertSame('USD', $this->settingsOf($workspaceA)->getCurrency());
        self::assertSame('GBP', $this->settingsOf($workspaceB)->getCurrency());
        self::assertSame('A', $this->entityManager()->find(Tenant::class, $workspaceA->getId())?->getName());
    }

    private function checkbox(Form $form, string $name): ChoiceFormField
    {
        $field = $form['workspace_settings[' . $name . ']'];
        self::assertInstanceOf(ChoiceFormField::class, $field);

        return $field;
    }

    private function settingsOf(Tenant $workspace): WorkspaceSettings
    {
        $settings = self::getContainer()->get(TenantManager::class)
            ->runWithoutFilter(static fn (): ?WorkspaceSettings => self::getContainer()->get(WorkspaceSettingsRepository::class)
                ->findForTenant($workspace->getId()));
        self::assertInstanceOf(WorkspaceSettings::class, $settings);

        return $settings;
    }
}
