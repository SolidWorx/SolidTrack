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

use const FILTER_VALIDATE_INT;
use App\Domain\Seed\DemoWorkspaceSeeder;
use Override;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function count;
use function filter_var;
use function in_array;
use function sprintf;

#[AsCommand(
    name: 'app:dev:seed',
    description: 'Create the "Demo Agency" workspace with realistic data (dev and test only).',
)]
final class DevSeedCommand extends Command
{
    public function __construct(
        private readonly DemoWorkspaceSeeder $seeder,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('members', mode: InputOption::VALUE_REQUIRED, description: 'Number of members besides the owner', default: '5')
            ->addOption('weeks', mode: InputOption::VALUE_REQUIRED, description: 'Weeks of time entries to generate', default: '12')
        ;
    }

    #[Override]
    protected function handle(): int
    {
        if (! in_array($this->environment, ['dev', 'test'], strict: true)) {
            $this->io->error('The demo seed only runs in the dev and test environments.');

            return self::FAILURE;
        }

        $members = filter_var($this->io->getOption('members'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 50]]);
        $weeks = filter_var($this->io->getOption('weeks'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 104]]);

        if ($members === false || $weeks === false) {
            $this->io->error('--members must be between 0 and 50 and --weeks between 1 and 104.');

            return self::INVALID;
        }

        if ($this->seeder->exists()) {
            $this->io->error(sprintf('A workspace named "%s" already exists. Reset the database to seed it again.', DemoWorkspaceSeeder::WORKSPACE_NAME));

            return self::FAILURE;
        }

        $demo = $this->seeder->seed($members, $weeks);

        $this->io->success(sprintf(
            'Created "%s" with %d people, %d clients, %d projects and %d weeks of time entries.',
            DemoWorkspaceSeeder::WORKSPACE_NAME,
            $members + 1,
            count($demo->clients),
            count($demo->projects),
            $weeks,
        ));
        $this->io->writeln(sprintf('Sign in as owner@demo-agency.test with the password "%s".', DemoWorkspaceSeeder::PASSWORD));

        return self::SUCCESS;
    }
}
