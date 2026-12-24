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
use App\Domain\Archive\ArchiveService;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\User;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

#[CoversClass(ClientController::class)]
#[CoversClass(ProjectController::class)]
#[CoversClass(TagController::class)]
final class ArchiveActionsTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private KernelBrowser $browser;

    private Tenant $workspace;

    private User $member;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace('Acme Workspace');
        $this->member = $this->createMember($this->workspace, workspaceRole: 'owner');
        $this->loginAs($this->browser, $this->member);

        // The first request runs on the test's own container, whose entity manager still holds everything
        // the test created. Make it a harmless one so later requests start from a fresh container.
        $this->browser->request('GET', '/projects/');
    }

    public function testArchivingAProjectHidesItFromTheListAndRestoreBringsItBack(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website redesign');
        $id = $project->getId();

        $this->post('/projects/', "/projects/{$id}/archive");
        self::assertSelectorTextContains('body', 'Website redesign was archived.');

        $this->browser->request('GET', '/projects/');
        self::assertSelectorTextNotContains('body', 'Website redesign');
        $this->browser->request('GET', '/projects/?showArchived=1');
        self::assertSelectorTextContains('body', 'Website redesign');

        $this->post('/projects/?showArchived=1', "/projects/{$id}/restore");
        self::assertSelectorTextContains('body', 'Website redesign was restored.');

        $this->browser->request('GET', '/projects/');
        self::assertSelectorTextContains('body', 'Website redesign');
        self::assertFalse($this->reload(Project::class, $id)?->isArchived());
    }

    public function testArchivingAClientArchivesItsProjects(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');
        $project = $this->createProjectIn($this->workspace, 'Intranet', $client);

        $this->post('/clients/', "/clients/{$client->getId()}/archive");

        self::assertTrue($this->reload(Client::class, $client->getId())?->isArchived());
        self::assertTrue($this->reload(Project::class, $project->getId())?->isArchived());

        $this->browser->request('GET', '/clients/');
        self::assertSelectorTextNotContains('body', 'Globex');

        $this->post('/clients/?showArchived=1', "/clients/{$client->getId()}/restore");
        self::assertFalse($this->reload(Client::class, $client->getId())?->isArchived());
        self::assertFalse($this->reload(Project::class, $project->getId())?->isArchived());
    }

    public function testArchivingAndRestoringATag(): void
    {
        $tag = $this->createTagIn($this->workspace, 'urgent-work');
        $id = $tag->getId();

        $this->post('/tags/', "/tags/{$id}/archive");
        self::assertTrue($this->reload(Tag::class, $id)?->isArchived());

        $this->browser->request('GET', '/tags/');
        self::assertSelectorTextNotContains('body', 'urgent-work');
        $this->browser->request('GET', '/tags/?archived=1');
        self::assertSelectorTextContains('body', 'urgent-work');

        $this->post('/tags/?archived=1', "/tags/{$id}/restore");
        self::assertFalse($this->reload(Tag::class, $id)?->isArchived());
    }

    public function testAProjectWithEntriesCannotBeDeletedAndExplainsWhy(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website redesign');
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);
        $this->createCompletedEntryIn($this->workspace, $this->member, $project);

        $crawler = $this->browser->request('GET', '/projects/');
        self::assertCount(0, $crawler->filter(sprintf('form[action="/projects/%s/delete"]', $project->getId())));
        self::assertSelectorTextContains('body', 'This project has 2 time entries (2 h). Archive it instead of deleting it.');

        // A forged request is refused as well, not just hidden.
        $this->browser->request('GET', '/projects/');
        $this->browser->request('POST', "/projects/{$project->getId()}/delete", ['_token' => 'forged']);
        self::assertNotNull($this->reload(Project::class, $project->getId()));
    }

    public function testDeleteIsRefusedWhenEntriesAppearAfterThePageWasShown(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website redesign');

        $crawler = $this->browser->request('GET', '/projects/');
        $form = $crawler->filter(sprintf('form[action="/projects/%s/delete"] button[type=submit]', $project->getId()))->form();
        $stored = $this->reload(Project::class, $project->getId());
        $member = $this->entityManager()
            ->find(User::class, $this->member->getId());
        self::assertInstanceOf(User::class, $member);
        self::assertInstanceOf(Project::class, $stored);
        $this->createCompletedEntryIn($this->workspace, $member, $stored);

        $this->browser->submit($form);
        $this->browser->followRedirect();

        self::assertSelectorTextContains('body', 'Website redesign has time entries, so it cannot be deleted. Archive it instead.');
        self::assertNotNull($this->reload(Project::class, $project->getId()));
    }

    public function testAnUnusedProjectCanBeDeleted(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Throwaway');
        $id = $project->getId();

        $this->post('/projects/', "/projects/{$id}/delete");

        self::assertNotInstanceOf(Project::class, $this->reload(Project::class, $id));
    }

    public function testAClientWithTimeOnOneProjectCannotBeDeleted(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');
        $busy = $this->createProjectIn($this->workspace, 'Busy', $client);
        $this->createProjectIn($this->workspace, 'Idle', $client);
        $this->createCompletedEntryIn($this->workspace, $this->member, $busy);

        $crawler = $this->browser->request('GET', '/clients/');

        self::assertCount(0, $crawler->filter(sprintf('form[action="/clients/%s/delete"]', $client->getId())));
        self::assertSelectorTextContains('body', 'This client has 1 time entry (1 h) across its projects. Archive it instead of deleting it.');
    }

    public function testAnUnusedClientIsDeletedWithItsProjects(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');
        $project = $this->createProjectIn($this->workspace, 'Idle', $client);
        $clientId = $client->getId();
        $projectId = $project->getId();

        $this->post('/clients/', "/clients/{$clientId}/delete");

        self::assertNotInstanceOf(Client::class, $this->reload(Client::class, $clientId));
        self::assertNotInstanceOf(Project::class, $this->reload(Project::class, $projectId));
    }

    public function testATagUsedOnAnEntryCannotBeDeleted(): void
    {
        $project = $this->createProjectIn($this->workspace);
        $entry = $this->createCompletedEntryIn($this->workspace, $this->member, $project);
        $tag = $this->createTagIn($this->workspace, 'used-tag');
        $entry->addTag($tag);
        $this->entityManager()
            ->flush();

        $crawler = $this->browser->request('GET', '/tags/');

        self::assertCount(0, $crawler->filter(sprintf('form[action="/tags/%s/delete"]', $tag->getId())));
        self::assertSelectorTextContains('body', 'This tag is used on 1 time entry (1 h). Archive it instead of deleting it.');
    }

    public function testAnInvalidTokenChangesNothing(): void
    {
        $project = $this->createProjectIn($this->workspace);

        $this->browser->request('POST', "/projects/{$project->getId()}/archive", ['_token' => 'forged']);

        self::assertResponseRedirects('/projects/');
        self::assertFalse($this->reload(Project::class, $project->getId())?->isArchived());
    }

    public function testAProjectOfAnArchivedClientCannotBeRestoredAlone(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');
        $project = $this->createProjectIn($this->workspace, 'Intranet', $client);
        $this->post('/clients/', "/clients/{$client->getId()}/archive");

        $this->post('/projects/?showArchived=1', "/projects/{$project->getId()}/restore");

        self::assertSelectorTextContains('body', 'Restore the client of Intranet first.');
        self::assertTrue($this->reload(Project::class, $project->getId())?->isArchived());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function kinds(): iterable
    {
        yield 'client' => ['client'];
        yield 'project' => ['project'];
        yield 'tag' => ['tag'];
    }

    #[DataProvider('kinds')]
    public function testOtherWorkspaceCannotArchiveOrRestore(string $kind): void
    {
        $item = match ($kind) {
            'client' => $this->createClientIn($this->workspace, 'Secret Client Ltd'),
            'project' => $this->createProjectIn($this->workspace, 'Secret Project'),
            default => $this->createTagIn($this->workspace, 'secret-tag'),
        };
        $class = $item::class;
        $id = $item->getId();
        self::assertNotNull($id);

        $this->assertNotWritableFromOtherWorkspace(
            $this->browser,
            'POST',
            "/{$kind}s/{$id}/archive",
            [],
            fn () => self::assertFalse($this->reload($class, $id)?->isArchived()),
        );

        $stored = $this->reload($class, $id);
        $this->inWorkspace($this->workspace, function () use ($stored): void {
            $service = static::getContainer()->get(ArchiveService::class);
            match (true) {
                $stored instanceof Client => $service->archiveClient($stored),
                $stored instanceof Project => $service->archiveProject($stored),
                $stored instanceof Tag => $service->archiveTag($stored),
                default => throw new LogicException('Nothing to archive.'),
            };
        });

        $this->assertNotWritableFromOtherWorkspace(
            $this->browser,
            'POST',
            "/{$kind}s/{$id}/restore",
            [],
            fn () => self::assertTrue($this->reload($class, $id)?->isArchived()),
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function reload(string $class, mixed $id): ?object
    {
        // Read back from the owning workspace, without the other workspace's user in scope.
        static::getContainer()->get('security.token_storage')
            ->setToken(null);
        $em = $this->entityManager();
        $em->clear();

        return $this->inWorkspace($this->workspace, fn (): ?object => $em->find($class, $id));
    }

    /**
     * Opens the page, then submits the form that posts to the action, so the CSRF token is a real one.
     */
    private function post(string $page, string $action): void
    {
        $crawler = $this->browser->request('GET', $page);
        $form = $crawler->filter(sprintf('form[action="%s"] button[type=submit]', $action))->form();
        $this->browser->submit($form);
        $this->browser->followRedirect();
    }
}
