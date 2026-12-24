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

namespace App\Tests\Twig\Components;

use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Components\InlineRateEdit;
use App\Twig\Components\ProjectTimeEntries;
use App\Twig\Components\ReportDetailed;
use App\Twig\Components\UserActivity;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PropertyAccess\Exception\InvalidTypeException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Throwable;

/**
 * Live actions and live data never cross a workspace, and never cross a member inside one.
 */
#[CoversClass(UserActivity::class)]
#[CoversClass(InlineRateEdit::class)]
#[CoversClass(ProjectTimeEntries::class)]
#[CoversClass(ReportDetailed::class)]
final class LiveActionIsolationTest extends WorkspaceTestCase
{
    use InteractsWithLiveComponents;
    use CreatesWorkspaceData;

    private KernelBrowser $browser;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace('Acme Workspace');
    }

    public function testToggleBillableChangesTheOwnersEntry(): void
    {
        $owner = $this->createMember($this->workspace, workspaceRole: 'owner');
        $entry = $this->createCompletedEntryIn($this->workspace, $owner, $this->createProjectIn($this->workspace));

        $this->loginAs($this->browser, $owner);
        $this->createLiveComponent('UserActivity')
            ->actingAs($owner)
            ->call('toggleBillable', [
                'id' => (string) $entry->getId(),
            ]);

        self::assertFalse($this->reloadEntry($entry)->isBillable());
    }

    public function testToggleBillableIsRefusedForAnotherMemberOfTheWorkspace(): void
    {
        $owner = $this->createMember($this->workspace, workspaceRole: 'owner');
        $colleague = $this->createMember($this->workspace);
        $entry = $this->createCompletedEntryIn($this->workspace, $owner, $this->createProjectIn($this->workspace));

        $this->loginAs($this->browser, $colleague);

        $this->expectException(AccessDeniedException::class);
        try {
            $this->createLiveComponent('UserActivity')
                ->actingAs($colleague)
                ->call('toggleBillable', [
                    'id' => (string) $entry->getId(),
                ]);
        } finally {
            self::assertTrue($this->reloadEntry($entry)->isBillable());
        }
    }

    public function testInlineRateEditChangesTheRateInItsOwnWorkspace(): void
    {
        $member = $this->createMember($this->workspace, workspaceRole: 'owner');
        $project = $this->createProjectIn($this->workspace);

        $this->loginAs($this->browser, $member);
        $this->createLiveComponent('InlineRateEdit', [
            'project' => $project,
        ])
            ->actingAs($member)
            ->call('startEdit')
            ->set('rate', '80')
            ->call('save');

        self::assertSame(8000, $this->reloadProject($project)->getRateMinor());
    }

    public function testInlineRateEditRefusesAProjectFromAnotherWorkspace(): void
    {
        $project = $this->createProjectIn($this->workspace);
        $outsider = $this->createMember($this->createWorkspace('Other Workspace'));

        $this->loginAs($this->browser, $outsider);

        $refused = false;
        try {
            $this->createLiveComponent('InlineRateEdit', [
                'project' => $project,
            ])
                ->actingAs($outsider)
                ->set('rate', '1')
                ->call('save');
        } catch (Throwable $exception) {
            $refused = true;
            // The tenant filter hides the project, so the component cannot even be rebuilt around it.
            self::assertTrue(
                $exception instanceof NotFoundHttpException || $exception instanceof AccessDeniedException || $exception instanceof InvalidTypeException,
                'Unexpected failure: ' . $exception::class . ': ' . $exception->getMessage(),
            );
        }

        self::assertTrue($refused, 'The rate of a project from another workspace must not be editable.');
        self::assertNull($this->reloadProject($project)->getRateMinor());
    }

    public function testProjectTimeEntriesListsOnlyTheMembersOwnEntries(): void
    {
        $member = $this->createMember($this->workspace, workspaceRole: 'owner');
        $colleague = $this->createMember($this->workspace);
        $project = $this->createProjectIn($this->workspace);
        $this->createCompletedEntryIn($this->workspace, $member, $project, 'My own work');
        $this->createCompletedEntryIn($this->workspace, $colleague, $project, 'Colleague private work');

        $this->loginAs($this->browser, $member);
        $html = $this->createLiveComponent('ProjectTimeEntries', [
            'projectId' => (string) $project->getId(),
            'from' => '2020-01-01',
            'to' => '2099-01-01',
        ])
            ->actingAs($member)
            ->render()
            ->toString();

        self::assertStringContainsString('My own work', $html);
        self::assertStringNotContainsString('Colleague private work', $html);
    }

    public function testProjectTimeEntriesShowsNothingFromAnotherWorkspace(): void
    {
        $owner = $this->createMember($this->workspace, workspaceRole: 'owner');
        $project = $this->createProjectIn($this->workspace);
        $this->createCompletedEntryIn($this->workspace, $owner, $project, 'Secret engagement');
        $outsider = $this->createMember($this->createWorkspace('Other Workspace'));

        $this->loginAs($this->browser, $outsider);
        $html = $this->createLiveComponent('ProjectTimeEntries', [
            'projectId' => (string) $project->getId(),
            'from' => '2020-01-01',
            'to' => '2099-01-01',
        ])
            ->actingAs($outsider)
            ->render()
            ->toString();

        self::assertStringNotContainsString('Secret engagement', $html);
        self::assertStringNotContainsString('Website', $html);
    }

    public function testDetailedReportShowsNothingFromAnotherWorkspace(): void
    {
        $owner = $this->createMember($this->workspace, workspaceRole: 'owner');
        $project = $this->createProjectIn($this->workspace, 'Hidden Project');
        $this->createCompletedEntryIn($this->workspace, $owner, $project, 'Secret engagement');
        $outsider = $this->createMember($this->createWorkspace('Other Workspace'));

        $this->loginAs($this->browser, $outsider);
        $html = $this->createLiveComponent('ReportDetailed', [
            'from' => '2020-01-01',
            'to' => '2099-01-01',
            'projectId' => (string) $project->getId(),
            'clientId' => (string) $project->getClient()?->getId(),
        ])
            ->actingAs($outsider)
            ->render()
            ->toString();

        self::assertStringNotContainsString('Secret engagement', $html);
        self::assertStringNotContainsString('Hidden Project', $html);
    }

    public function testDetailedReportListsOnlyTheMembersOwnEntries(): void
    {
        $member = $this->createMember($this->workspace, workspaceRole: 'owner');
        $colleague = $this->createMember($this->workspace);
        $project = $this->createProjectIn($this->workspace);
        $this->createCompletedEntryIn($this->workspace, $member, $project, 'My own work');
        $this->createCompletedEntryIn($this->workspace, $colleague, $project, 'Colleague private work');

        $this->loginAs($this->browser, $member);
        $html = $this->createLiveComponent('ReportDetailed', [
            'from' => '2020-01-01',
            'to' => '2099-01-01',
        ])
            ->actingAs($member)
            ->render()
            ->toString();

        self::assertStringContainsString('My own work', $html);
        self::assertStringNotContainsString('Colleague private work', $html);
    }

    private function reloadEntry(TimeEntry $entry): TimeEntry
    {
        $reloaded = $this->find(TimeEntry::class, $entry->getId());
        self::assertInstanceOf(TimeEntry::class, $reloaded);

        return $reloaded;
    }

    private function reloadProject(Project $project): Project
    {
        $reloaded = $this->find(Project::class, $project->getId());
        self::assertInstanceOf(Project::class, $reloaded);

        return $reloaded;
    }

    /**
     * Reads back inside the owning workspace, with nobody else's user in scope.
     *
     * @param class-string $class
     */
    private function find(string $class, mixed $id): ?object
    {
        static::getContainer()->get('security.token_storage')
            ->setToken(null);
        $this->entityManager()
            ->clear();

        return $this->inWorkspace($this->workspace, fn (): ?object => $this->entityManager()->find($class, $id));
    }
}
