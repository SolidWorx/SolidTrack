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
use App\Entity\Client;
use App\Entity\WorkspaceSettings;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * A new client starts in the workspace's currency, and its currency is always set.
 */
#[CoversClass(ClientController::class)]
final class ClientCreationPageTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private KernelBrowser $browser;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace('Acme Workspace');
        $this->inWorkspace($this->workspace, function (): void {
            $settings = $this->entityManager()->getRepository(WorkspaceSettings::class)->findOneBy([]);
            self::assertNotNull($settings);
            $settings->setCurrency('ZAR');
            $this->entityManager()->flush();
        });
    }

    public function testTheCurrencyStartsAsTheWorkspacesAndIsStored(): void
    {
        $this->loginAs($this->browser, $this->createMember($this->workspace, workspaceRole: 'owner'));

        $crawler = $this->browser->request('GET', '/clients/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Save')->form();
        self::assertSame('ZAR', $form->getValues()['client[currency]']);

        $form['client[name]'] = 'Globex';
        $this->browser->submit($form);

        self::assertResponseRedirects('/clients/');
        $this->entityManager()->clear();
        $client = $this->inWorkspace($this->workspace, fn (): Client => $this->entityManager()->getRepository(Client::class)->findOneBy(['name' => 'Globex']) ?? self::fail('Not saved.'));
        self::assertSame('ZAR', $client->getCurrency());
    }

    public function testAClientWithoutANameIsRejected(): void
    {
        $this->loginAs($this->browser, $this->createMember($this->workspace, workspaceRole: 'owner'));

        $crawler = $this->browser->request('GET', '/clients/new');
        $this->browser->submit($crawler->selectButton('Save')->form(['client[name]' => '']));

        self::assertResponseIsUnprocessable();
    }

    public function testAMemberCannotCreateAClient(): void
    {
        $this->loginAs($this->browser, $this->createMember($this->workspace));

        $this->browser->request('GET', '/clients/new');
        self::assertResponseStatusCodeSame(403);

        $this->browser->request('POST', '/clients/new', ['client' => ['name' => 'Sneaky']]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheClientsOfAnotherWorkspaceAreNotListed(): void
    {
        $this->createClientIn($this->workspace, 'Secret Client');

        $this->assertNotVisibleFromOtherWorkspace($this->browser, '/clients/', 'Secret Client');
    }
}
