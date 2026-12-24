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
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\User;
use App\Form\ProjectType;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The project form takes the rate as money in the currency of the project's client.
 */
#[CoversClass(ProjectController::class)]
#[CoversClass(ProjectType::class)]
final class ProjectRateFormTest extends WorkspaceTestCase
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

    public function testCreatingAProjectStoresTheRateInMinorUnits(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');

        $this->submitNewProject('Intranet', $client, '75.50');

        self::assertResponseRedirects('/projects/');
        $project = $this->projectNamed('Intranet');
        self::assertSame(7550, $project->getRateMinor());
        self::assertSame('75.50 USD', (string) $project->getRate());
    }

    public function testCreatingAProjectWithoutARateLeavesItEmpty(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');

        $this->submitNewProject('Intranet', $client, '');

        self::assertResponseRedirects('/projects/');
        self::assertNull($this->projectNamed('Intranet')->getRateMinor());
    }

    public function testARateWithMoreDecimalsThanTheCurrencyHasIsRejected(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');

        $this->submitNewProject('Intranet', $client, '85.555');

        self::assertResponseIsUnprocessable();
        self::assertSame(0, $this->countProjectsNamed('Intranet'));
    }

    public function testANegativeRateIsRejected(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');

        $this->submitNewProject('Intranet', $client, '-5');

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('body', 'Rate must be 0 or greater.');
        self::assertSame(0, $this->countProjectsNamed('Intranet'));
    }

    public function testARateThatIsNotANumberIsRejected(): void
    {
        $client = $this->createClientIn($this->workspace, 'Globex');

        $this->submitNewProject('Intranet', $client, 'abc');

        self::assertResponseIsUnprocessable();
        self::assertSame(0, $this->countProjectsNamed('Intranet'));
    }

    public function testEditingAProjectChangesItsRateAndShowsItInTheForm(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website');
        $this->setRate($project, '60.00');

        $crawler = $this->browser->request('GET', "/projects/{$project->getId()}/edit");
        self::assertResponseIsSuccessful();
        self::assertSame('60.00', $crawler->filter('input[name="project[rate][amount]"]')->attr('value'));

        $form = $crawler->selectButton('Save')->form();
        $form['project[rate][amount]'] = '95.25';
        $this->browser->submit($form);

        self::assertResponseRedirects('/projects/');
        self::assertSame(9525, $this->reloadProject($project)->getRateMinor());
    }

    public function testEditingAProjectCanClearItsRate(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website');
        $this->setRate($project, '60.00');

        $crawler = $this->browser->request('GET', "/projects/{$project->getId()}/edit");
        $form = $crawler->selectButton('Save')->form();
        $form['project[rate][amount]'] = '';
        $this->browser->submit($form);

        self::assertResponseRedirects('/projects/');
        self::assertNull($this->reloadProject($project)->getRateMinor());
    }

    public function testEditingARejectedRateKeepsTheStoredOne(): void
    {
        $project = $this->createProjectIn($this->workspace, 'Website');
        $this->setRate($project, '60.00');

        $crawler = $this->browser->request('GET', "/projects/{$project->getId()}/edit");
        $form = $crawler->selectButton('Save')->form();
        $form['project[rate][amount]'] = '1.234';
        $this->browser->submit($form);

        self::assertResponseIsUnprocessable();
        self::assertSame(6000, $this->reloadProject($project)->getRateMinor());
    }

    public function testAProjectOfAnotherWorkspaceCannotBeEdited(): void
    {
        $other = $this->createWorkspace('Other Workspace');
        $this->leaveTheSignedInUser();
        $project = $this->createProjectIn($other, 'Secret');
        $this->setRate($project, '60.00', $other);

        $this->browser->request('GET', "/projects/{$project->getId()}/edit");

        self::assertResponseStatusCodeSame(404);
        self::assertSame(6000, $this->reloadProject($project, $other)->getRateMinor());
    }

    public function testASignedOutVisitorIsSentToTheLoginPage(): void
    {
        $this->browser->getCookieJar()->clear();
        $this->browser->request('GET', '/projects/new');

        self::assertResponseRedirects();
        self::assertStringContainsString('login', (string) $this->browser->getResponse()->headers->get('Location'));
    }

    private function submitNewProject(string $name, Client $client, string $rate): Crawler
    {
        $crawler = $this->browser->request('GET', '/projects/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Save')->form();
        $form['project[name]'] = $name;
        $form['project[client]'] = (string) $client->getId();
        $form['project[rate][amount]'] = $rate;

        return $this->browser->submit($form);
    }

    private function setRate(Project $project, string $amount, ?Tenant $workspace = null): void
    {
        $this->leaveTheSignedInUser();
        $this->inWorkspace($workspace ?? $this->workspace, function () use ($project, $amount): void {
            $managed = $this->entityManager()->find(Project::class, $project->getId());
            self::assertNotNull($managed);
            $managed->setRate(Money::of($amount, $managed->getCurrency()));
            $this->entityManager()->flush();
        });
    }

    private function projectNamed(string $name): Project
    {
        return $this->inWorkspace($this->workspace, fn (): Project => $this->entityManager()->getRepository(Project::class)->findOneBy(['name' => $name]) ?? self::fail('Project ' . $name . ' was not saved.'));
    }

    private function countProjectsNamed(string $name): int
    {
        return $this->inWorkspace($this->workspace, fn (): int => $this->entityManager()->getRepository(Project::class)->count(['name' => $name]));
    }

    private function reloadProject(Project $project, ?Tenant $workspace = null): Project
    {
        $this->leaveTheSignedInUser();
        return $this->inWorkspace($workspace ?? $this->workspace, function () use ($project): Project {
            $this->entityManager()->clear();

            return $this->entityManager()->find(Project::class, $project->getId()) ?? self::fail('The project is gone.');
        });
    }

    /**
     * Reads and writes happen inside a workspace with nobody else's user in scope.
     */
    private function leaveTheSignedInUser(): void
    {
        static::getContainer()->get('security.token_storage')
            ->setToken(null);
    }
}
