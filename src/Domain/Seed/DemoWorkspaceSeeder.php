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

namespace App\Domain\Seed;

use App\Domain\Workspace\WorkspaceProvisioner;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use App\Enum\TimeEntryType;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Faker\Factory;
use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Randomizer;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use function count;
use function sprintf;
use function ucfirst;

/**
 * Builds the "Demo Agency" workspace that development and manual testing run against.
 *
 * The data is deterministic for a given seed so screenshots and bug reports are reproducible.
 * Day boundaries are UTC: users have no timezone setting yet.
 * @see \App\Tests\Domain\Seed\DemoWorkspaceSeederTest
 */
final readonly class DemoWorkspaceSeeder
{
    public const string WORKSPACE_NAME = 'Demo Agency';

    public const string PASSWORD = 'demo-password';

    private const int DEFAULT_SEED = 20260101;

    /**
     * @var list<string>
     */
    private const array CLIENT_CURRENCIES = ['USD', 'USD', 'USD', 'EUR', 'EUR', 'EUR'];

    private const int PROJECT_COUNT = 15;

    private const int TAG_COUNT = 8;

    private const int DESCRIPTION_COUNT = 50;

    /**
     * @param iterable<DemoSeedContributor> $contributors
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceProvisioner $workspaces,
        private TenantManager $tenantManager,
        private UserPasswordHasherInterface $passwordHasher,
        #[AutowireIterator(tag: DemoSeedContributor::TAG)]
        private iterable $contributors = [],
    ) {
    }

    public function exists(): bool
    {
        return $this->workspaces->findByName(self::WORKSPACE_NAME) instanceof Tenant;
    }

    /**
     * @param int $members number of members besides the owner
     * @param int $weeks   how many weeks of history to generate, ending today
     */
    public function seed(int $members = 5, int $weeks = 12, ?DateTimeInterface $today = null, int $seed = self::DEFAULT_SEED): DemoWorkspace
    {
        if ($members < 0 || $weeks < 1) {
            throw new InvalidArgumentException('Use zero or more members and at least one week.');
        }

        $random = new Randomizer(new Mt19937($seed));
        $fake = $this->fakeValues($members + 1, $seed);
        $today = CarbonImmutable::instance($today ?? CarbonImmutable::now())->startOfDay();

        $demo = $this->entityManager->wrapInTransaction(function () use ($members, $weeks, $today, $random, $fake): DemoWorkspace {
            $owner = $this->createUser('owner@demo-agency.test', ...$fake['people'][0]);
            $team = [];
            for ($i = 1; $i <= $members; ++$i) {
                // Roles arrive later; every member is a plain member for now.
                $team[] = $this->createUser(sprintf('member%d@demo-agency.test', $i), ...$fake['people'][$i]);
            }

            $workspace = $this->workspaces->create(self::WORKSPACE_NAME, $owner);
            foreach ($team as $member) {
                $this->workspaces->addMember($workspace, $member);
            }

            $this->entityManager->flush();

            return $this->tenantManager->runAs($workspace, function () use ($workspace, $owner, $team, $weeks, $today, $random, $fake): DemoWorkspace {
                $clients = $this->createClients($fake['clients']);
                $projects = $this->createProjects($fake['projects'], $clients, $random);
                $tags = $this->createTags($fake['tags']);
                $demo = new DemoWorkspace($workspace, $owner, $team, $clients, $projects, $tags);

                $this->createTimeEntries($demo, $weeks, $today, $random, $fake['descriptions']);

                foreach ($this->contributors as $contributor) {
                    $contributor->seed($demo, $random);
                }

                $this->entityManager->flush();

                return $demo;
            });
        });

        $this->entityManager->clear();

        return $demo;
    }

    /**
     * Faker draws from PHP's global mt_rand() state, which the framework uses as well. Everything is
     * generated here, before any I/O, so that nothing else can shift the sequence.
     *
     * @return array{
     *     people: list<array{string, string}>,
     *     clients: list<array{string, string}>,
     *     projects: list<array{string, string}>,
     *     tags: list<array{string, string}>,
     *     descriptions: list<string>,
     * }
     */
    private function fakeValues(int $people, int $seed): array
    {
        $faker = Factory::create();
        $faker->seed($seed);

        $fake = [
            'people' => [],
            'clients' => [],
            'projects' => [],
            'tags' => [],
            'descriptions' => [],
        ];

        for ($i = 0; $i < $people; ++$i) {
            $fake['people'][] = [$faker->firstName(), $faker->lastName()];
        }

        foreach (self::CLIENT_CURRENCIES as $currency) {
            $fake['clients'][] = [$faker->unique()->company(), $currency];
        }

        for ($i = 0; $i < self::PROJECT_COUNT; ++$i) {
            $fake['projects'][] = [$faker->unique()->parse('{{catchPhrase}}'), $faker->hexColor()];
        }

        for ($i = 0; $i < self::TAG_COUNT; ++$i) {
            $fake['tags'][] = [ucfirst($faker->unique()->word()), $faker->hexColor()];
        }

        for ($i = 0; $i < self::DESCRIPTION_COUNT; ++$i) {
            $fake['descriptions'][] = ucfirst($faker->parse('{{bs}}'));
        }

        return $fake;
    }

    private function createUser(string $email, string $firstName, string $lastName): User
    {
        $user = new User();
        $user->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setEnabled(enabled: true)
            ->setVerified(verified: true);
        $user->setPassword($this->passwordHasher->hashPassword($user, self::PASSWORD));
        $this->entityManager->persist($user);

        return $user;
    }

    /**
     * @param list<array{string, string}> $values name and currency
     *
     * @return list<Client>
     */
    private function createClients(array $values): array
    {
        $clients = [];
        foreach ($values as [$name, $currency]) {
            $client = new Client();
            $client->setName($name)
                ->setCurrency($currency);
            $this->entityManager->persist($client);
            $clients[] = $client;
        }

        return $clients;
    }

    /**
     * @param list<array{string, string}> $values  name and color
     * @param list<Client>                $clients
     *
     * @return list<Project>
     */
    private function createProjects(array $values, array $clients, Randomizer $random): array
    {
        $rates = [null, 60.0, 75.0, 90.0, 110.0, 140.0];
        $projects = [];
        foreach ($values as $index => [$name, $color]) {
            $project = new Project();
            $project->setName($name);
            $project->setClient($clients[$index % count($clients)])
                ->setHourlyRate($rates[$random->getInt(0, count($rates) - 1)])
                ->setColor($color);
            $this->entityManager->persist($project);
            $projects[] = $project;
        }

        return $projects;
    }

    /**
     * @param list<array{string, string}> $values name and color
     *
     * @return list<Tag>
     */
    private function createTags(array $values): array
    {
        $tags = [];
        foreach ($values as [$name, $color]) {
            $tag = new Tag();
            $tag->setName($name)
                ->setColor($color);
            $this->entityManager->persist($tag);
            $tags[] = $tag;
        }

        return $tags;
    }

    /**
     * @param list<string> $descriptions
     */
    private function createTimeEntries(DemoWorkspace $demo, int $weeks, CarbonImmutable $today, Randomizer $random, array $descriptions): void
    {
        $firstDay = $today->subWeeks($weeks)
            ->startOfWeek();

        foreach ($demo->everyone() as $user) {
            $day = $firstDay;
            while ($day < $today) {
                if ($day->isWeekday()) {
                    $this->createDay($demo, $user, $day, $random, $descriptions);
                }

                $day = $day->addDay();
            }

            $this->entityManager->flush();
        }

        $this->createRunningTimer($demo, $descriptions[0]);
    }

    /**
     * A working day of 6 to 8.5 hours in blocks of 15 to 120 minutes, with the odd late-night block
     * that runs past midnight.
     *
     * @param list<string> $descriptions
     */
    private function createDay(DemoWorkspace $demo, User $user, CarbonImmutable $day, Randomizer $random, array $descriptions): void
    {
        $remaining = $random->getInt(24, 34); // quarter hours: 6h to 8.5h
        $cursor = $day->setTime(8, 0)
            ->addMinutes(15 * $random->getInt(0, 6));

        while ($remaining > 0) {
            $quarters = min($remaining, $random->getInt(1, 8));
            $end = $cursor->addMinutes($quarters * 15);
            $this->createEntry($demo, $user, $cursor, $end, $random, $descriptions);

            $remaining -= $quarters;
            $cursor = $end->addMinutes(15 * $random->getInt(0, 2));
        }

        if ($random->getInt(1, 40) === 1) {
            $start = $day->setTime(22, 0)
                ->addMinutes(15 * $random->getInt(0, 6));
            $this->createEntry($demo, $user, $start, $start->addMinutes(15 * $random->getInt(6, 12)), $random, $descriptions);
        }
    }

    /**
     * @param list<string> $descriptions
     */
    private function createEntry(DemoWorkspace $demo, User $user, CarbonImmutable $start, CarbonImmutable $end, Randomizer $random, array $descriptions): void
    {
        $entry = new TimeEntry();
        $entry->setUser($user)
            ->setProject($demo->projects[$random->getInt(0, count($demo->projects) - 1)])
            ->setDateStart($start)
            ->setDateEnd($end)
            ->setBillable($random->getInt(1, 5) !== 1)
            ->setDescription($descriptions[$random->getInt(0, count($descriptions) - 1)])
            ->setStatus(TimeEntryStatus::COMPLETED)
            ->setEntryType($random->getInt(1, 4) === 1 ? TimeEntryType::TRACKING : TimeEntryType::MANUAL);
        $entry->addTag($demo->tags[$random->getInt(0, count($demo->tags) - 1)]);

        $this->entityManager->persist($entry);
    }

    /**
     * The owner has a timer running right now, so the "active tracker" screens have something to show.
     */
    private function createRunningTimer(DemoWorkspace $demo, string $description): void
    {
        $entry = new TimeEntry();
        $entry->setUser($demo->owner)
            ->setProject($demo->projects[0])
            ->setDateStart(CarbonImmutable::now()->subMinutes(25))
            ->setDateEnd(dateEnd: null)
            ->setBillable(billable: true)
            ->setDescription($description)
            ->setStatus(TimeEntryStatus::TRACKING)
            ->setEntryType(TimeEntryType::TRACKING);
        $this->entityManager->persist($entry);
    }
}
