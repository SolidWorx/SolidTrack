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

namespace App\Tests\Repository;

use App\Domain\Rate\AmountCalculator;
use App\Domain\Rate\DefaultCurrency;
use App\Domain\Rate\RateBucket;
use App\Domain\Report\ReportQuery;
use App\Domain\Seed\DemoWorkspaceSeeder;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use function round;

/**
 * Proves that the totals the repository computes in SQL equal what the original implementation
 * produced by loading every entry and folding it in PHP: durations to the second, amounts per
 * currency. The reference fold below is that original algorithm, working on the hydrated entries
 * and on their start and end timestamps rather than on the persisted duration.
 */
#[CoversClass(ReportQuery::class)]
final class TimeEntryTotalsEquivalenceTest extends WorkspaceTestCase
{
    private EntityManagerInterface $em;

    private ReportQuery $reportQuery;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = $this->entityManager();
        $this->reportQuery = static::getContainer()->get(ReportQuery::class);
    }

    public function testSqlTotalsEqualThePhpFoldForAMixedFixtureSet(): void
    {
        $this->enterWorkspace($this->createWorkspace());

        $user = $this->createUser('owner@example.test');
        $other = $this->createUser('other@example.test');

        $usd = $this->persistClient('Acme', 'USD');
        $eur = $this->persistClient('Umbrella', 'EUR');
        $none = $this->persistClient('No currency', null);

        $site = $this->persistProject('Site', $usd, '100');
        $app = $this->persistProject('App', $usd, '55.5');
        $portal = $this->persistProject('Portal', $eur, '80');
        $retainer = $this->persistProject('Retainer', $eur, null);
        $legacy = $this->persistProject('Legacy', $none, '12.25');

        // Odd second counts on purpose: 59m17s, 1h0m1s, 3h59m59s and so on.
        $this->persistEntry($user, $site, '2026-05-04 09:00:00', '2026-05-04 09:59:17', true);
        $this->persistEntry($user, $site, '2026-05-04 13:00:00', '2026-05-04 14:00:01', false);
        $this->persistEntry($user, $site, '2026-05-31 20:00:00', '2026-06-01 03:59:59', true); // crosses midnight
        $this->persistEntry($user, $app, '2026-05-05 08:15:30', '2026-05-05 10:02:11', true);
        $this->persistEntry($user, $app, '2026-05-06 08:00:00', '2026-05-06 08:00:07', true);
        $this->persistEntry($user, $portal, '2026-05-06 10:00:00', '2026-05-06 12:30:45', true);
        $this->persistEntry($user, $portal, '2026-05-07 10:00:00', '2026-05-07 11:11:11', false);
        $this->persistEntry($user, $retainer, '2026-05-07 14:00:00', '2026-05-07 17:00:00', true); // no rate
        $this->persistEntry($user, $legacy, '2026-05-08 09:00:00', '2026-05-08 10:20:20', true);
        $this->persistEntry($user, $site, '2026-03-02 09:00:00', '2026-03-02 17:00:00', true); // outside May
        $this->persistEntry($user, $portal, '2026-07-01 09:00:00', '2026-07-01 10:00:00', true); // outside May
        $this->persistEntry($user, null, '2026-05-09 09:00:00', '2026-05-09 10:00:00', true); // no project
        $this->persistEntry($other, $site, '2026-05-04 09:00:00', '2026-05-04 17:00:00', true); // someone else's

        $running = new TimeEntry();
        $running->reschedule(CarbonImmutable::parse('2026-05-10 09:00:00'), null)
            ->setUser($user)
            ->setProject($site)
            ->setSource(TimeEntrySource::Timer);
        $this->em->persist($running);
        $this->em->flush();

        $may = [CarbonImmutable::parse('2026-05-01 00:00:00'), CarbonImmutable::parse('2026-05-31 23:59:59')];

        foreach ([[null, null], $may] as [$from, $to]) {
            $this->assertEquivalent($user, $from, $to);
            $this->assertEquivalent($other, $from, $to);
        }

        foreach ([$site, $app, $portal, $retainer, $legacy] as $project) {
            $this->assertProjectEquivalent($user, $project, null, null);
            $this->assertProjectEquivalent($user, $project, $may[0], $may[1]);
        }
    }

    public function testSqlTotalsEqualThePhpFoldForTheDemoSeed(): void
    {
        $seeder = static::getContainer()->get(DemoWorkspaceSeeder::class);
        $demo = $seeder->seed(members: 3, weeks: 6, today: CarbonImmutable::parse('2026-06-17 12:00:00'));

        $users = array_map(static fn (User $user) => $user->getId(), $demo->everyone());
        $workspace = $this->em->find($demo->workspace::class, $demo->workspace->getId());
        self::assertNotNull($workspace);

        static::getContainer()->get(TenantManager::class)->runAs($workspace, function () use ($users): void {
            $window = [CarbonImmutable::parse('2026-05-18 00:00:00'), CarbonImmutable::parse('2026-06-07 23:59:59')];

            foreach ($users as $id) {
                $user = $this->em->find(User::class, $id);
                self::assertNotNull($user);

                $this->assertEquivalent($user, null, null);
                $this->assertEquivalent($user, $window[0], $window[1]);
            }
        });
    }

    private function assertEquivalent(User $user, ?DateTimeInterface $from, ?DateTimeInterface $to): void
    {
        $byProject = $this->reportQuery->usageByProject($user, $from, $to);
        $expected = $this->fold($user, $from, $to, static fn (TimeEntry $e): ?array => $e->getProject() instanceof Project
            ? [$e->getProject()->getId()?->toRfc4122() ?? '', $e->getProject()->getClient()?->getCurrency()]
            : null);
        $this->assertSummaries($expected, $byProject);

        $byClient = $this->reportQuery->usageByClient($user, $from, $to);
        $expected = $this->fold($user, $from, $to, static fn (TimeEntry $e): ?array => $e->getProject()?->getClient() instanceof Client
            ? [$e->getProject()->getClient()->getId()?->toRfc4122() ?? '', $e->getProject()->getClient()->getCurrency()]
            : null);
        $this->assertSummaries($expected, $byClient);
    }

    private function assertProjectEquivalent(User $user, Project $project, ?DateTimeInterface $from, ?DateTimeInterface $to): void
    {
        $expected = $this->fold(
            $user,
            $from,
            $to,
            static fn (TimeEntry $e): ?array => $e->getProject()?->getId()?->equals($project->getId()) === true ? ['project', $project->getClient()?->getCurrency()] : null,
        );

        $summary = $this->reportQuery->usageForProject($user, $project, $from, $to);

        if ($expected === []) {
            self::assertFalse($summary->hasActivity());
            self::assertSame(0, (int) round($summary->totalDuration->totalSeconds));
            self::assertSame([], $summary->amounts);

            return;
        }

        $this->assertSummaries($expected, ['project' => $summary]);
    }

    /**
     * @param array<string, array{total: int, billable: int, amounts: list<Money>, last: ?string}> $expected
     * @param array<string, \App\Stats\UsageSummary>                                                           $actual
     */
    private function assertSummaries(array $expected, array $actual): void
    {
        self::assertEqualsCanonicalizing(array_keys($expected), array_keys($actual));

        foreach ($expected as $key => $row) {
            $summary = $actual[$key];

            self::assertSame($row['total'], (int) round($summary->totalDuration->totalSeconds), 'total seconds of ' . $key);
            self::assertSame($row['billable'], (int) round($summary->billableDuration->totalSeconds), 'billable seconds of ' . $key);
            self::assertEquals($row['amounts'], $summary->amounts, 'amounts of ' . $key);
            self::assertSame($row['last'], $summary->lastActivity?->format('Y-m-d H:i:s'), 'last activity of ' . $key);
        }
    }

    /**
     * The original algorithm: load every completed entry, then sum in PHP.
     *
     * @param Closure(TimeEntry): ?array{0: string, 1: ?string} $groupOf the group key and its currency
     *
     * @return array<string, array{total: int, billable: int, amounts: list<Money>, last: ?string}>
     */
    private function fold(User $user, ?DateTimeInterface $from, ?DateTimeInterface $to, Closure $groupOf): array
    {
        $rows = [];
        $buckets = [];

        foreach ($this->em->getRepository(TimeEntry::class)->findAll() as $entry) {
            $start = $entry->getStartedAt();
            $end = $entry->getEndedAt();
            if ($entry->getStatus() !== TimeEntryStatus::COMPLETED || $entry->getUser()?->getId()?->equals($user->getId()) !== true || $start === null || $end === null) {
                continue;
            }

            if ($from instanceof DateTimeInterface && $start < $from) {
                continue;
            }

            if ($to instanceof DateTimeInterface && $start > $to) {
                continue;
            }

            $group = $groupOf($entry);
            if ($group === null) {
                continue;
            }

            [$key] = $group;
            $seconds = $end->getTimestamp() - $start->getTimestamp();
            $rows[$key] ??= ['total' => 0, 'billable' => 0, 'last' => null];
            $rows[$key]['total'] += $seconds;

            if ($entry->isBillable()) {
                $rows[$key]['billable'] += $seconds;
                $rate = $entry->getProject()?->getRate();
                if ($rate instanceof Money) {
                    $buckets[$key][] = new RateBucket($seconds, $rate);
                }
            }

            $last = $end->format('Y-m-d H:i:s');
            if ($rows[$key]['last'] === null || $last > $rows[$key]['last']) {
                $rows[$key]['last'] = $last;
            }
        }

        $folded = [];
        foreach ($rows as $key => $row) {
            $folded[$key] = [
                'total' => $row['total'],
                'billable' => $row['billable'],
                'amounts' => new AmountCalculator()->amounts($buckets[$key] ?? []),
                'last' => $row['last'],
            ];
        }

        return $folded;
    }

    private function createUser(string $email): User
    {
        $user = new User();
        $user->setEmail($email)
            ->setEnabled(true)
            ->setVerified(true)
            ->setRoles(['ROLE_USER']);
        $user->setPassword('hashed');
        $this->em->persist($user);

        return $user;
    }

    private function persistClient(string $name, ?string $currency): Client
    {
        $client = new Client();
        $client->setName($name)
            ->setCurrency($currency ?? DefaultCurrency::CODE);
        $this->em->persist($client);

        return $client;
    }

    private function persistProject(string $name, Client $client, ?string $rate): Project
    {
        $project = new Project();
        $project->setName($name);
        $project->setClient($client);
        $project->setRate($rate === null ? null : Money::of($rate, $project->getCurrency()));
        $this->em->persist($project);

        return $project;
    }

    private function persistEntry(User $user, ?Project $project, string $start, string $end, bool $billable): void
    {
        $entry = new TimeEntry();
        $entry->setUser($user)
            ->setProject($project)
            ->reschedule(CarbonImmutable::parse($start), CarbonImmutable::parse($end))
            ->setBillable($billable)
            ->setSource(TimeEntrySource::Manual);
        $this->em->persist($entry);
    }
}
