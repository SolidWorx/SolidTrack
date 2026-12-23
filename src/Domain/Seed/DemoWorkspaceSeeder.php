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

use App\Domain\Time\TimeContext;
use App\Domain\Workspace\WorkspaceProvisioner;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Randomizer;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use function count;
use function sprintf;

/**
 * Builds the "Demo Agency" workspace that development and manual testing run against.
 *
 * The data is deterministic for a given seed so screenshots and bug reports are reproducible.
 * Days and weeks are cut in the workspace timezone.
 * @see \App\Tests\Domain\Seed\DemoWorkspaceSeederTest
 */
final readonly class DemoWorkspaceSeeder
{
    public const string WORKSPACE_NAME = 'Demo Agency';

    public const string PASSWORD = 'demo-password';

    private const int DEFAULT_SEED = 20260101;

    /**
     * The roles of the first members, in order: one admin and one manager, the rest are members.
     *
     * @var list<string>
     */
    private const array MEMBER_ROLES = ['admin', 'manager'];

    /**
     * @var list<array{string, string}>
     */
    private const array CLIENTS = [
        ['Acme Corporation', 'USD'],
        ['Globex', 'USD'],
        ['Initech', 'USD'],
        ['Umbrella Studios', 'EUR'],
        ['Stark Industries', 'EUR'],
        ['Wayne Enterprises', 'EUR'],
    ];

    /**
     * @var list<string>
     */
    private const array PROJECT_NAMES = [
        'Website redesign', 'Mobile app', 'Brand identity', 'Marketing site', 'Customer portal',
        'API integration', 'Data migration', 'Analytics dashboard', 'Support retainer', 'Design system',
        'Onboarding flow', 'Email campaign', 'Security audit', 'Performance tuning', 'Documentation',
    ];

    /**
     * @var list<array{string, string}>
     */
    private const array TAGS = [
        ['Development', '#206bc4'], ['Design', '#ae3ec9'], ['Meeting', '#f76707'], ['Review', '#2fb344'],
        ['Planning', '#d6336c'], ['Support', '#4299e1'], ['Research', '#74b816'], ['Admin', '#868e96'],
    ];

    /**
     * @var list<string>
     */
    private const array DESCRIPTIONS = [
        'Implement feature', 'Fix bug', 'Code review', 'Client call', 'Sprint planning', 'Design mockups',
        'Write documentation', 'Refactor module', 'Team sync', 'Investigate issue', 'Deploy release',
        'Prepare estimate', 'Update dependencies', 'Write tests', 'Triage support requests',
    ];

    /**
     * @param iterable<DemoSeedContributor> $contributors
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceProvisioner $workspaces,
        private TenantManager $tenantManager,
        private UserPasswordHasherInterface $passwordHasher,
        private TimeContext $timeContext,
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
        $workspace = $this->timeContext->workspace();
        $today = $this->timeContext->dayOf($today ?? $this->timeContext->now($workspace), $workspace)->localStart();

        $demo = $this->entityManager->wrapInTransaction(function () use ($members, $weeks, $today, $random): DemoWorkspace {
            $owner = $this->createUser('owner@demo-agency.test', 'Olivia', 'Owner');
            $team = [];
            for ($i = 1; $i <= $members; ++$i) {
                $team[] = $this->createUser(sprintf('member%d@demo-agency.test', $i), 'Member', (string) $i);
            }

            $workspace = $this->workspaces->create(self::WORKSPACE_NAME, $owner);
            foreach ($team as $index => $member) {
                $this->workspaces->addMember($workspace, $member, self::MEMBER_ROLES[$index] ?? UserTenant::DEFAULT_ROLE);
            }

            $this->entityManager->flush();

            return $this->tenantManager->runAs($workspace, function () use ($workspace, $owner, $team, $weeks, $today, $random): DemoWorkspace {
                $clients = $this->createClients();
                $projects = $this->createProjects($clients, $random);
                $tags = $this->createTags();
                $demo = new DemoWorkspace($workspace, $owner, $team, $clients, $projects, $tags);

                $this->createTimeEntries($demo, $weeks, $today, $random);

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
     * @return list<Client>
     */
    private function createClients(): array
    {
        $clients = [];
        foreach (self::CLIENTS as [$name, $currency]) {
            $client = new Client();
            $client->setName($name)
                ->setCurrency($currency);
            $this->entityManager->persist($client);
            $clients[] = $client;
        }

        return $clients;
    }

    /**
     * @param list<Client> $clients
     *
     * @return list<Project>
     */
    private function createProjects(array $clients, Randomizer $random): array
    {
        $rates = [null, 60, 75, 90, 110, 140];
        $projects = [];
        foreach (self::PROJECT_NAMES as $index => $name) {
            $project = new Project();
            $project->setName($name);
            $project->setClient($clients[$index % count($clients)])
                ->setColor(self::TAGS[$index % count(self::TAGS)][1]);
            $rate = $rates[$random->getInt(0, count($rates) - 1)];
            $project->setRate($rate === null ? null : Money::of($rate, $project->getCurrency()));
            $this->entityManager->persist($project);
            $projects[] = $project;
        }

        return $projects;
    }

    /**
     * @return list<Tag>
     */
    private function createTags(): array
    {
        $tags = [];
        foreach (self::TAGS as [$name, $color]) {
            $tag = new Tag();
            $tag->setName($name)
                ->setColor($color);
            $this->entityManager->persist($tag);
            $tags[] = $tag;
        }

        return $tags;
    }

    private function createTimeEntries(DemoWorkspace $demo, int $weeks, CarbonImmutable $today, Randomizer $random): void
    {
        $firstDay = $this->timeContext->weekOf($today->subWeeks($weeks), $this->timeContext->workspace())->localStart();

        foreach ($demo->everyone() as $user) {
            $day = $firstDay;
            while ($day < $today) {
                if ($day->isWeekday()) {
                    $this->createDay($demo, $user, $day, $random);
                }

                $day = $day->addDay();
            }

            $this->entityManager->flush();
        }

        $this->createRunningTimer($demo);
    }

    /**
     * A working day of 6 to 8.5 hours in blocks of 15 to 120 minutes, with the odd late-night block
     * that runs past midnight.
     */
    private function createDay(DemoWorkspace $demo, User $user, CarbonImmutable $day, Randomizer $random): void
    {
        $remaining = $random->getInt(24, 34); // quarter hours: 6h to 8.5h
        $cursor = $day->setTime(8, 0)
            ->addMinutes(15 * $random->getInt(0, 6));

        while ($remaining > 0) {
            $quarters = min($remaining, $random->getInt(1, 8));
            $end = $cursor->addMinutes($quarters * 15);
            $this->createEntry($demo, $user, $cursor, $end, $random);

            $remaining -= $quarters;
            $cursor = $end->addMinutes(15 * $random->getInt(0, 2));
        }

        if ($random->getInt(1, 40) === 1) {
            $start = $day->setTime(22, 0)
                ->addMinutes(15 * $random->getInt(0, 6));
            $this->createEntry($demo, $user, $start, $start->addMinutes(15 * $random->getInt(6, 12)), $random);
        }
    }

    private function createEntry(DemoWorkspace $demo, User $user, CarbonImmutable $start, CarbonImmutable $end, Randomizer $random): void
    {
        $entry = new TimeEntry();
        $entry->setUser($user)
            ->setProject($demo->projects[$random->getInt(0, count($demo->projects) - 1)])
            ->reschedule($start, $end)
            ->setBillable($random->getInt(1, 5) !== 1)
            ->setDescription(self::DESCRIPTIONS[$random->getInt(0, count(self::DESCRIPTIONS) - 1)])
            ->setSource($random->getInt(1, 4) === 1 ? TimeEntrySource::Timer : TimeEntrySource::Manual);
        $entry->addTag($demo->tags[$random->getInt(0, count($demo->tags) - 1)]);

        $this->entityManager->persist($entry);
    }

    /**
     * The owner has a timer running right now, so the "active tracker" screens have something to show.
     */
    private function createRunningTimer(DemoWorkspace $demo): void
    {
        $entry = new TimeEntry();
        $entry->setUser($demo->owner)
            ->setProject($demo->projects[0])
            ->reschedule(CarbonImmutable::now()->subMinutes(25), endedAt: null)
            ->setBillable(billable: true)
            ->setDescription('Working on the demo')
            ->setSource(TimeEntrySource::Timer);
        $this->entityManager->persist($entry);
    }
}
