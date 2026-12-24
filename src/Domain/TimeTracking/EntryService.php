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
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Creates, edits, removes, duplicates and splits finished time entries. Every screen that changes
 * an entry calls this, so they all check the same permissions ({@see TimeEntryVoter}) and the same
 * rules ({@see EntryPolicy}). Running timers go through {@see TimeTracker}.
 *
 * A change that breaks a rule throws {@see EntryRejected} and saves nothing; one that only draws
 * warnings is saved and returns them.
 * @see \App\Tests\Domain\TimeTracking\EntryServiceTest
 */
final readonly class EntryService
{
    public function __construct(
        private TimeEntryStore $store,
        private EntryPolicy $policy,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * Saves a new, finished entry for `$owner`.
     *
     * @throws AccessDeniedException when the signed-in user may not add time for `$owner`
     * @throws EntryRejected
     */
    public function create(TimeEntry $entry, User $owner, TimeEntrySource $source = TimeEntrySource::Manual): EntryOutcome
    {
        $entry
            ->setUser($owner)
            ->setStatus(TimeEntryStatus::COMPLETED)
            ->setSource($source);

        $this->authorize(TimeEntryVoter::EDIT, $entry);
        $warnings = $this->assertAllowed($entry, EntryChange::Create);
        $this->store->save($entry);

        return new EntryOutcome($entry, $warnings);
    }

    /**
     * Saves changes already made to an entry.
     *
     * @param ?EntrySnapshot $before the entry as last saved, when the caller has it; otherwise the store is asked
     *
     * @throws AccessDeniedException
     * @throws EntryRejected
     */
    public function update(TimeEntry $entry, ?EntrySnapshot $before = null): EntryOutcome
    {
        $this->authorize(TimeEntryVoter::EDIT, $entry);
        $warnings = $this->assertAllowed($entry, EntryChange::Update, $before);
        $this->store->save($entry);

        return new EntryOutcome($entry, $warnings);
    }

    /**
     * @throws AccessDeniedException
     * @throws EntryRejected when the entry is locked
     */
    public function delete(TimeEntry $entry): void
    {
        $this->authorize(TimeEntryVoter::EDIT, $entry);
        $this->assertAllowed($entry, EntryChange::Delete);
        $this->store->remove($entry);
    }

    /**
     * A copy of a finished entry, as long as the original, starting at `$startAt` or, by default,
     * right where the original ends so the two do not overlap.
     *
     * @throws AccessDeniedException
     * @throws EntryRejected
     */
    public function duplicate(TimeEntry $entry, ?DateTimeInterface $startAt = null): EntryOutcome
    {
        $this->authorize(TimeEntryVoter::VIEW, $entry);

        $start = $entry->getStartedAt();
        $end = $entry->getEndedAt();
        $owner = $entry->getUser();
        if (! $start instanceof CarbonImmutable || ! $end instanceof CarbonImmutable || ! $owner instanceof User) {
            throw EntryRejected::because(Violation::error(Violation::NO_END, 'Only a finished entry can be duplicated.'));
        }

        $copyStart = CarbonImmutable::instance($startAt ?? $end);
        $copy = $entry->copyDetails()
            ->reschedule($copyStart, $copyStart->addSeconds($end->getTimestamp() - $start->getTimestamp()));

        return $this->create($copy, $owner, $entry->getSource() ?? TimeEntrySource::Manual);
    }

    /**
     * Cuts a finished entry in two at `$at`. The entry keeps the first part; the returned outcome
     * holds the second, a new entry with the same project, description, tags, billable flag and user.
     *
     * @throws AccessDeniedException
     * @throws EntryRejected when `$at` is not strictly inside the entry, or either part breaks a rule
     */
    public function split(TimeEntry $entry, DateTimeInterface $at): EntryOutcome
    {
        $this->authorize(TimeEntryVoter::EDIT, $entry);

        $start = $entry->getStartedAt();
        $end = $entry->getEndedAt();
        $cut = CarbonImmutable::instance($at);
        if (! $start instanceof CarbonImmutable || ! $end instanceof CarbonImmutable || $cut <= $start || $cut >= $end) {
            throw EntryRejected::because(Violation::error(Violation::SPLIT_OUTSIDE, 'Split a finished entry at a time between its start and its end.'));
        }

        $before = $this->store->stored($entry) ?? EntrySnapshot::of($entry);
        $second = $entry->copyDetails()
            ->reschedule($cut, $end);
        $entry->reschedule($start, $cut);

        try {
            // Both parts are checked before either is saved, so a refused split changes nothing.
            $warnings = [
                ...$this->assertAllowed($entry, EntryChange::Update, $before),
                ...$this->assertAllowed($second, EntryChange::Create),
            ];
        } catch (EntryRejected $rejected) {
            $entry->reschedule($start, $end);

            throw $rejected;
        }

        return $this->store->transactional(function () use ($entry, $second, $warnings): EntryOutcome {
            $this->store->save($entry);
            $this->store->save($second);

            return new EntryOutcome($second, $warnings);
        });
    }

    /**
     * @return list<Violation> the warnings
     *
     * @throws EntryRejected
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
