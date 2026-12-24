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

namespace App\Domain\TimeTracking;

use App\Domain\Time\Period;
use App\Entity\TimeEntry;
use App\Entity\User;
use DateTimeInterface;

/**
 * Where the time-entry services read and write entries, in the workspace in scope.
 */
interface TimeEntryStore
{
    public function running(User $user): ?TimeEntry;

    /**
     * The user's other entries that share time with `[start, end)`. Entries that only touch it do
     * not count. A running entry lasts until `$now`.
     *
     * @return list<TimeEntry>
     */
    public function overlapping(TimeEntry $entry, User $user, DateTimeInterface $start, DateTimeInterface $end, DateTimeInterface $now): array;

    /**
     * Seconds in the user's completed entries that start inside the period, leaving `$except` out.
     */
    public function trackedSeconds(User $user, Period $period, TimeEntry $except): int;

    /**
     * The entry as it was last saved, or null when it has never been saved.
     */
    public function stored(TimeEntry $entry): ?EntrySnapshot;

    public function save(TimeEntry $entry): void;

    public function remove(TimeEntry $entry): void;

    /**
     * Runs the callback in one transaction and returns its result.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function transactional(callable $callback): mixed;
}
