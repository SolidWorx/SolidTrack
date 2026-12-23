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

namespace App\Tests\Entity;

use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Enum\TimeEntryStatus;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimeEntry::class)]
final class TimeEntryTest extends TestCase
{
    public function testStringCastUsesTheDescriptionWhenSet(): void
    {
        $entry = (new TimeEntry())->setDescription('Rebuilding the invoice importer');

        self::assertSame('Rebuilding the invoice importer', (string) $entry);
    }

    public function testStringCastFallsBackToTheProjectWhenTheDescriptionIsNull(): void
    {
        $project = new Project();
        $project->setName('Acme redesign');

        $entry = (new TimeEntry())
            ->setProject($project)
            ->setStartedAt(CarbonImmutable::parse('2026-08-30 09:15:00'));

        self::assertSame('Acme redesign', (string) $entry);
    }

    public function testStringCastFallsBackToTheStartTimeWithoutADescriptionOrProject(): void
    {
        $entry = (new TimeEntry())->setStartedAt(CarbonImmutable::parse('2026-08-30 09:15:00'));

        self::assertSame('2026-08-30 09:15', (string) $entry);
    }

    public function testStringCastOfAnEmptyEntryDoesNotThrow(): void
    {
        self::assertSame('', (string) new TimeEntry());
    }

    public function testStringCastTreatsAnEmptyDescriptionAsMissing(): void
    {
        $project = new Project();
        $project->setName('Acme redesign');

        $entry = (new TimeEntry())
            ->setDescription('')
            ->setProject($project);

        self::assertSame('Acme redesign', (string) $entry);
    }

    public function testDateSettersNormalisePlainDateTimesToCarbon(): void
    {
        $entry = (new TimeEntry())
            ->setStartedAt(new DateTimeImmutable('2026-08-30 09:00:00'))
            ->setEndedAt(new DateTimeImmutable('2026-08-30 11:30:00'));

        // The form layer hands over plain DateTimeImmutable instances, but the
        // templates and UserActivity call Carbon-only methods on these values.
        self::assertInstanceOf(CarbonImmutable::class, $entry->getStartedAt());
        self::assertInstanceOf(CarbonImmutable::class, $entry->getEndedAt());
        self::assertTrue($entry->getStartedAt()->isSameAs('Y-m-d H:i', CarbonImmutable::parse('2026-08-30 09:00:00')));
    }

    public function testDateSettersAcceptNull(): void
    {
        // The manual-entry form maps an empty datetime field to null before the
        // NotNull constraint gets a chance to report it, so the setters must not
        // blow up on the way through.
        $entry = (new TimeEntry())->setStartedAt(null)
            ->setEndedAt(null);

        self::assertNull($entry->getStartedAt());
        self::assertNull($entry->getEndedAt());
    }

    public function testDateSettersPreserveCarbonInstancesUnchanged(): void
    {
        $start = CarbonImmutable::parse('2026-08-30 09:00:00');

        $entry = (new TimeEntry())->setStartedAt($start);

        $startedAt = $entry->getStartedAt();

        self::assertNotNull($startedAt);
        self::assertTrue($start->equalTo($startedAt));
    }

    public function testTheDurationIsNullWhileTheEntryIsRunning(): void
    {
        $entry = (new TimeEntry())->reschedule(CarbonImmutable::parse('2026-08-30 09:00:00'), null);

        self::assertSame(TimeEntryStatus::RUNNING, $entry->getStatus());
        self::assertNull($entry->getDurationSeconds());
        self::assertNull($entry->getDuration());
    }

    public function testCompleteStopsTheEntryAndStoresTheDurationInSeconds(): void
    {
        $entry = (new TimeEntry())->reschedule(CarbonImmutable::parse('2026-08-30 09:00:00'), null);

        $entry->complete(CarbonImmutable::parse('2026-08-30 10:00:07'));

        self::assertSame(TimeEntryStatus::COMPLETED, $entry->getStatus());
        self::assertSame(3607, $entry->getDurationSeconds());
        self::assertSame(3607, (int) $entry->getDuration()?->totalSeconds);
    }

    public function testRescheduleRecomputesTheDuration(): void
    {
        $entry = (new TimeEntry())->reschedule(
            CarbonImmutable::parse('2026-08-30 09:00:00'),
            CarbonImmutable::parse('2026-08-30 10:00:00'),
        );
        self::assertSame(3600, $entry->getDurationSeconds());

        $entry->reschedule(CarbonImmutable::parse('2026-08-30 09:00:00'), CarbonImmutable::parse('2026-08-30 09:15:30'));

        self::assertSame(930, $entry->getDurationSeconds());
        self::assertSame(TimeEntryStatus::COMPLETED, $entry->getStatus());
    }

    public function testTheDateSettersKeepTheDurationInStep(): void
    {
        $entry = (new TimeEntry())
            ->setStartedAt(new DateTimeImmutable('2026-08-30 09:00:00'))
            ->setEndedAt(new DateTimeImmutable('2026-08-30 09:30:00'));

        self::assertSame(1800, $entry->getDurationSeconds());

        $entry->setEndedAt(null);

        self::assertNull($entry->getDurationSeconds());
    }

    public function testElapsedSecondsOnlyApplyToARunningEntry(): void
    {
        $now = CarbonImmutable::parse('2026-08-30 09:10:00');
        $running = (new TimeEntry())->reschedule(CarbonImmutable::parse('2026-08-30 09:00:00'), null);
        $done = (new TimeEntry())->reschedule(CarbonImmutable::parse('2026-08-30 08:00:00'), CarbonImmutable::parse('2026-08-30 08:30:00'));

        self::assertSame(600, $running->elapsedSeconds($now));
        self::assertNull($done->elapsedSeconds($now));
    }
}
