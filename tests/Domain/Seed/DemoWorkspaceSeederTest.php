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

namespace App\Tests\Domain\Seed;

use App\Domain\Seed\DemoSeedContributor;
use App\Domain\Seed\DemoWorkspace;
use App\Domain\Seed\DemoWorkspaceSeeder;
use App\Domain\Seed\ProjectStructureSeedContributor;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\Task;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Random\Randomizer;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function sort;

#[CoversClass(DemoWorkspaceSeeder::class)]
#[CoversClass(DemoWorkspace::class)]
#[CoversClass(\App\Command\DevSeedCommand::class)]
final class DemoWorkspaceSeederTest extends KernelTestCase
{
    public function testSeedsTheDemoAgency(): void
    {
        $seeder = $this->seeder();
        $today = CarbonImmutable::parse('2026-06-17 12:00:00'); // a Wednesday

        $demo = $seeder->seed(members: 5, weeks: 12, today: $today);

        self::assertSame('Demo Agency', $demo->workspace->getName());
        self::assertCount(5, $demo->members);

        $this->inWorkspace($demo, function (): void {
            $em = $this->em();

            $clients = $em->getRepository(Client::class)->findAll();
            self::assertCount(7, $clients);
            self::assertCount(2, array_unique(array_map(static fn (Client $c): string => $c->getCurrency(), $clients)));
            $projects = $em->getRepository(Project::class)->findAll();
            self::assertCount(18, $projects);

            $byName = [];
            foreach ($projects as $project) {
                $byName[$project->getName()] = $project;
            }

            self::assertTrue($byName[ProjectStructureSeedContributor::PRIVATE_PROJECT]->isPrivate());
            self::assertCount(2, $byName[ProjectStructureSeedContributor::PRIVATE_PROJECT]->getMembers());
            self::assertTrue($byName[ProjectStructureSeedContributor::INTERNAL_PROJECT]->isInternal());
            self::assertFalse($byName[ProjectStructureSeedContributor::INTERNAL_PROJECT]->isBillableDefault());
            self::assertTrue($byName['Old website']->getClient()?->isArchived());

            $tasks = $em->getRepository(Task::class)->findAll();
            self::assertNotSame([], $tasks);
            self::assertCount(1, array_filter($tasks, static fn (Task $task): bool => $task->isArchived()));
            self::assertCount(8, $em->getRepository(Tag::class)->findAll());

            $entries = $em->getRepository(TimeEntry::class)->findAll();
            $running = array_values(array_filter($entries, static fn (TimeEntry $e): bool => $e->getEndedAt() === null));
            self::assertCount(1, $running);
            self::assertSame(TimeEntryStatus::RUNNING, $running[0]->getStatus());

            $perUserDay = [];
            $crossedMidnight = 0;
            foreach ($entries as $entry) {
                $start = $entry->getStartedAt();
                $end = $entry->getEndedAt();
                self::assertNotNull($start);
                self::assertNotNull($entry->getUser());

                if ($end === null) {
                    continue;
                }

                self::assertTrue($start->isWeekday(), 'Entries start on weekdays.');
                self::assertGreaterThanOrEqual(15 * 60, $end->getTimestamp() - $start->getTimestamp());
                self::assertLessThanOrEqual(3 * 3600, $end->getTimestamp() - $start->getTimestamp());

                if ($start->format('Y-m-d') !== $end->format('Y-m-d')) {
                    ++$crossedMidnight;
                }

                if ((int) $start->format('G') < 20) {
                    $key = $entry->getUser()
                        ->getId() . $start->format('Y-m-d');
                    $perUserDay[$key] = ($perUserDay[$key] ?? 0) + $end->getTimestamp() - $start->getTimestamp();
                }
            }

            self::assertGreaterThan(0, $crossedMidnight, 'A few entries cross midnight.');
            self::assertCount(6 * 62, $perUserDay, '6 people x (12 full weeks + Monday and Tuesday of this week) of weekdays.');
            foreach ($perUserDay as $seconds) {
                self::assertGreaterThanOrEqual(6 * 3600, $seconds);
                self::assertLessThanOrEqual(8.5 * 3600, $seconds);
            }
        });
    }

    public function testSeedIsDeterministic(): void
    {
        $seeder = $this->seeder();
        $today = CarbonImmutable::parse('2026-06-17 12:00:00');

        $demo = $seeder->seed(members: 1, weeks: 2, today: $today);

        $count = $this->inWorkspace($demo, fn (): int => count($this->em()->getRepository(TimeEntry::class)->findAll()));
        self::assertGreaterThan(20, $count);
        self::assertTrue($seeder->exists());
    }

    public function testTheSameSeedGeneratesTheSameValues(): void
    {
        $seeder = $this->seeder();
        $generate = function (int $seed) use ($seeder): array {
            $connection = $this->em()
                ->getConnection();
            $connection->beginTransaction();

            try {
                $demo = $seeder->seed(members: 1, weeks: 1, today: CarbonImmutable::parse('2026-06-17'), seed: $seed);

                $descriptions = $this->inWorkspace($demo, fn (): array => array_map(
                    static fn (TimeEntry $e): ?string => $e->getDescription(),
                    $this->em()
                        ->getRepository(TimeEntry::class)->findAll(),
                ));
                sort($descriptions);

                return [
                    array_map(static fn (User $u): string => $u->getFirstName() . ' ' . $u->getLastName(), $demo->everyone()),
                    array_map(static fn (Client $c): ?string => $c->getName(), $demo->clients),
                    array_map(static fn (Project $p): string => $p->getName() . $p->getColor(), $demo->projects),
                    array_map(static fn (Tag $t): string => $t->getName() . $t->getColor(), $demo->tags),
                    $descriptions,
                ];
            } finally {
                $connection->rollBack();
                $this->em()
                    ->clear();
            }
        };

        $first = $generate(1);

        self::assertSame($first, $generate(1));
        self::assertNotSame($first, $generate(2));
    }

    public function testRunsContributorsInsideTheWorkspace(): void
    {
        $contributor = new class() implements DemoSeedContributor {
            public ?DemoWorkspace $seen = null;

            public function seed(DemoWorkspace $demo, Randomizer $random): void
            {
                $this->seen = $demo;
            }
        };

        $seeder = new DemoWorkspaceSeeder(
            $this->em(),
            static::getContainer()->get(\App\Domain\Workspace\WorkspaceProvisioner::class),
            static::getContainer()->get(TenantManager::class),
            static::getContainer()->get(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class),
            static::getContainer()->get(\App\Domain\Time\TimeContext::class),
            [$contributor],
        );

        $seeder->seed(members: 1, weeks: 1, today: CarbonImmutable::parse('2026-06-17'));

        self::assertNotNull($contributor->seen);
        self::assertCount(15, $contributor->seen->projects);
    }

    public function testConsoleCommandSeedsTheDemoAgencyOnce(): void
    {
        $application = new Application(self::bootKernel());
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);

        $status = $tester->run(['command' => 'app:dev:seed', '--members' => '1', '--weeks' => '1']);
        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('owner@demo-agency.test', $tester->getDisplay());

        $status = $tester->run(['command' => 'app:dev:seed', '--members' => '1', '--weeks' => '1']);
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('already exists', $tester->getDisplay());
    }

    public function testConsoleCommandRejectsBadOptions(): void
    {
        $application = new Application(self::bootKernel());
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);

        self::assertSame(Command::INVALID, $tester->run(['command' => 'app:dev:seed', '--weeks' => '0']));
    }

    private function seeder(): DemoWorkspaceSeeder
    {
        self::bootKernel();

        return static::getContainer()->get(DemoWorkspaceSeeder::class);
    }

    private function em(): \Doctrine\ORM\EntityManagerInterface
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(\Doctrine\ORM\EntityManagerInterface::class, $em);

        return $em;
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function inWorkspace(DemoWorkspace $demo, callable $callback): mixed
    {
        $workspace = $this->em()
            ->find($demo->workspace::class, $demo->workspace->getId());

        self::assertNotNull($workspace);

        return static::getContainer()->get(TenantManager::class)->runAs($workspace, $callback);
    }
}
