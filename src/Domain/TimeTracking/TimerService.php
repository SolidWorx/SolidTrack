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

use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\TimeEntryStatus;
use App\Enum\TimeEntryType;
use App\Repository\TimeEntryRepository;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Starts timers while keeping the rule that a user runs at most one timer per workspace.
 *
 * Starting a timer while another one runs stops the running one first. The database enforces the
 * same rule (see {@see TimeEntry::syncRunningUser()}), so two requests racing each other cannot
 * both end up running.
 * @see \App\Tests\Domain\TimeTracking\TimerServiceTest
 */
final readonly class TimerService
{
    public function __construct(
        private TimeEntryRepository $timeEntryRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Starts the entry as the user's running timer.
     *
     * @return ?TimeEntry the timer that was stopped to make room, if there was one
     */
    public function start(TimeEntry $entry, User $user, DateTimeInterface $now): ?TimeEntry
    {
        $started = CarbonImmutable::instance($now);

        return $this->entityManager->wrapInTransaction(function () use ($entry, $user, $started): ?TimeEntry {
            $running = $this->timeEntryRepository->findActiveTrackersForUser($user);

            if ($running instanceof TimeEntry) {
                $running
                    ->setDateEnd($started)
                    ->setStatus(TimeEntryStatus::COMPLETED);

                // Flushed on its own: inside one flush Doctrine runs inserts before updates, and the
                // new running row would meet the old one on the unique constraint.
                $this->timeEntryRepository->save($running);
            }

            $entry
                ->setUser($user)
                ->setDateStart($started)
                ->setStatus(TimeEntryStatus::TRACKING)
                ->setEntryType(TimeEntryType::TRACKING);

            $this->timeEntryRepository->save($entry);

            return $running;
        });
    }
}
