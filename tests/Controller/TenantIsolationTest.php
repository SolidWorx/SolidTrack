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
use App\Controller\ProjectController;
use App\Controller\TagController;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Data created in one workspace can be neither read nor changed from another.
 */
#[CoversClass(ClientController::class)]
#[CoversClass(ProjectController::class)]
#[CoversClass(TagController::class)]
final class TenantIsolationTest extends WorkspaceTestCase
{
    private KernelBrowser $browser;

    private Tenant $workspace;

    private Client $client;

    private Project $project;

    private Tag $tag;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $em = $this->entityManager();

        $this->workspace = $this->createWorkspace('Acme Workspace');
        $member = $this->createMember($this->workspace, workspaceRole: 'owner');

        $this->client = new Client();
        $this->project = new Project();
        $this->tag = new Tag();

        $this->inWorkspace($this->workspace, function () use ($em): void {
            $this->client->setName('Secret Client Ltd')
                ->setCurrency('USD');
            $em->persist($this->client);

            $this->project->setName('Secret Project');
            $this->project->setClient($this->client);
            $em->persist($this->project);

            $this->tag->setName('secret-tag')
                ->setColor('#112233');
            $em->persist($this->tag);

            $em->flush();
        });

        // The owner's own workspace works: it is the baseline the isolation checks compare against.
        $this->loginAs($this->browser, $member);
        $this->browser->request('GET', '/projects/' . $this->project->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Secret Project');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function readableUrls(): iterable
    {
        yield 'project page' => ['/projects/%s', 'project'];
        yield 'project edit form' => ['/projects/%s/edit', 'project'];
        yield 'client edit form' => ['/clients/%s/edit', 'client'];
        yield 'tag edit form' => ['/tags/%s/edit', 'tag'];
    }

    #[DataProvider('readableUrls')]
    public function testOtherWorkspaceCannotRead(string $pattern, string $subject): void
    {
        $this->assertNotVisibleFromOtherWorkspace($this->browser, sprintf($pattern, $this->idOf($subject)));
    }

    public function testListsDoNotLeakDataFromOtherWorkspaces(): void
    {
        $this->assertNotVisibleFromOtherWorkspace($this->browser, '/clients/', 'Secret Client Ltd');
        $this->assertNotVisibleFromOtherWorkspace($this->browser, '/projects/', 'Secret Project');
        $this->assertNotVisibleFromOtherWorkspace($this->browser, '/tags/', 'secret-tag');
    }

    public function testOtherWorkspaceCannotEditAProject(): void
    {
        $this->assertNotWritableFromOtherWorkspace(
            $this->browser,
            'POST',
            '/projects/' . $this->project->getId() . '/edit',
            [
                'project' => [
                    'name' => 'Hijacked',
                ],
            ],
            fn () => self::assertSame('Secret Project', $this->reload(Project::class, $this->project->getId())?->getName()),
        );
    }

    public function testOtherWorkspaceCannotEditAClient(): void
    {
        $this->assertNotWritableFromOtherWorkspace(
            $this->browser,
            'POST',
            '/clients/' . $this->client->getId() . '/edit',
            [
                'client' => [
                    'name' => 'Hijacked',
                ],
            ],
            fn () => self::assertSame('Secret Client Ltd', $this->reload(Client::class, $this->client->getId())?->getName()),
        );
    }

    public function testOtherWorkspaceCannotEditATag(): void
    {
        $this->assertNotWritableFromOtherWorkspace(
            $this->browser,
            'POST',
            '/tags/' . $this->tag->getId() . '/edit',
            [
                'tag' => [
                    'name' => 'hijacked',
                ],
            ],
            fn () => self::assertSame('secret-tag', $this->reload(Tag::class, $this->tag->getId())?->getName()),
        );
    }

    public function testOtherWorkspaceCannotDelete(): void
    {
        $this->assertNotWritableFromOtherWorkspace($this->browser, 'POST', '/projects/' . $this->project->getId() . '/delete');
        $this->assertNotWritableFromOtherWorkspace($this->browser, 'POST', '/clients/' . $this->client->getId() . '/delete');
        $this->assertNotWritableFromOtherWorkspace(
            $this->browser,
            'POST',
            '/tags/' . $this->tag->getId() . '/delete',
            [],
            function (): void {
                self::assertNotNull($this->reload(Project::class, $this->project->getId()));
                self::assertNotNull($this->reload(Client::class, $this->client->getId()));
                self::assertNotNull($this->reload(Tag::class, $this->tag->getId()));
            },
        );
    }

    private function idOf(string $subject): string
    {
        return (string) match ($subject) {
            'project' => $this->project->getId(),
            'client' => $this->client->getId(),
            default => $this->tag->getId(),
        };
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return ?T
     */
    private function reload(string $class, mixed $id): ?object
    {
        // Read back from the owning workspace, without the other workspace's user in scope.
        static::getContainer()->get('security.token_storage')
            ->setToken(null);

        return $this->inWorkspace($this->workspace, fn (): ?object => $this->entityManager()->find($class, $id));
    }
}
