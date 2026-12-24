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

namespace App\Tests\Domain\TimeTracking\Fake;

use App\Domain\Time\Period;
use App\Domain\TimeTracking\EntrySnapshot;
use App\Domain\TimeTracking\TimeEntryStore;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use DateTimeInterface;
use Override;
use function array_values;
use function spl_object_id;

/**
 * Keeps entries in memory, for the time-entry services' unit tests.
 */
final class InMemoryTimeEntryStore implements TimeEntryStore
{
    /**
     * @var array<int, TimeEntry>
     */
    private array $entries = [];

    /**
     * @var array<int, EntrySnapshot>
     */
    private array $snapshots = [];

    public int $transactions = 0;

    /**
     * @return list<TimeEntry>
     */
    public function all(): array
    {
        return array_values($this->entries);
    }

    #[Override]
    public function running(User $user): ?TimeEntry
    {
        foreach ($this->entries as $entry) {
            if ($entry->getUser() === $user && $entry->getStatus() === TimeEntryStatus::RUNNING) {
                return $entry;
            }
        }

        return null;
    }

    #[Override]
    public function overlapping(TimeEntry $entry, User $user, DateTimeInterface $start, DateTimeInterface $end, DateTimeInterface $now): array
    {
        $found = [];
        foreach ($this->entries as $other) {
            $otherStart = $other->getStartedAt();
            if ($other === $entry || $other->getUser() !== $user || $otherStart === null) {
                continue;
            }

            $otherEnd = $other->getEndedAt() ?? $now;
            if ($otherStart < $end && $otherEnd > $start) {
                $found[] = $other;
            }
        }

        return $found;
    }

    #[Override]
    public function trackedSeconds(User $user, Period $period, TimeEntry $except): int
    {
        $total = 0;
        foreach ($this->entries as $entry) {
            $start = $entry->getStartedAt();
            if ($entry !== $except && $entry->getUser() === $user && $start !== null && $period->contains($start)) {
                $total += $entry->getDurationSeconds() ?? 0;
            }
        }

        return $total;
    }

    #[Override]
    public function stored(TimeEntry $entry): ?EntrySnapshot
    {
        return $this->snapshots[spl_object_id($entry)] ?? null;
    }

    #[Override]
    public function save(TimeEntry $entry): void
    {
        $this->entries[spl_object_id($entry)] = $entry;
        $this->snapshots[spl_object_id($entry)] = EntrySnapshot::of($entry);
    }

    #[Override]
    public function remove(TimeEntry $entry): void
    {
        unset($this->entries[spl_object_id($entry)], $this->snapshots[spl_object_id($entry)]);
    }

    #[Override]
    public function transactional(callable $callback): mixed
    {
        ++$this->transactions;

        return $callback();
    }
}
