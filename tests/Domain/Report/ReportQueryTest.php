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

namespace App\Tests\Domain\Report;

use App\Domain\Report\ReportDimension;
use App\Domain\Report\ReportQuery;
use App\Domain\Report\ReportScope;
use App\Domain\Report\TotalsRow;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use function array_map;
use function range;

#[CoversClass(ReportQuery::class)]
#[CoversClass(ReportScope::class)]
final class ReportQueryTest extends WorkspaceTestCase
{
    private EntityManagerInterface $em;

    private ReportQuery $reportQuery;

    private Tenant $workspace;

    private User $user;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = $this->entityManager();
        $this->reportQuery = static::getContainer()->get(ReportQuery::class);
        $this->workspace = $this->createWorkspace();
        $this->enterWorkspace($this->workspace);
        $this->user = $this->createMember($this->workspace);
    }

    public function testARunningEntryAddsItsElapsedTimeToTodaysTotalButNotToTheSqlSum(): void
    {
        $now = CarbonImmutable::parse('2026-06-17 12:00:00');
        $project = $this->project('Site', 'USD', '60');

        $this->entry($project, '2026-06-17 08:00:00', '2026-06-17 09:00:00');
        $running = new TimeEntry();
        $running->reschedule($now->subMinutes(30), null)
            ->setUser($this->user)
            ->setProject($project)
            ->setSource(TimeEntrySource::Timer);
        $this->em->persist($running);
        $this->em->flush();

        $today = new ReportScope($this->user, $now->startOfDay(), $now->endOfDay());

        // Reports never see a running entry: it has no duration yet.
        self::assertSame(3600, $this->reportQuery->periodTotals($today)->totalSeconds);

        $live = $this->reportQuery->livePeriodTotals($today, $now);
        self::assertSame(3600 + 1800, $live->totalSeconds);
        self::assertSame(3600 + 1800, $live->billableSeconds);
        self::assertSame(2, $live->entries);
        self::assertSame(['90.00 USD'], array_map(strval(...), $live->amounts()));
    }

    public function testARunningEntryFromBeforeThePeriodIsNotCounted(): void
    {
        $now = CarbonImmutable::parse('2026-06-17 12:00:00');
        $running = new TimeEntry();
        $running->reschedule($now->subDays(2), null)
            ->setUser($this->user)
            ->setSource(TimeEntrySource::Timer);
        $this->em->persist($running);
        $this->em->flush();

        $today = new ReportScope($this->user, $now->startOfDay(), $now->endOfDay());

        self::assertSame(0, $this->reportQuery->livePeriodTotals($today, $now)->totalSeconds);
    }

    public function testAmountsStaySeparatePerCurrency(): void
    {
        $usd = $this->project('Site', 'USD', '100');
        $eur = $this->project('Portal', 'EUR', '80');
        $other = $this->project('App', 'USD', '50');

        $this->entry($usd, '2026-06-01 09:00:00', '2026-06-01 10:00:00'); // 100 USD
        $this->entry($other, '2026-06-02 09:00:00', '2026-06-02 11:00:00'); // 100 USD
        $this->entry($eur, '2026-06-03 09:00:00', '2026-06-03 10:30:00'); // 120 EUR

        $totals = $this->reportQuery->periodTotals(new ReportScope($this->user));

        // One amount per currency, ordered by currency code, never added together.
        self::assertSame(['120.00 EUR', '200.00 USD'], array_map(strval(...), $totals->amounts()));
        self::assertSame(16200, $totals->totalSeconds);
    }

    public function testEveryGroupCarriesItsRateAndCurrency(): void
    {
        $usd = $this->project('Site', 'USD', '100');
        $client = $usd->getClient();
        self::assertNotNull($client);
        $app = $this->project('App', 'USD', '50', $client);
        $this->entry($usd, '2026-06-01 09:00:00', '2026-06-01 10:00:00');
        $this->entry($app, '2026-06-02 09:00:00', '2026-06-02 11:00:00');

        // Grouped by client, the two rates still come back as separate groups.
        $rows = $this->reportQuery->totals(new ReportScope($this->user), ReportDimension::Client);

        $rates = array_map(static fn (TotalsRow $row): ?int => $row->rateMinor, $rows);
        sort($rates);
        self::assertSame([5000, 10000], $rates);
        foreach ($rows as $row) {
            self::assertSame('USD', $row->currency);
            self::assertTrue($row->clientId?->equals($client->getId()) ?? false);
        }
    }

    public function testTheTagFilterBindsUlidsOnEveryDatabase(): void
    {
        $project = $this->project('Site', 'USD', '100');
        $backend = $this->tag('Backend');
        $design = $this->tag('Design');
        $ops = $this->tag('Ops');

        $this->entry($project, '2026-06-01 09:00:00', '2026-06-01 10:00:00', [$backend]);
        $this->entry($project, '2026-06-02 09:00:00', '2026-06-02 11:00:00', [$design]);
        $this->entry($project, '2026-06-03 09:00:00', '2026-06-03 12:00:00', [$backend, $design]);
        $this->entry($project, '2026-06-04 09:00:00', '2026-06-04 13:00:00', [$ops]);
        $this->entry($project, '2026-06-05 09:00:00', '2026-06-05 14:00:00');

        $backendId = $backend->getId();
        $designId = $design->getId();
        self::assertNotNull($backendId);
        self::assertNotNull($designId);

        $one = new ReportScope($this->user, tagIds: [$backendId]);
        self::assertSame(2, $this->reportQuery->count($one));
        self::assertSame(1 * 3600 + 3 * 3600, $this->reportQuery->periodTotals($one)->totalSeconds);
        self::assertCount(2, $this->reportQuery->entries($one));

        // Several tags match an entry that has any one of them, and an entry is counted once.
        $two = new ReportScope($this->user, tagIds: [$backendId, $designId]);
        self::assertSame(3, $this->reportQuery->count($two));
        self::assertSame(1 * 3600 + 2 * 3600 + 3 * 3600, $this->reportQuery->periodTotals($two)->totalSeconds);

        // Grouped by tag, the filter keeps the groups to the chosen tags.
        $groups = $this->reportQuery->totals($two, ReportDimension::Tag);
        $names = array_map(static fn ($row): ?string => $row->tagName, $groups);
        sort($names);
        self::assertSame(['Backend', 'Design'], $names);
    }

    public function testEntriesComeBackNewestFirstInPagesWithTheirTags(): void
    {
        $project = $this->project('Site', 'USD', '100');
        $tag = $this->tag('Backend');

        foreach (range(1, 5) as $day) {
            $this->entry($project, sprintf('2026-06-%02d 09:00:00', $day), sprintf('2026-06-%02d 10:00:00', $day), $day === 4 ? [$tag] : []);
        }

        $scope = new ReportScope($this->user);

        $first = $this->reportQuery->entries($scope, 1, 2);
        $second = $this->reportQuery->entries($scope, 2, 2);
        $third = $this->reportQuery->entries($scope, 3, 2);

        self::assertSame(['2026-06-05', '2026-06-04'], array_map(static fn ($row): string => $row->startedAt?->format('Y-m-d') ?? '', $first));
        self::assertSame(['2026-06-03', '2026-06-02'], array_map(static fn ($row): string => $row->startedAt?->format('Y-m-d') ?? '', $second));
        self::assertSame(['2026-06-01'], array_map(static fn ($row): string => $row->startedAt?->format('Y-m-d') ?? '', $third));
        self::assertSame(5, $this->reportQuery->count($scope));

        self::assertSame('Site', $first[0]->projectName);
        self::assertSame('Acme Site', $first[0]->clientName);
        self::assertSame(3600, (int) $first[0]->duration?->totalSeconds);
        self::assertSame([], $first[0]->tags);
        self::assertSame(['Backend'], array_map(static fn (Tag $t): string => $t->getName(), $first[1]->tags));
    }

    /**
     * @return iterable<string, array{bool|null, int}>
     */
    public static function billableFilters(): iterable
    {
        yield 'all' => [null, 3 * 3600];
        yield 'billable only' => [true, 2 * 3600];
        yield 'non-billable only' => [false, 3600];
    }

    #[DataProvider('billableFilters')]
    public function testTheBillableFilterNarrowsTheTotals(?bool $billable, int $seconds): void
    {
        $project = $this->project('Site', 'USD', '100');
        $this->entry($project, '2026-06-01 09:00:00', '2026-06-01 11:00:00');
        $this->entry($project, '2026-06-02 09:00:00', '2026-06-02 10:00:00', billable: false);

        $totals = $this->reportQuery->periodTotals(new ReportScope($this->user, billable: $billable));

        self::assertSame($seconds, $totals->totalSeconds);
    }

    public function testTotalsNeverIncludeAnotherWorkspacesEntries(): void
    {
        $project = $this->project('Site', 'USD', '100');
        $this->entry($project, '2026-06-01 09:00:00', '2026-06-01 10:00:00');
        self::assertSame(3600, $this->reportQuery->periodTotals(new ReportScope($this->user))->totalSeconds);

        $outsider = $this->createWorkspace('Other workspace');

        $inOther = $this->inWorkspace($outsider, fn (): array => [
            $this->reportQuery->periodTotals(new ReportScope($this->user))->totalSeconds,
            $this->reportQuery->count(new ReportScope($this->user)),
            $this->reportQuery->entries(new ReportScope($this->user)),
            $this->reportQuery->usageByProject($this->user, null, null),
        ]);

        self::assertSame([0, 0, [], []], $inOther);
    }

    private function project(string $name, string $currency, ?string $rate, ?Client $client = null): Project
    {
        if (! $client instanceof Client) {
            $client = new Client();
            $client->setName('Acme ' . $name)
                ->setCurrency($currency);
            $this->em->persist($client);
        }

        $project = new Project();
        $project->setName($name);
        $project->setClient($client);
        $project->setRate($rate === null ? null : Money::of($rate, $project->getCurrency()));
        $this->em->persist($project);
        $this->em->flush();

        return $project;
    }

    private function tag(string $name): Tag
    {
        $tag = new Tag();
        $tag->setName($name);
        $this->em->persist($tag);
        $this->em->flush();

        return $tag;
    }

    /**
     * @param list<Tag> $tags
     */
    private function entry(Project $project, string $start, string $end, array $tags = [], bool $billable = true): void
    {
        $entry = new TimeEntry();
        $entry->setUser($this->user)
            ->setProject($project)
            ->reschedule(CarbonImmutable::parse($start), CarbonImmutable::parse($end))
            ->setBillable($billable)
            ->setSource(TimeEntrySource::Manual);
        foreach ($tags as $tag) {
            $entry->addTag($tag);
        }

        $this->em->persist($entry);
        $this->em->flush();
    }
}
