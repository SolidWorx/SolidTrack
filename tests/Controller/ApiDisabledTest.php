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
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversNothing]
final class ApiDisabledTest extends WorkspaceTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function paths(): iterable
    {
        foreach (['/api', '/api/', '/api/docs', '/api/clients', '/api/projects', '/api/tags', '/api/time_entries', '/api/users', '/api/clients/1', '/api/contexts/Client'] as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('paths')]
    public function testAnonymousGetsNoData(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path, server: ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertNoData($client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
    }

    #[DataProvider('paths')]
    public function testLoggedInGetsNoData(string $path): void
    {
        $client = static::createClient();
        $em = $this->entityManager();
        $workspace = $this->createWorkspace();
        $user = $this->createMember($workspace);

        $this->inWorkspace($workspace, function () use ($em): void {
            $entity = new Client();
            $entity->setName('Globex Corp')
                ->setCurrency('USD');
            $em->persist($entity);
            $em->flush();
        });

        $this->loginAs($client, $user);
        $client->request('GET', $path, server: ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertNoData($client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
    }

    #[DataProvider('paths')]
    public function testWritesAreRejected(string $path): void
    {
        $client = static::createClient();
        $workspace = $this->createWorkspace();
        $this->loginAs($client, $this->createMember($workspace));

        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $client->request($method, $path, server: ['CONTENT_TYPE' => 'application/ld+json'], content: '{"name":"x"}');
            self::assertContains($client->getResponse()->getStatusCode(), [401, 403, 404, 405], $method . ' ' . $path);
        }
    }

    private function assertNoData(int $status, string $body): void
    {
        self::assertContains($status, [401, 403, 404], 'Unexpected status ' . $status);
        self::assertStringNotContainsString('Globex', $body);
        self::assertStringNotContainsStringIgnoringCase('"password"', $body);
        self::assertStringNotContainsStringIgnoringCase('totp', $body);
        self::assertStringNotContainsStringIgnoringCase('"email"', $body);
    }
}
