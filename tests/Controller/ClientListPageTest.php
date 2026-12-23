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

use App\Entity\Client;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\App\Twig\Components\ClientList::class)]
final class ClientListPageTest extends WorkspaceTestCase
{
    public function testListShowsClient(): void
    {
        $client = static::createClient();
        $em = $this->entityManager();
        $workspace = $this->createWorkspace();

        $user = $this->createMember($workspace);

        $this->inWorkspace($workspace, function () use ($em): void {
            $clientEntity = new Client();
            $clientEntity->setName('Globex Corp')
                ->setCurrency('USD');
            $em->persist($clientEntity);
            $em->flush();
        });

        $this->loginAs($client, $user);
        $client->request('GET', '/clients/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Globex Corp');
        self::assertSelectorTextContains('body', 'Last activity');
    }
}
