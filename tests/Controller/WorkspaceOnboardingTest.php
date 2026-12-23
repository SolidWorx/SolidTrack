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

use App\Domain\Workspace\PendingWorkspaceDefaults;
use App\Entity\MemberProfile;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use App\EventListener\TenantCreatedListener;
use App\EventListener\TenantOnboardingFormListener;
use App\Repository\WorkspaceSettingsRepository;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;

#[CoversClass(TenantOnboardingFormListener::class)]
#[CoversClass(TenantCreatedListener::class)]
#[CoversClass(PendingWorkspaceDefaults::class)]
final class WorkspaceOnboardingTest extends WorkspaceTestCase
{
    public function testCreatingAWorkspaceStoresCurrencyTimezoneAndWeekStart(): void
    {
        $browser = static::createClient();
        $user = $this->createUserWithoutWorkspace();
        $browser->loginUser($user);

        $browser->request('GET', '/tenant/onboarding');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name$="[currency]"]');
        self::assertSelectorExists('select[name$="[timezone]"][data-controller~="browser-timezone"]');

        $form = $browser->getCrawler()->filter('form button.btn-primary')->form([
            'tenant_onboarding[name]' => 'Fresh Agency',
            'tenant_onboarding[currency]' => 'ZAR',
            'tenant_onboarding[timezone]' => 'Africa/Johannesburg',
            'tenant_onboarding[weekStart]' => '7',
        ]);
        $browser->submit($form);
        self::assertResponseRedirects();

        $em = $this->entityManager();
        $em->clear();
        $tenant = $em->getRepository(Tenant::class)->findOneBy(['name' => 'Fresh Agency']);
        self::assertInstanceOf(Tenant::class, $tenant);

        $manager = self::getContainer()->get(TenantManager::class);
        $settings = $manager->runWithoutFilter(static fn (): ?WorkspaceSettings => self::getContainer()->get(WorkspaceSettingsRepository::class)->findForTenant($tenant->getId()));
        self::assertInstanceOf(WorkspaceSettings::class, $settings);
        self::assertSame('ZAR', $settings->getCurrency());
        self::assertSame('Africa/Johannesburg', $settings->getTimezone());
        self::assertSame(7, $settings->getWeekStart());
        self::assertSame('Africa/Johannesburg', $tenant->getTimezone());

        $membership = $em->getRepository(UserTenant::class)->findOneBy(['tenant' => $tenant]);
        self::assertInstanceOf(UserTenant::class, $membership);
        self::assertSame('owner', $membership->getRole());
        $profiles = $manager->runWithoutFilter(static fn (): array => self::getContainer()->get('doctrine')->getManager()->getRepository(MemberProfile::class)->findBy(['membership' => $membership]));
        self::assertCount(1, $profiles);
    }

    public function testAnInvalidCurrencyIsRefused(): void
    {
        $browser = static::createClient();
        $browser->loginUser($this->createUserWithoutWorkspace());

        $browser->request('GET', '/tenant/onboarding');
        $token = $browser->getCrawler()->filter('input[name="tenant_onboarding[_token]"]')->attr('value');
        $browser->request('POST', '/tenant/onboarding', ['tenant_onboarding' => ['name' => 'Nope', 'currency' => 'XXX-not', 'timezone' => 'UTC', 'weekStart' => '1', '_token' => $token]]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->entityManager()->getRepository(Tenant::class)->findOneBy(['name' => 'Nope']));
    }

    private function createUserWithoutWorkspace(): User
    {
        $user = new User();
        $user->setEmail(sprintf('new-%s@example.test', bin2hex(random_bytes(3))))
            ->setEnabled(true)
            ->setVerified(true)
            ->setRoles(['ROLE_USER']);
        $user->setPassword('hashed');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }
}
