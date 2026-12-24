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

use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntrySource;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use App\Twig\Components\ProjectTimeEntries;
use App\Twig\Components\ReportDetailed;
use App\Twig\Components\ReportSummary;
use App\Twig\Extension\DateIntervalExtension;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * Reports cut their days at the user's own midnight, show times on the user's clock and say which
 * timezone that is.
 */
#[CoversClass(ReportDetailed::class)]
#[CoversClass(ReportSummary::class)]
#[CoversClass(ProjectTimeEntries::class)]
#[CoversClass(DateIntervalExtension::class)]
final class ReportTimezoneTest extends WorkspaceTestCase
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

    public function testTheDetailedReportCutsDaysAtTheUsersMidnight(): void
    {
        $member = $this->newYorker();
        // 23:30 on Sunday 11 January in New York; already Monday the 12th in UTC.
        $this->entryAt($member, CarbonImmutable::parse('2026-01-12T04:30:00Z'), 'Late invoice run');

        $sunday = $this->render($member, 'ReportDetailed', '2026-01-11', '2026-01-11');
        self::assertStringContainsString('Dates and times in America/New_York', $sunday);
        self::assertStringContainsString('Late invoice run', $sunday);
        self::assertStringContainsString('23:30', $sunday);
        self::assertStringContainsString('0:45', $sunday);

        $monday = $this->render($member, 'ReportDetailed', '2026-01-12', '2026-01-12');
        self::assertStringNotContainsString('Late invoice run', $monday);
    }

    public function testTheSummaryReportStatesItsTimezone(): void
    {
        $member = $this->newYorker();
        $this->entryAt($member, CarbonImmutable::parse('2026-01-12T04:30:00Z'), 'Late invoice run');

        $html = $this->render($member, 'ReportSummary', '2026-01-11', '2026-01-11');

        self::assertStringContainsString('Dates and times in America/New_York', $html);
        self::assertStringContainsString('45m', $html);
    }

    public function testTheProjectEntriesUseTheUsersClock(): void
    {
        $member = $this->newYorker();
        $project = $this->createProjectIn($this->workspace);
        $this->entryAt($member, CarbonImmutable::parse('2026-01-12T04:30:00Z'), 'Late invoice run', $project);

        $this->loginAs($this->browser, $member);
        $html = $this->createLiveComponent('ProjectTimeEntries', [
            'projectId' => (string) $project->getId(),
            'from' => '2026-01-11',
            'to' => '2026-01-11',
        ])
            ->actingAs($member)
            ->render()
            ->toString();

        self::assertStringContainsString('Dates and times in America/New_York', $html);
        self::assertStringContainsString('Late invoice run', $html);
        self::assertStringContainsString('23:30', $html);
    }

    public function testDurationsAreHoursAndMinutes(): void
    {
        $extension = new DateIntervalExtension();

        self::assertSame('0:45', $extension->duration(2700));
        self::assertSame('31:05', $extension->duration(31 * 3600 + 5 * 60 + 59));
        self::assertSame('1:30', $extension->duration(\Carbon\CarbonInterval::minutes(90)));
        self::assertSame('', $extension->duration(null));
    }

    private function render(User $member, string $component, string $from, string $to): string
    {
        $this->loginAs($this->browser, $member);

        return $this->createLiveComponent($component, ['from' => $from, 'to' => $to])
            ->actingAs($member)
            ->render()
            ->toString();
    }

    private function newYorker(): User
    {
        $member = $this->createMember($this->workspace, workspaceRole: 'owner');
        $member->setTimezone('America/New_York');
        $this->entityManager()
            ->flush();

        return $member;
    }

    private function entryAt(User $user, CarbonImmutable $startedAt, string $description, ?\App\Entity\Project $project = null): void
    {
        $this->inWorkspace($this->workspace, function () use ($user, $startedAt, $description, $project): void {
            $entry = new TimeEntry();
            $entry->setUser($user)
                ->setProject($project)
                ->setDescription($description)
                ->reschedule($startedAt, $startedAt->addMinutes(45))
                ->setSource(TimeEntrySource::Manual);
            $this->entityManager()
                ->persist($entry);
            $this->entityManager()
                ->flush();
        });
    }
}
