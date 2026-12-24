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
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Security\TimeEntryVoter;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Starts, stops, continues and discards running timers, under the same permissions
 * ({@see TimeEntryVoter}) and rules ({@see EntryPolicy}) as every other change to an entry.
 *
 * A user runs at most one timer per workspace. Starting one while another runs stops the running
 * one first, in the same transaction. The database enforces the rule as well (see
 * {@see TimeEntry::syncRunningUser()}), so two requests racing each other cannot both end up running.
 * @see \App\Tests\Domain\TimeTracking\TimeTrackerTest
 */
final readonly class TimeTracker
{
    public function __construct(
        private TimeEntryStore $store,
        private EntryPolicy $policy,
        private AuthorizationCheckerInterface $authorization,
        private ClockInterface $clock,
    ) {
    }

    public function running(User $user): ?TimeEntry
    {
        return $this->store->running($user);
    }

    /**
     * Starts the draft as the user's running timer, now.
     *
     * @param bool $stopRunning whether a timer that already runs is stopped first; when false, it makes the start fail
     *
     * @throws AccessDeniedException
     * @throws EntryRejected
     */
    public function start(User $user, TimeEntry $draft, bool $stopRunning = true): EntryOutcome
    {
        $now = CarbonImmutable::instance($this->clock->now());

        $draft
            ->setUser($user)
            ->setStartedAt($now)
            ->setStatus(TimeEntryStatus::RUNNING)
            ->setSource(TimeEntrySource::Timer);

        $this->authorize(TimeEntryVoter::EDIT, $draft);
        $warnings = $this->assertAllowed($draft, EntryChange::Start);

        return $this->store->transactional(function () use ($user, $draft, $now, $stopRunning, $warnings): EntryOutcome {
            $running = $this->store->running($user);

            if ($running instanceof TimeEntry) {
                if (! $stopRunning) {
                    throw EntryRejected::because(Violation::error(Violation::TIMER_RUNNING, 'A timer is already running. Stop it before you start another one.'));
                }

                $warnings = [...$this->finish($running, $now), ...$warnings];
            }

            $this->store->save($draft);

            return new EntryOutcome($draft, $warnings, $running);
        });
    }

    /**
     * Stops the user's running timer at `$at` (by default, now).
     *
     * @return ?EntryOutcome the stopped entry, or null when no timer was running
     *
     * @throws AccessDeniedException
     * @throws EntryRejected
     */
    public function stop(User $user, ?DateTimeInterface $at = null): ?EntryOutcome
    {
        $running = $this->store->running($user);
        if (! $running instanceof TimeEntry) {
            return null;
        }

        $warnings = $this->finish($running, CarbonImmutable::instance($at ?? $this->clock->now()));

        return new EntryOutcome($running, $warnings);
    }

    /**
     * Starts a new timer for the user with the project, description, tags and billable flag of an
     * entry they can see.
     *
     * @throws AccessDeniedException
     * @throws EntryRejected
     */
    public function continue(TimeEntry $entry, User $user): EntryOutcome
    {
        $this->authorize(TimeEntryVoter::VIEW, $entry);

        return $this->start($user, $entry->copyDetails());
    }

    /**
     * Saves changes made to a running timer (its description, project, tags or billable flag)
     * while it runs. Required fields are only asked for when it stops.
     *
     * @throws AccessDeniedException
     * @throws EntryRejected
     */
    public function update(TimeEntry $running, ?EntrySnapshot $before = null): EntryOutcome
    {
        $this->authorize(TimeEntryVoter::EDIT, $running);
        $warnings = $this->assertAllowed($running, EntryChange::Update, $before);
        $this->store->save($running);

        return new EntryOutcome($running, $warnings);
    }

    /**
     * Throws a running timer away without keeping its time.
     *
     * @throws AccessDeniedException
     * @throws EntryRejected when the timer is not running, or is locked
     */
    public function discard(TimeEntry $running): void
    {
        if ($running->getStatus() !== TimeEntryStatus::RUNNING) {
            throw EntryRejected::because(Violation::error(Violation::NOT_RUNNING, 'Only a running timer can be discarded.'));
        }

        $this->authorize(TimeEntryVoter::EDIT, $running);
        $this->assertAllowed($running, EntryChange::Discard);
        $this->store->remove($running);
    }

    /**
     * @return list<Violation> the warnings
     */
    private function finish(TimeEntry $running, CarbonImmutable $at): array
    {
        $this->authorize(TimeEntryVoter::EDIT, $running);

        $started = $running->getStartedAt();
        $running->complete($at);

        try {
            $warnings = $this->assertAllowed($running, EntryChange::Stop);
        } catch (EntryRejected $rejected) {
            // Back to running, so the entity in memory still matches the database.
            if ($started instanceof CarbonImmutable) {
                $running->reschedule($started, endedAt: null);
            }

            throw $rejected;
        }

        // Saved on its own: inside one flush Doctrine runs inserts before updates, and a new
        // running row would meet the old one on the unique constraint.
        $this->store->save($running);

        return $warnings;
    }

    /**
     * @return list<Violation>
     */
    private function assertAllowed(TimeEntry $entry, EntryChange $change, ?EntrySnapshot $before = null): array
    {
        $result = $this->policy->check($entry, $change, $before);
        if (! $result->isAllowed()) {
            throw new EntryRejected($result);
        }

        return $result->warnings();
    }

    private function authorize(string $attribute, TimeEntry $entry): void
    {
        if (! $this->authorization->isGranted($attribute, $entry)) {
            $exception = new AccessDeniedException('You cannot change this time entry.');
            $exception->setAttributes([$attribute]);
            $exception->setSubject($entry);

            throw $exception;
        }
    }
}
