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

namespace App\Tests\Security;

use App\Domain\Project\ProjectVisibilityFilter;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\User;
use App\Enum\ProjectRole;
use App\Repository\ProjectMemberRepository;
use App\Repository\ProjectRepository;
use App\Repository\TaskRepository;
use App\Security\DoctrineProjectManagers;
use App\Security\ProjectVoter;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * A private project is for its members, the people who manage it, and owners and admins: only they
 * see it, pick it and log time on it.
 */
#[CoversClass(ProjectVoter::class)]
#[CoversClass(ProjectVisibilityFilter::class)]
#[CoversClass(ProjectRepository::class)]
#[CoversClass(TaskRepository::class)]
#[CoversClass(ProjectMemberRepository::class)]
#[CoversClass(DoctrineProjectManagers::class)]
final class PrivateProjectTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private Tenant $workspace;

    private Project $secret;

    private Project $open;

    /**
     * @var array<string, User>
     */
    private array $people = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workspace = $this->createWorkspace();
        $this->enterWorkspace($this->workspace);

        $this->people['owner'] = $this->createMember($this->workspace, workspaceRole: 'owner');
        $this->people['admin'] = $this->createMember($this->workspace, workspaceRole: 'admin');
        $this->people['outsider'] = $this->createMember($this->workspace);
        $this->people['member'] = $this->createMember($this->workspace);
        $this->people['manager'] = $this->createMember($this->workspace);
        $this->people['workspace manager'] = $this->createMember($this->workspace, workspaceRole: 'manager');

        $acme = $this->createClientIn($this->workspace, 'Acme');
        $this->secret = $this->createPrivateProjectIn($this->workspace, 'Secret', $acme);
        $this->open = $this->createProjectIn($this->workspace, 'Open', $acme);
        $this->createTaskIn($this->workspace, $this->secret, 'Hidden task');
        $this->createTaskIn($this->workspace, $this->open, 'Visible task');
        $this->addProjectMemberIn($this->workspace, $this->secret, $this->people['member']);
        $this->addProjectMemberIn($this->workspace, $this->secret, $this->people['manager'], ProjectRole::Manager);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function whoSeesThePrivateProject(): iterable
    {
        yield 'owner' => ['owner', true];
        yield 'admin' => ['admin', true];
        yield 'project member' => ['member', true];
        yield 'project manager' => ['manager', true];
        yield 'member who is not on the project' => ['outsider', false];
        yield 'workspace manager who is not on the project' => ['workspace manager', false];
    }

    #[DataProvider('whoSeesThePrivateProject')]
    public function testThePrivateProjectIsVisibleOnlyToItsPeople(string $who, bool $allowed): void
    {
        $this->signIn($who);

        self::assertSame($allowed, $this->granted(ProjectVoter::VIEW, $this->secret));
    }

    #[DataProvider('whoSeesThePrivateProject')]
    public function testThePrivateProjectIsPickableAndLoggableOnlyByItsPeople(string $who, bool $allowed): void
    {
        $this->signIn($who);

        self::assertSame($allowed, $this->granted(ProjectVoter::TRACK, $this->secret));
        self::assertSame($allowed, $this->inList($this->projectNames($this->projects()->listing()), 'Secret'));
        self::assertSame($allowed, $this->inList($this->projectNames($this->projects()->pickerQueryBuilder()->getQuery()->toIterable()), 'Secret'));
        self::assertSame($allowed, $this->inList($this->taskNames($this->tasks()->listing($this->secret)), 'Hidden task'));
        self::assertSame($allowed, $this->inList($this->taskNames($this->tasks()->pickerQueryBuilder()->getQuery()->toIterable()), 'Hidden task'));
    }

    #[DataProvider('whoSeesThePrivateProject')]
    public function testEveryoneSeesAndPicksAPublicProject(string $who, bool $seesThePrivateOne): void
    {
        $this->signIn($who);

        self::assertTrue($this->granted(ProjectVoter::VIEW, $this->open));
        self::assertTrue($this->granted(ProjectVoter::TRACK, $this->open));
        self::assertSame($seesThePrivateOne, $this->granted(ProjectVoter::VIEW, $this->secret));
        self::assertTrue($this->inList($this->projectNames($this->projects()->listing()), 'Open'));
        self::assertTrue($this->inList($this->taskNames($this->tasks()->pickerQueryBuilder()->getQuery()->toIterable()), 'Visible task'));
    }

    public function testAProjectKeptByAPickerStaysOutOfReachWhenItIsPrivate(): void
    {
        $this->signIn('outsider');

        $names = $this->projectNames($this->projects()->pickerQueryBuilder([$this->open])->getQuery()->toIterable());

        self::assertContains('Open', $names);
        self::assertNotContains('Secret', $names);
    }

    public function testNobodySignedInHidesNothing(): void
    {
        self::assertTrue($this->inList($this->projectNames($this->projects()->listing()), 'Secret'));
    }

    public function testAProjectManagerManagesTheTasksOfThatProjectOnly(): void
    {
        $this->signIn('manager');

        self::assertTrue($this->granted(ProjectVoter::MANAGE_TASKS, $this->secret));
        self::assertFalse($this->granted(ProjectVoter::MANAGE_TASKS, $this->open));
        self::assertFalse($this->granted(ProjectVoter::EDIT, $this->secret), 'Managing a project does not make someone an admin.');
    }

    public function testAPlainProjectMemberDoesNotManageTheProject(): void
    {
        $this->signIn('member');

        self::assertFalse($this->granted(ProjectVoter::MANAGE_TASKS, $this->secret));
    }

    public function testTheLookupFollowsTheProjectRole(): void
    {
        $lookup = static::getContainer()->get(DoctrineProjectManagers::class);

        self::assertTrue($lookup->manages($this->people['manager'], $this->secret));
        self::assertFalse($lookup->manages($this->people['member'], $this->secret));
        self::assertFalse($lookup->manages($this->people['outsider'], $this->secret));
        self::assertFalse($lookup->manages($this->people['manager'], $this->open));
    }

    public function testAProjectMemberOfAnotherWorkspaceDoesNotCount(): void
    {
        $other = $this->createWorkspace('Other');
        $stranger = $this->createMember($other);
        $this->addProjectMemberIn($other, $this->createProjectIn($other, 'Theirs'), $stranger);

        $this->signInUser($stranger);
        $this->enterWorkspace($other);

        $names = $this->projectNames($this->projects()->listing());

        self::assertSame(['Theirs'], $names);
        self::assertFalse(static::getContainer()->get(ProjectMemberRepository::class)->isMember($stranger, $this->secret));
    }

    private function signIn(string $who): void
    {
        $this->signInUser($this->people[$who]);
    }

    private function signInUser(User $user): void
    {
        static::getContainer()->get(TokenStorageInterface::class)
            ->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function granted(string $attribute, Project $project): bool
    {
        return static::getContainer()->get(AuthorizationCheckerInterface::class)->isGranted($attribute, $project);
    }

    private function projects(): ProjectRepository
    {
        return static::getContainer()->get(ProjectRepository::class);
    }

    private function tasks(): TaskRepository
    {
        return static::getContainer()->get(TaskRepository::class);
    }

    /**
     * @param iterable<mixed> $projects
     *
     * @return list<string>
     */
    private function projectNames(iterable $projects): array
    {
        $names = [];
        foreach ($projects as $project) {
            self::assertInstanceOf(Project::class, $project);
            $names[] = $project->getName();
        }

        return $names;
    }

    /**
     * @param iterable<mixed> $tasks
     *
     * @return list<string>
     */
    private function taskNames(iterable $tasks): array
    {
        $names = [];
        foreach ($tasks as $task) {
            self::assertInstanceOf(Task::class, $task);
            $names[] = $task->getName();
        }

        return $names;
    }

    /**
     * @param list<string> $names
     */
    private function inList(array $names, string $name): bool
    {
        return in_array($name, $names, strict: true);
    }
}
