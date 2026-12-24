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

namespace App\Tests\Twig\Components;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Enum\TimeEntrySource;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Components\DashboardStats;
use App\Twig\Components\ReportDetailed;
use App\Twig\Components\ReportSummary;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The dashboard and report totals come from SQL sums, per currency, with the running timer added to the present.
 */
#[CoversClass(DashboardStats::class)]
#[CoversClass(ReportSummary::class)]
#[CoversClass(ReportDetailed::class)]
final class TotalsComponentsTest extends WorkspaceTestCase
{
    use InteractsWithLiveComponents;
    use CreatesWorkspaceData;

    private KernelBrowser $browser;

    private Tenant $workspace;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->workspace = $this->createWorkspace('Acme Workspace');
    }

    public function testTheRunningTimerCountsTowardsTodayAndThisWeek(): void
    {
        $member = $this->createMember($this->workspace, workspaceRole: 'owner');
        // Started an hour ago, so it is part of today unless the test runs in the first hour after midnight.
        $this->createRunningEntryIn($this->workspace, $member);
        $startedAt = CarbonImmutable::now()->subHour();

        $this->loginAs($this->browser, $member);
        $html = $this->createLiveComponent('DashboardStats')
            ->actingAs($member)
            ->render()
            ->toString();

        if ($startedAt->isToday()) {
            self::assertMatchesRegularExpression('~Today.*?1h~s', $html);
            self::assertMatchesRegularExpression('~This week.*?1h~s', $html);
        } else {
            self::markTestSkipped('The timer started before midnight, so it does not belong to today.');
        }
    }

    public function testTheDashboardShowsNoTimeWithoutEntries(): void
    {
        $member = $this->createMember($this->workspace, workspaceRole: 'owner');

        $this->loginAs($this->browser, $member);
        $html = $this->createLiveComponent('DashboardStats')
            ->actingAs($member)
            ->render()
            ->toString();

        self::assertStringNotContainsString('1h', $html);
    }

    public function testReportAmountsAreShownPerCurrencyAndNeverAddedTogether(): void
    {
        $member = $this->createMember($this->workspace, workspaceRole: 'owner');
        $dollars = $this->rateProject('Site', 'USD', '100');
        $euros = $this->rateProject('Portal', 'EUR', '80');
        $this->billableHour($member, $dollars);
        $this->billableHour($member, $euros);

        $this->loginAs($this->browser, $member);
        foreach (['ReportSummary', 'ReportDetailed'] as $component) {
            $html = $this->createLiveComponent($component, ['from' => '2020-01-01', 'to' => '2099-01-01'])
                ->actingAs($member)
                ->render()
                ->toString();

            self::assertStringContainsString('$100.00', $html, $component);
            self::assertStringContainsString('€80.00', $html, $component);
            self::assertStringNotContainsString('180.00', $html, $component);
        }
    }

    private function rateProject(string $name, string $currency, string $rate): Project
    {
        $project = $this->inWorkspace($this->workspace, function () use ($name, $currency, $rate): Project {
            $client = new Client();
            $client->setName('Client ' . $name)
                ->setCurrency($currency);
            $this->entityManager()
                ->persist($client);

            $project = new Project();
            $project->setName($name);
            $project->setClient($client);
            $project->setRate(Money::of($rate, $project->getCurrency()));
            $this->entityManager()
                ->persist($project);
            $this->entityManager()
                ->flush();

            return $project;
        });

        return $project;
    }

    private function billableHour(\App\Entity\User $member, Project $project): void
    {
        $this->inWorkspace($this->workspace, function () use ($member, $project): void {
            $entry = new TimeEntry();
            $entry->setUser($member)
                ->setProject($project)
                ->reschedule(CarbonImmutable::now()->subHours(3), CarbonImmutable::now()->subHours(2))
                ->setBillable(true)
                ->setSource(TimeEntrySource::Manual);
            $this->entityManager()
                ->persist($entry);
            $this->entityManager()
                ->flush();
        });
    }
}
