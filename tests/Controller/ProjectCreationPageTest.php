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

use App\Controller\ProjectController;
use App\Domain\Project\ProjectCreator;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\WorkspaceSettings;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * A new project starts with the workspace's default tasks and is billable by default.
 */
#[CoversClass(ProjectController::class)]
#[CoversClass(ProjectCreator::class)]
final class ProjectCreationPageTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private KernelBrowser $browser;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace('Acme Workspace');
    }

    public function testCreatingAProjectAddsTheDefaultTasks(): void
    {
        $this->loginAs($this->browser, $this->createMember($this->workspace, workspaceRole: 'owner'));
        $client = $this->createClientIn($this->workspace, 'Globex');
        $this->setDefaultTasks(['Design', 'Development']);

        $this->submitNewProject('Intranet', $client);

        self::assertResponseRedirects('/projects/');
        $this->entityManager()->clear();
        $project = $this->inWorkspace($this->workspace, fn (): Project => $this->entityManager()->getRepository(Project::class)->findOneBy(['name' => 'Intranet']) ?? self::fail('Not saved.'));
        self::assertTrue($project->isBillableDefault());
        $tasks = $this->inWorkspace($this->workspace, fn (): array => $this->entityManager()->getRepository(Task::class)->findBy(['project' => $project], ['position' => 'ASC']));
        self::assertSame(['Design', 'Development'], array_map(static fn (Task $task): string => $task->getName(), $tasks));
    }

    public function testAProjectWithoutANameIsRejectedAndLeavesNoTasks(): void
    {
        $this->loginAs($this->browser, $this->createMember($this->workspace, workspaceRole: 'owner'));
        $client = $this->createClientIn($this->workspace, 'Globex');
        $this->setDefaultTasks(['Design']);

        $this->submitNewProject('', $client);

        self::assertResponseIsUnprocessable();
        $this->entityManager()->clear();
        self::assertSame(0, $this->countRows('tasks'));
    }

    public function testAMemberCannotCreateAProject(): void
    {
        $this->loginAs($this->browser, $this->createMember($this->workspace));

        $this->browser->request('GET', '/projects/new');
        self::assertResponseStatusCodeSame(403);

        $this->browser->request('POST', '/projects/new', ['project' => ['name' => 'Sneaky']]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnotherWorkspaceCannotCreateProjectsOnThisOnesClient(): void
    {
        $this->loginAs($this->browser, $this->createMember($this->workspace, workspaceRole: 'owner'));
        $client = $this->createClientIn($this->workspace, 'Globex');
        $this->browser->request('GET', '/projects/');

        $this->loginAsOutsiderAndPost($client);

        $this->entityManager()->clear();
        self::assertSame(0, $this->countRows('projects'));
    }

    private function countRows(string $table): int
    {
        $count = $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
        self::assertIsNumeric($count);

        return (int) $count;
    }

    private function loginAsOutsiderAndPost(Client $client): void
    {
        $this->browser->getCookieJar()->clear();
        $other = $this->createWorkspace('Other');
        $this->loginAs($this->browser, $this->createMember($other, workspaceRole: 'owner'));

        $crawler = $this->browser->request('GET', '/projects/new');
        $form = $crawler->selectButton('Save')->form();
        $form['project[name]'] = 'Stolen';
        $field = $form->get('project[client]');
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->disableValidation();
        $field->setValue((string) $client->getId());
        $this->browser->submit($form);

        // The client of another workspace is not one of the choices, so the form does not validate.
        self::assertResponseIsUnprocessable();
    }

    private function submitNewProject(string $name, Client $client): void
    {
        $crawler = $this->browser->request('GET', '/projects/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Save')->form();
        $form['project[name]'] = $name;
        $form['project[client]'] = (string) $client->getId();

        $this->browser->submit($form);
    }

    /**
     * @param list<string> $names
     */
    private function setDefaultTasks(array $names): void
    {
        $this->inWorkspace($this->workspace, function () use ($names): void {
            $settings = $this->entityManager()->getRepository(WorkspaceSettings::class)->findOneBy([]);
            self::assertNotNull($settings);
            $settings->setDefaultTasks($names);
            $this->entityManager()->flush();
        });
        $this->browser->request('GET', '/projects/');
    }
}
