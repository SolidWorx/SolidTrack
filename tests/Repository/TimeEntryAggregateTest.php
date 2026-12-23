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

use App\Domain\Report\ReportQuery;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Repository\TimeEntryRepository;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(TimeEntryRepository::class)]
#[CoversClass(ReportQuery::class)]
final class TimeEntryAggregateTest extends WorkspaceTestCase
{
    private EntityManagerInterface $em;

    private TimeEntryRepository $repository;

    private ReportQuery $reportQuery;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = $this->entityManager();
        $this->repository = $this->em->getRepository(TimeEntry::class);
        $this->reportQuery = static::getContainer()->get(ReportQuery::class);
        $this->enterWorkspace($this->createWorkspace());
    }

    public function testAggregateByProjectSumsTrackedTimeAndBillableEarnings(): void
    {
        $user = $this->createUser('owner@example.test');
        $client = $this->persistClient('Acme', 'USD');
        $project = $this->createProject('Website', $client, 100.0);

        // 2h billable -> $200, 1h non-billable -> $0.
        $this->createEntry($user, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00', true);
        $this->createEntry($user, $project, '2026-05-11 09:00:00', '2026-05-11 10:00:00', false);
        $this->em->flush();

        $summaries = $this->reportQuery->usageByProject($user, null, null);
        $key = $this->projectKey($project);

        self::assertArrayHasKey($key, $summaries);
        self::assertEqualsWithDelta(3.0, $summaries[$key]->totalDuration->totalHours, 0.001);
        self::assertEqualsWithDelta(2.0, $summaries[$key]->billableDuration->totalHours, 0.001);
        self::assertEqualsWithDelta(200.0, $summaries[$key]->amount, 0.001);
        self::assertSame('USD', $summaries[$key]->currency);
    }

    public function testProjectWithoutRateEarnsNothing(): void
    {
        $user = $this->createUser('owner@example.test');
        $client = $this->persistClient('Acme', 'USD');
        $project = $this->createProject('Internal', $client, null);

        $this->createEntry($user, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00', true);
        $this->em->flush();

        $summaries = $this->reportQuery->usageByProject($user, null, null);
        $key = $this->projectKey($project);

        self::assertEqualsWithDelta(0.0, $summaries[$key]->amount, 0.001);
        self::assertEqualsWithDelta(2.0, $summaries[$key]->totalDuration->totalHours, 0.001);
    }

    public function testRangeFilterExcludesEntriesOutsideWindow(): void
    {
        $user = $this->createUser('owner@example.test');
        $client = $this->persistClient('Acme', 'USD');
        $project = $this->createProject('Website', $client, 100.0);

        $this->createEntry($user, $project, '2026-04-30 09:00:00', '2026-04-30 11:00:00', true); // April
        $this->createEntry($user, $project, '2026-05-10 09:00:00', '2026-05-10 12:00:00', true); // May
        $this->em->flush();

        $from = CarbonImmutable::parse('2026-05-01 00:00:00');
        $to = CarbonImmutable::parse('2026-05-31 23:59:59');

        $summaries = $this->reportQuery->usageByProject($user, $from, $to);
        $key = $this->projectKey($project);

        self::assertCount(1, $summaries);
        self::assertEqualsWithDelta(3.0, $summaries[$key]->totalDuration->totalHours, 0.001);
        $lastActivity = $summaries[$key]->lastActivity;
        self::assertNotNull($lastActivity);
        self::assertSame('2026-05-10', $lastActivity->format('Y-m-d'));
    }

    public function testAggregateIsScopedToTheGivenUser(): void
    {
        $owner = $this->createUser('owner@example.test');
        $other = $this->createUser('other@example.test');
        $client = $this->persistClient('Acme', 'USD');
        $project = $this->createProject('Website', $client, 100.0);

        $this->createEntry($owner, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00', true);
        $this->createEntry($other, $project, '2026-05-10 09:00:00', '2026-05-10 15:00:00', true);
        $this->em->flush();

        $summaries = $this->reportQuery->usageByProject($owner, null, null);
        $key = $this->projectKey($project);

        self::assertEqualsWithDelta(2.0, $summaries[$key]->totalDuration->totalHours, 0.001);
    }

    public function testAggregateByClientGroupsAcrossProjects(): void
    {
        $user = $this->createUser('owner@example.test');
        $client = $this->persistClient('Acme', 'EUR');
        $projectA = $this->createProject('Site', $client, 100.0);
        $projectB = $this->createProject('App', $client, 50.0);

        $this->createEntry($user, $projectA, '2026-05-10 09:00:00', '2026-05-10 11:00:00', true); // 2h * 100 = 200
        $this->createEntry($user, $projectB, '2026-05-11 09:00:00', '2026-05-11 13:00:00', true); // 4h * 50 = 200
        $this->em->flush();

        $summaries = $this->reportQuery->usageByClient($user, null, null);
        $key = $this->clientKey($client);

        self::assertEqualsWithDelta(6.0, $summaries[$key]->totalDuration->totalHours, 0.001);
        self::assertEqualsWithDelta(400.0, $summaries[$key]->amount, 0.001);
        self::assertSame('EUR', $summaries[$key]->currency);
    }

    public function testAggregateForProjectScopesToProjectUserAndComputesEarnings(): void
    {
        $owner = $this->createUser('owner@example.test');
        $other = $this->createUser('other@example.test');
        $client = $this->persistClient('Acme', 'USD');
        $project = $this->createProject('Website', $client, 100.0);
        $otherProject = $this->createProject('Mobile', $client, 100.0);

        // 2h billable -> $200, 1h non-billable -> $0.
        $this->createEntry($owner, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00', true);
        $this->createEntry($owner, $project, '2026-05-12 09:00:00', '2026-05-12 10:00:00', false);
        // Noise that must be excluded.
        $this->createEntry($other, $project, '2026-05-10 09:00:00', '2026-05-10 15:00:00', true);
        $this->createEntry($owner, $otherProject, '2026-05-10 09:00:00', '2026-05-10 13:00:00', true);
        $this->em->flush();

        $summary = $this->reportQuery->usageForProject($owner, $project);

        self::assertEqualsWithDelta(3.0, $summary->totalDuration->totalHours, 0.001);
        self::assertEqualsWithDelta(2.0, $summary->billableDuration->totalHours, 0.001);
        self::assertEqualsWithDelta(200.0, $summary->amount, 0.001);
        self::assertSame('USD', $summary->currency);
        self::assertNotNull($summary->lastActivity);
        self::assertSame('2026-05-12', $summary->lastActivity->format('Y-m-d'));
    }

    public function testAggregateForProjectReturnsEmptyWhenNoEntries(): void
    {
        $user = $this->createUser('owner@example.test');
        $client = $this->persistClient('Acme', 'EUR');
        $project = $this->createProject('Idle', $client, 100.0);
        $this->em->flush();

        $summary = $this->reportQuery->usageForProject($user, $project);

        self::assertFalse($summary->hasActivity());
        self::assertEqualsWithDelta(0.0, $summary->totalDuration->totalHours, 0.001);
        self::assertSame('EUR', $summary->currency);
    }

    public function testCountAndEarliestDateAreScopedToProjectAndUser(): void
    {
        $owner = $this->createUser('owner@example.test');
        $other = $this->createUser('other@example.test');
        $client = $this->persistClient('Acme', 'USD');
        $project = $this->createProject('Website', $client, 100.0);
        $otherProject = $this->createProject('Mobile', $client, 100.0);

        $this->createEntry($owner, $project, '2026-05-10 09:00:00', '2026-05-10 11:00:00', true);
        $this->createEntry($owner, $project, '2026-03-01 09:00:00', '2026-03-01 10:00:00', true);
        $this->createEntry($other, $project, '2026-01-01 09:00:00', '2026-01-01 10:00:00', true);
        $this->createEntry($owner, $otherProject, '2026-02-01 09:00:00', '2026-02-01 10:00:00', true);
        $this->em->flush();

        self::assertSame(2, $this->repository->countCompletedForProjectAndUser($owner, $project));

        $earliest = $this->repository->earliestEntryDateForProjectAndUser($owner, $project);
        self::assertNotNull($earliest);
        self::assertSame('2026-03-01', $earliest->format('Y-m-d'));
    }

    public function testEarliestDateIsNullWhenProjectHasNoEntries(): void
    {
        $user = $this->createUser('owner@example.test');
        $client = $this->persistClient('Acme', 'USD');
        $project = $this->createProject('Idle', $client, 100.0);
        $this->em->flush();

        self::assertNull($this->repository->earliestEntryDateForProjectAndUser($user, $project));
        self::assertSame(0, $this->repository->countCompletedForProjectAndUser($user, $project));
    }

    private function projectKey(Project $project): string
    {
        $id = $project->getId();
        self::assertNotNull($id);

        return $id->toRfc4122();
    }

    private function clientKey(Client $client): string
    {
        $id = $client->getId();
        self::assertNotNull($id);

        return $id->toRfc4122();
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

    private function persistClient(string $name, string $currency): Client
    {
        $client = new Client();
        $client->setName($name)
            ->setCurrency($currency);
        $this->em->persist($client);

        return $client;
    }

    private function createProject(string $name, Client $client, ?float $rate): Project
    {
        $project = new Project();
        $project->setName($name);
        $project->setClient($client);
        $project->setHourlyRate($rate);
        $this->em->persist($project);

        return $project;
    }

    private function createEntry(
        User $user,
        Project $project,
        string $start,
        string $end,
        bool $billable,
    ): TimeEntry {
        $entry = new TimeEntry();
        $entry->setUser($user)
            ->setProject($project)
            ->setStartedAt(CarbonImmutable::parse($start))
            ->setEndedAt(CarbonImmutable::parse($end))
            ->setBillable($billable)
            ->setStatus(TimeEntryStatus::COMPLETED)
            ->setSource(TimeEntrySource::Manual);
        $this->em->persist($entry);

        return $entry;
    }
}
