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

namespace App\Tests\Command;

use App\Command\CreateUserCommand;
use App\Domain\Workspace\WorkspaceProvisioner;
use App\Entity\User;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[CoversClass(CreateUserCommand::class)]
#[CoversClass(WorkspaceProvisioner::class)]
final class CreateUserCommandTest extends KernelTestCase
{
    public function testPromptsForThePasswordAndCreatesTheOwnerOfANewWorkspace(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['a-good-password', 'a-good-password']);

        $status = $tester->execute(['email' => 'ada@example.test', '--workspace' => 'Analytical Engines']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('set as owner of the new', $tester->getDisplay());

        $user = $this->findUser('ada@example.test');
        self::assertTrue($user->isEnabled());
        self::assertTrue($user->isVerified());
        self::assertNotContains('ROLE_ADMIN', $user->getRoles());
        self::assertTrue($this->hasher()->isPasswordValid($user, 'a-good-password'));

        $workspace = $this->workspaces()
            ->findByName('Analytical Engines');
        self::assertNotNull($workspace);
        self::assertEquals($user->getId(), $workspace->getCreatedById());
        self::assertTrue($this->memberships()->hasAccess($user, $workspace));
    }

    public function testReadsThePasswordFromStandardInput(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['piped-password']);

        $status = $tester->execute(['email' => 'grace@example.test', '--password-stdin' => true]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertTrue($this->hasher()->isPasswordValid($this->findUser('grace@example.test'), 'piped-password'));
        self::assertNotNull($this->workspaces()->findByName("grace's workspace"));
    }

    public function testJoinsAnExistingWorkspace(): void
    {
        $first = $this->tester();
        $first->setInputs(['a-good-password', 'a-good-password']);
        $first->execute(['email' => 'first@example.test', '--workspace' => 'Shared']);

        $second = $this->tester();
        $second->setInputs(['another-password', 'another-password']);
        $status = $second->execute(['email' => 'second@example.test', '--workspace' => 'Shared']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('added to the existing', $second->getDisplay());

        $workspace = $this->workspaces()
            ->findByName('Shared');
        self::assertNotNull($workspace);
        self::assertTrue($this->memberships()->hasAccess($this->findUser('first@example.test'), $workspace));
        self::assertTrue($this->memberships()->hasAccess($this->findUser('second@example.test'), $workspace));
        self::assertEquals($this->findUser('first@example.test')->getId(), $workspace->getCreatedById());
    }

    public function testNeverJoinsAnotherPersonsWorkspaceByDefault(): void
    {
        $first = $this->tester();
        $first->setInputs(['a-good-password', 'a-good-password']);
        $first->execute(['email' => 'john@one.test']);

        $second = $this->tester();
        $second->setInputs(['another-password', 'another-password']);
        $status = $second->execute(['email' => 'john@two.test']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('set as owner of the new', $second->getDisplay());

        $firstWorkspace = $this->workspaces()
            ->findByName("john's workspace");
        self::assertNotNull($firstWorkspace);
        self::assertEquals($this->findUser('john@one.test')->getId(), $firstWorkspace->getCreatedById());
        self::assertFalse($this->memberships()->hasAccess($this->findUser('john@two.test'), $firstWorkspace));
    }

    public function testRejectsADuplicateEmail(): void
    {
        $first = $this->tester();
        $first->setInputs(['a-good-password', 'a-good-password']);
        $first->execute(['email' => 'dup@example.test']);

        $second = $this->tester();
        $status = $second->execute(['email' => 'dup@example.test']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('already exists', $second->getDisplay());
    }

    public function testRejectsAnInvalidEmail(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'not-an-email']));
    }

    public function testRejectsAShortPassword(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['short', 'short']);

        $status = $tester->execute(['email' => 'short@example.test']);

        self::assertSame(Command::INVALID, $status);
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'short@example.test']));
    }

    public function testRejectsPasswordsThatDoNotMatch(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['a-good-password', 'a-different-one']);

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'mismatch@example.test']));
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'mismatch@example.test']));
    }

    private function tester(): ApplicationTesterAdapter
    {
        $application = new Application(self::bootKernel());
        $application->setAutoExit(false);
        QuestionHelper::disableStty();

        return new ApplicationTesterAdapter(new ApplicationTester($application));
    }

    private function findUser(string $email): User
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function hasher(): UserPasswordHasherInterface
    {
        return static::getContainer()->get(UserPasswordHasherInterface::class);
    }

    private function workspaces(): WorkspaceProvisioner
    {
        return static::getContainer()->get(WorkspaceProvisioner::class);
    }

    private function memberships(): UserTenantRepository
    {
        return static::getContainer()->get(UserTenantRepository::class);
    }
}
