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

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use App\Enum\OverlapPolicy;
use App\Enum\TimeEntryStatus;
use Carbon\CarbonImmutable;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use Symfony\Component\Uid\Ulid;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function intdiv;
use function sprintf;
use function trim;

/**
 * The rules every way of changing a time entry goes through: the timer, manual entry, inline edits
 * and later the API, the import and the weekly grid.
 *
 * The lock guard is asked first; a locked entry is refused whatever else is true. The integrity
 * rules always apply: an entry ends after it starts, lasts at most 24 hours (a timer may run
 * longer), uses active items from this workspace, and belongs to an active member. The workspace
 * policies (required fields, overlaps, future days, the shortest entry and the daily total) come
 * from the workspace settings.
 *
 * A rule about one part of an entry applies when that part is new or has changed, so editing the
 * billable flag of an older entry is not refused because a policy was switched on later.
 *
 * Requiring a task waits for tasks: the setting is stored, and there is nothing to require yet.
 * @see \App\Tests\Domain\TimeTracking\EntryPolicyTest
 */
final readonly class EntryPolicy
{
    public const int MAX_ENTRY_SECONDS = 86_400;

    public function __construct(
        private EntryPolicyContext $context,
        private TimeEntryStore $store,
        private LockGuard $lockGuard,
    ) {
    }

    /**
     * @param ?EntrySnapshot $before the entry as last saved; looked up in the store when not given
     */
    public function check(TimeEntry $entry, EntryChange $change, ?EntrySnapshot $before = null): PolicyResult
    {
        try {
            $this->lockGuard->assertCanModify($entry, $change);
        } catch (EntryRejected $rejected) {
            return $rejected->result;
        }

        if ($change->removes()) {
            return new PolicyResult();
        }

        $before ??= $change === EntryChange::Create ? null : $this->store->stored($entry);

        $result = $this->integrity($entry, $change, $before);
        $settings = $this->context->settings();
        if (! $settings instanceof WorkspaceSettings || ! $result->isAllowed()) {
            return $result;
        }

        // A timer may start blank and is filled in while it runs; the required fields apply when it
        // stops, whatever it had when it started.
        $fieldsBefore = $change === EntryChange::Stop ? null : $before;

        return $result->merge($this->workspacePolicies($entry, $settings, $before, $fieldsBefore, $change !== EntryChange::Start && ! self::isRunningEdit($entry, $change)));
    }

    private static function isRunningEdit(TimeEntry $entry, EntryChange $change): bool
    {
        return $change === EntryChange::Update && $entry->getStatus() === TimeEntryStatus::RUNNING;
    }

    private function integrity(TimeEntry $entry, EntryChange $change, ?EntrySnapshot $before): PolicyResult
    {
        $result = new PolicyResult();

        $user = $entry->getUser();
        if (! $user instanceof User || ! $this->context->isActiveMember($user)) {
            $result = $result->with(Violation::error(Violation::INACTIVE_MEMBER, 'Time can only be tracked for an active member of this workspace.'));
        }

        $result = $result->merge($this->items($entry, $before));

        $start = $entry->getStartedAt();
        if (! $start instanceof CarbonImmutable) {
            return $result->with(Violation::error(Violation::NO_START, 'Enter when the work started.', field: 'startedAt'));
        }

        $end = $entry->getEndedAt();
        if (! $end instanceof CarbonImmutable) {
            // Only a timer runs without an end.
            return $change === EntryChange::Start || self::isRunningEdit($entry, $change)
                ? $result
                : $result->with(Violation::error(Violation::NO_END, 'Enter when the work ended.', field: 'endedAt'));
        }

        if ($end <= $start) {
            return $result->with(Violation::error(Violation::ENDS_BEFORE_START, 'The end time must be after the start time.', field: 'endedAt'));
        }

        $seconds = $end->getTimestamp() - $start->getTimestamp();
        if ($seconds > self::MAX_ENTRY_SECONDS && $change !== EntryChange::Stop && ! $this->timesUnchanged($entry, $before)) {
            $result = $result->with(Violation::error(Violation::TOO_LONG, 'An entry can be at most 24 hours long. Split it into shorter entries.', field: 'endedAt'));
        }

        return $result;
    }

    /**
     * The project, its client and the tags must belong to this workspace and be active. Items the
     * entry already had when it was saved may stay after they are archived.
     */
    private function items(TimeEntry $entry, ?EntrySnapshot $before): PolicyResult
    {
        $result = new PolicyResult();
        $workspace = $this->context->workspaceId();
        $foreign = false;
        $archived = [];

        $project = $entry->getProject();
        if ($project instanceof Project && $before?->hadProject($project) !== true) {
            $foreign = $this->isForeign($project, $workspace);
            if ($project->isArchived()) {
                $archived[] = $project->getName();
            }

            $client = $project->getClient();
            if ($client instanceof Client && $client->isArchived()) {
                $archived[] = (string) $client->getName();
            }
        }

        foreach ($entry->getTags() as $tag) {
            if ($before?->hadTag($tag) === true) {
                continue;
            }

            $foreign = $foreign || $this->isForeign($tag, $workspace);
            if ($tag->isArchived()) {
                $archived[] = $tag->getName();
            }
        }

        if ($foreign) {
            $result = $result->with(Violation::error(Violation::FOREIGN_ITEM, 'The project or a tag does not belong to this workspace.', field: 'project'));
        }

        if ($archived !== []) {
            $result = $result->with(Violation::error(
                Violation::ARCHIVED_ITEM,
                '%items% is archived. Restore it before you track time on it.',
                ['%items%' => implode(', ', array_values(array_unique($archived)))],
                'project',
            ));
        }

        return $result;
    }

    private function workspacePolicies(TimeEntry $entry, WorkspaceSettings $settings, ?EntrySnapshot $before, ?EntrySnapshot $fieldsBefore, bool $requireFields): PolicyResult
    {
        $result = $requireFields ? $this->requiredFields($entry, $settings, $fieldsBefore) : new PolicyResult();

        if ($this->timesUnchanged($entry, $before)) {
            return $result;
        }

        return $result->merge($this->timePolicies($entry, $settings));
    }

    private function requiredFields(TimeEntry $entry, WorkspaceSettings $settings, ?EntrySnapshot $before): PolicyResult
    {
        $result = new PolicyResult();

        if ($settings->isPolicyRequireProject() && ! $entry->getProject() instanceof Project && $before?->hadProject(null) !== true) {
            $result = $result->with(Violation::error(Violation::PROJECT_REQUIRED, 'This workspace requires a project on every entry.', field: 'project'));
        }

        $description = trim($entry->getDescription() ?? '');
        if ($settings->isPolicyRequireDescription() && $description === '' && $before?->hadDescription($entry->getDescription()) !== true) {
            $result = $result->with(Violation::error(Violation::DESCRIPTION_REQUIRED, 'This workspace requires a description on every entry.', field: 'description'));
        }

        if ($settings->isPolicyRequireTag() && $entry->getTags()->isEmpty() && $before?->hadTags($entry) !== true) {
            $result = $result->with(Violation::error(Violation::TAG_REQUIRED, 'This workspace requires at least one tag on every entry.', field: 'tags'));
        }

        return $result;
    }

    private function timePolicies(TimeEntry $entry, WorkspaceSettings $settings): PolicyResult
    {
        $result = new PolicyResult();
        $user = $entry->getUser();
        $start = $entry->getStartedAt();
        if (! $user instanceof User || ! $start instanceof CarbonImmutable) {
            return $result;
        }

        $now = $this->context->now();
        $seconds = $entry->getDurationSeconds();

        $futureDays = $settings->getPolicyFutureDays();
        if ($futureDays !== null) {
            $today = $this->context->dayOf($user, $now);
            $lastDay = $this->context->dayOf($user, $today->localStart()->addDays($futureDays));
            if ($start >= $lastDay->end) {
                $result = $result->with(Violation::error(
                    Violation::FUTURE_DAY,
                    $futureDays === 0 ? 'Entries cannot be on a future day.' : 'Entries can be at most %days% days ahead.',
                    ['%days%' => $futureDays],
                    'startedAt',
                ));
            }
        }

        $minimum = $settings->getPolicyMinSeconds();
        if ($seconds !== null && $minimum > 0 && $seconds < $minimum) {
            $result = $result->with(Violation::error(
                Violation::TOO_SHORT,
                'This workspace does not accept entries shorter than %minimum%.',
                ['%minimum%' => self::clock($minimum)],
                'endedAt',
            ));
        }

        $overlap = $settings->getPolicyOverlap();
        if ($overlap !== OverlapPolicy::Allow) {
            $end = $entry->getEndedAt() ?? $now;
            $others = $end > $start ? $this->overlapping($entry, $user, $start, $end, $now) : [];
            if ($others !== []) {
                $message = count($others) === 1
                    ? 'This entry overlaps "%entry%".'
                    : 'This entry overlaps %count% other entries.';
                $parameters = [
                    '%entry%' => (string) $others[0],
                    '%count%' => count($others),
                ];
                $result = $result->with($overlap === OverlapPolicy::Block
                    ? Violation::error(Violation::OVERLAP, $message, $parameters)
                    : Violation::warning(Violation::OVERLAP, $message, $parameters));
            }
        }

        $dailyMax = $settings->getPolicyMaxDailySeconds();
        if ($seconds !== null && $dailyMax > 0) {
            $day = $this->context->dayOf($user, $start);
            $total = $this->store->trackedSeconds($user, $day, $entry) + $seconds;
            if ($total > $dailyMax) {
                $result = $result->with(Violation::warning(
                    Violation::DAILY_MAX,
                    'This brings %date% to %total%, above the %limit% a day this workspace expects.',
                    [
                        '%date%' => $day->fromDate(),
                        '%total%' => self::clock($total),
                        '%limit%' => self::clock($dailyMax),
                    ],
                ));
            }
        }

        return $result;
    }

    /**
     * The store finds entries by their saved times; an entry changed in memory but not saved yet
     * (the first part of a split) is checked again by its times now.
     *
     * @return list<TimeEntry>
     */
    private function overlapping(TimeEntry $entry, User $user, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $now): array
    {
        $others = [];
        foreach ($this->store->overlapping($entry, $user, $start, $end, $now) as $other) {
            $otherStart = $other->getStartedAt();
            $otherEnd = $other->getEndedAt() ?? $now;
            if ($otherStart instanceof CarbonImmutable && $otherStart < $end && $otherEnd > $start) {
                $others[] = $other;
            }
        }

        return $others;
    }

    private function timesUnchanged(TimeEntry $entry, ?EntrySnapshot $before): bool
    {
        return $before?->hadTimes($entry) === true;
    }

    private function isForeign(TenantAwareInterface $item, ?Ulid $workspace): bool
    {
        $tenant = $item->getTenantId();

        return $workspace instanceof Ulid && $tenant instanceof Ulid && ! $tenant->equals($workspace);
    }

    private static function clock(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);

        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
