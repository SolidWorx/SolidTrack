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

namespace App\Command;

use const STDIN;
use App\Domain\Workspace\WorkspaceProvisioner;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use RuntimeException;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use function explode;
use function fgets;
use function is_resource;
use function is_string;
use function mb_strlen;
use function rtrim;
use function sprintf;
use function trim;

/**
 * @see \App\Tests\Command\CreateUserCommandTest
 */
#[AsCommand(
    name: 'app:create-user',
    description: 'Create a user and make them a member of a workspace.',
)]
final class CreateUserCommand extends Command
{
    private const int MIN_PASSWORD_LENGTH = 8;

    private InputInterface $input;

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly WorkspaceProvisioner $workspaces,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email address of the user')
            ->addOption('workspace', mode: InputOption::VALUE_REQUIRED, description: 'Name of the workspace to create, or to join if it already exists (defaults to a new personal workspace)')
            ->addOption('password-stdin', mode: InputOption::VALUE_NONE, description: 'Read the password from standard input instead of prompting')
        ;
    }

    #[Override]
    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        $this->input = $input;
    }

    #[Override]
    protected function handle(): int
    {
        $email = $this->io->getArgument('email');
        if (! is_string($email) || $this->validator->validate(trim($email), new Email())->count() > 0) {
            $this->io->error('Enter a valid email address.');

            return self::INVALID;
        }

        $email = trim($email);

        if ($this->userRepository->findOneBy(['email' => $email]) instanceof User) {
            $this->io->error(sprintf('A user with the email "%s" already exists.', $email));

            return self::FAILURE;
        }

        $password = $this->io->getOption('password-stdin') === true ? $this->readPasswordFromStdin() : $this->askForPassword();

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->io->error(sprintf('The password must be at least %d characters long.', self::MIN_PASSWORD_LENGTH));

            return self::INVALID;
        }

        $workspaceName = $this->io->getOption('workspace');
        $workspaceName = is_string($workspaceName) ? trim($workspaceName) : '';

        // Only a workspace that was asked for by name may be joined: the default name is not unique
        // to one person (john@a.test and john@b.test share it), so it always gets a new workspace.
        $mayJoin = $workspaceName !== '';
        if (! $mayJoin) {
            $workspaceName = sprintf("%s's workspace", explode('@', $email)[0]);
        }

        $user = new User();
        $user
            ->setEmail($email)
            ->setEnabled(enabled: true)
            ->setVerified(verified: true)
        ;
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));

        $created = false;
        $this->entityManager->wrapInTransaction(function () use ($user, $workspaceName, $mayJoin, &$created): void {
            $this->entityManager->persist($user);

            $workspace = $mayJoin ? $this->workspaces->findByName($workspaceName) : null;
            if (! $workspace instanceof Tenant) {
                $this->workspaces->create($workspaceName, $user);
                $created = true;

                return;
            }

            $this->workspaces->addMember($workspace, $user);
        });

        $this->io->success(sprintf(
            'User "%s" created and %s workspace "%s".',
            $email,
            $created ? 'set as owner of the new' : 'added to the existing',
            $workspaceName,
        ));

        return self::SUCCESS;
    }

    private function askForPassword(): string
    {
        $question = new Question('Password')
            ->setHidden(hidden: true)
            ->setHiddenFallback(fallback: false);
        $question->setValidator(static function (mixed $value): string {
            if (! is_string($value) || $value === '') {
                throw new RuntimeException('The password cannot be empty.');
            }

            return $value;
        });
        $question->setMaxAttempts(3);

        $password = $this->io->askQuestion($question);

        $confirmation = new Question('Confirm password')
            ->setHidden(hidden: true)
            ->setHiddenFallback(fallback: false);
        if ($this->io->askQuestion($confirmation) !== $password) {
            $this->io->warning('The passwords do not match.');

            return '';
        }

        return is_string($password) ? $password : '';
    }

    private function readPasswordFromStdin(): string
    {
        $stream = $this->input instanceof StreamableInputInterface ? $this->input->getStream() : null;
        $stream ??= STDIN;

        $line = is_resource($stream) ? fgets($stream) : false;

        return $line === false ? '' : rtrim($line, "\r\n");
    }
}
