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

namespace App\Tests\Domain\TimeTracking;

use App\Domain\TimeTracking\EntryChange;
use App\Domain\TimeTracking\EntryPolicy;
use App\Domain\TimeTracking\EntryRejected;
use App\Domain\TimeTracking\EntrySnapshot;
use App\Domain\TimeTracking\LockGuard;
use App\Domain\TimeTracking\PolicyResult;
use App\Domain\TimeTracking\Violation;
use App\Entity\Client;
use App\Entity\TimeEntry;
use App\Enum\OverlapPolicy;
use App\Enum\TimeEntryStatus;
use App\Tests\Domain\TimeTracking\Fake\EntryFixtures;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Symfony\Component\Uid\Ulid;

#[CoversClass(EntryPolicy::class)]
#[CoversClass(PolicyResult::class)]
#[CoversClass(Violation::class)]
#[CoversClass(EntrySnapshot::class)]
final class EntryPolicyTest extends TestCase
{
    use EntryFixtures;

    #[Override]
    protected function setUp(): void
    {
        $this->setUpWorkspace();
    }

    public function testAPlainEntryIsAllowedWithEveryPolicyOff(): void
    {
        $result = $this->check($this->entry('2026-06-09 09:00', '2026-06-09 10:00'));

        self::assertTrue($result->isAllowed());
        self::assertSame([], $result->codes());
    }

    // Integrity rules -------------------------------------------------------------------------

    public function testTheEndMustBeAfterTheStart(): void
    {
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00');
        $entry->setEndedAt(CarbonImmutable::parse('2026-06-09 08:00', 'UTC'));
        self::assertSame([Violation::ENDS_BEFORE_START], $this->check($entry)->codes());

        $entry->setEndedAt($entry->getStartedAt());
        self::assertSame([Violation::ENDS_BEFORE_START], $this->check($entry)->codes());
    }

    public function testAFinishedEntryNeedsBothEnds(): void
    {
        $entry = new TimeEntry();
        $entry->setUser($this->member);
        self::assertSame([Violation::NO_START], $this->check($entry)->codes());

        $entry->setStartedAt(CarbonImmutable::parse('2026-06-09 09:00', 'UTC'));
        self::assertSame([Violation::NO_END], $this->check($entry)->codes());
    }

    public function testATimerMayRunWithoutAnEnd(): void
    {
        $entry = new TimeEntry();
        $entry->setUser($this->member);
        $entry->reschedule(CarbonImmutable::parse('2026-06-10 11:00', 'UTC'), null);

        self::assertTrue($this->check($entry, EntryChange::Start)->isAllowed());
        self::assertTrue($this->check($entry, EntryChange::Update)->isAllowed());
        self::assertSame(TimeEntryStatus::RUNNING, $entry->getStatus());
    }

    public function testAnEntryLastsAtMostADay(): void
    {
        self::assertTrue($this->check($this->entry('2026-06-08 09:00', '2026-06-09 09:00'))->isAllowed());

        $tooLong = $this->entry('2026-06-08 09:00', '2026-06-09 09:00:01');
        self::assertSame([Violation::TOO_LONG], $this->check($tooLong)->codes());
        self::assertSame([Violation::TOO_LONG], $this->check($tooLong, EntryChange::Update)->codes());
    }

    public function testATimerMayBeStoppedAfterMoreThanADay(): void
    {
        $entry = $this->entry('2026-06-08 09:00', '2026-06-10 09:00');

        self::assertTrue($this->check($entry, EntryChange::Stop)->isAllowed());
    }

    public function testAnEntryAlreadyLongerThanADayCanStillBeEditedElsewhere(): void
    {
        $entry = $this->saved('2026-06-08 09:00', '2026-06-10 09:00');
        $entry->setBillable(true);

        self::assertTrue($this->check($entry, EntryChange::Update)->isAllowed());
    }

    public function testTheMemberMustBeActive(): void
    {
        $this->context->activeMembers = [];

        self::assertSame([Violation::INACTIVE_MEMBER], $this->check($this->entry('2026-06-09 09:00', '2026-06-09 10:00'))->codes());
    }

    public function testAnEntryWithoutAUserIsRefused(): void
    {
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00');
        $entry->setUser(null);

        self::assertSame([Violation::INACTIVE_MEMBER], $this->check($entry)->codes());
    }

    public function testTheProjectMustBelongToTheWorkspace(): void
    {
        $other = self::createStub(TenantInterface::class);
        $other->method('getId')
            ->willReturn(new Ulid());

        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00');
        $entry->setProject($this->project('Elsewhere', $other));

        $result = $this->check($entry);
        self::assertSame([Violation::FOREIGN_ITEM], $result->codes());
        self::assertSame('project', $result->errors()[0]->field);

        $entry->setProject($this->project());
        self::assertTrue($this->check($entry)->isAllowed());
    }

    public function testTheProjectItsClientAndTheTagsMustBeActive(): void
    {
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00');
        $project = $this->project('Old site');
        $project->archive();
        $entry->setProject($project);

        $result = $this->check($entry);
        self::assertSame([Violation::ARCHIVED_ITEM], $result->codes());
        self::assertStringContainsString('Old site', $result->errors()[0]->text());

        $client = new Client();
        $client->setName('Gone Ltd');
        $client->archive(CarbonImmutable::now());
        $active = $this->project();
        $active->setClient($client);
        $entry->setProject($active);
        self::assertStringContainsString('Gone Ltd', $this->check($entry)->errors()[0]->text());

        $entry->setProject(null);
        $tag = $this->tag('legacy');
        $tag->archive(CarbonImmutable::now());
        $entry->addTag($tag);
        self::assertSame([Violation::ARCHIVED_ITEM], $this->check($entry)->codes());
    }

    public function testAnItemArchivedAfterTheEntryWasSavedMayStay(): void
    {
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 10:00');
        $project = $this->project();
        $entry->setProject($project);
        $this->store->save($entry);
        $project->archive();

        $entry->setDescription('Renamed');

        self::assertTrue($this->check($entry, EntryChange::Update)->isAllowed());
    }

    public function testRemovingAnEntryOnlyAsksTheLockGuard(): void
    {
        $this->context->activeMembers = [];
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 08:00');

        self::assertTrue($this->check($entry, EntryChange::Delete)->isAllowed());
        self::assertTrue($this->check($entry, EntryChange::Discard)->isAllowed());
    }

    public function testALockedEntryIsRefusedWhateverElseIsTrue(): void
    {
        $lock = new class() implements LockGuard {
            public function assertCanModify(TimeEntry $entry, EntryChange $change): void
            {
                throw EntryRejected::because(Violation::error(Violation::LOCKED_PERIOD, 'This period is locked.'));
            }
        };

        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00');
        foreach (EntryChange::cases() as $change) {
            self::assertSame([Violation::LOCKED_PERIOD], $this->policy($lock)->check($entry, $change)->codes(), $change->value);
        }
    }

    public function testNoWorkspaceSettingsMeansNoWorkspacePolicies(): void
    {
        $this->context->workspaceSettings = null;
        $entry = $this->entry('2026-07-09 09:00', '2026-07-09 09:01');
        $entry->setDescription(null);

        self::assertTrue($this->check($entry)->isAllowed());
    }

    // Required fields --------------------------------------------------------------------------

    public function testRequireProject(): void
    {
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00');
        self::assertTrue($this->check($entry)->isAllowed());

        $this->settings->setPolicyRequireProject(true);
        self::assertSame([Violation::PROJECT_REQUIRED], $this->check($entry)->codes());

        $entry->setProject($this->project());
        self::assertTrue($this->check($entry)->isAllowed());
    }

    public function testRequireDescription(): void
    {
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00');
        $entry->setDescription('   ');
        self::assertTrue($this->check($entry)->isAllowed());

        $this->settings->setPolicyRequireDescription(true);
        self::assertSame([Violation::DESCRIPTION_REQUIRED], $this->check($entry)->codes());

        $entry->setDescription('Homepage');
        self::assertTrue($this->check($entry)->isAllowed());
    }

    public function testRequireTag(): void
    {
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 10:00');
        self::assertTrue($this->check($entry)->isAllowed());

        $this->settings->setPolicyRequireTag(true);
        self::assertSame([Violation::TAG_REQUIRED], $this->check($entry)->codes());

        $entry->addTag($this->tag());
        self::assertTrue($this->check($entry)->isAllowed());
    }

    public function testARequiredFieldOnlyAppliesWhenThatFieldChanges(): void
    {
        $entry = $this->saved('2026-06-09 09:00', '2026-06-09 10:00');
        $this->settings->setPolicyRequireProject(true);

        $entry->setBillable(true);
        self::assertTrue($this->check($entry, EntryChange::Update)->isAllowed());

        $entry->setProject($this->project());
        $this->store->save($entry);
        $entry->setProject(null);
        self::assertSame([Violation::PROJECT_REQUIRED], $this->check($entry, EntryChange::Update)->codes());
    }

    public function testATimerStartsBlankAndNeedsItsFieldsWhenItStops(): void
    {
        $this->settings->setPolicyRequireProject(true);
        $this->settings->setPolicyRequireDescription(true);

        $timer = new TimeEntry();
        $timer->setUser($this->member);
        $timer->reschedule(CarbonImmutable::parse('2026-06-10 11:00', 'UTC'), null);
        self::assertTrue($this->check($timer, EntryChange::Start)->isAllowed());

        $this->store->save($timer);
        $timer->setBillable(true);
        self::assertTrue($this->check($timer, EntryChange::Update)->isAllowed());

        $timer->complete(CarbonImmutable::parse('2026-06-10 12:00', 'UTC'));
        self::assertSame([Violation::PROJECT_REQUIRED, Violation::DESCRIPTION_REQUIRED], $this->check($timer, EntryChange::Stop)->codes());
    }

    // Overlaps ---------------------------------------------------------------------------------

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function overlaps(): iterable
    {
        // The other entry runs 10:00 to 11:00.
        yield 'ends where the other starts' => ['09:00', '10:00', false];
        yield 'starts where the other ends' => ['11:00', '12:00', false];
        yield 'entirely before' => ['08:00', '09:00', false];
        yield 'overlaps its start' => ['09:30', '10:30', true];
        yield 'overlaps its end' => ['10:30', '11:30', true];
        yield 'inside it' => ['10:15', '10:45', true];
        yield 'around it' => ['09:00', '12:00', true];
        yield 'the same times' => ['10:00', '11:00', true];
        yield 'one second into it' => ['09:00', '10:00:01', true];
    }

    #[DataProvider('overlaps')]
    public function testOverlapWarnsByDefault(string $start, string $end, bool $overlaps): void
    {
        $this->saved('2026-06-09 10:00', '2026-06-09 11:00');
        $this->settings->setPolicyOverlap(OverlapPolicy::Warn);

        $result = $this->check($this->entry('2026-06-09 ' . $start, '2026-06-09 ' . $end));

        self::assertTrue($result->isAllowed());
        self::assertSame($overlaps ? [Violation::OVERLAP] : [], $result->codes());
    }

    #[DataProvider('overlaps')]
    public function testOverlapBlocks(string $start, string $end, bool $overlaps): void
    {
        $this->saved('2026-06-09 10:00', '2026-06-09 11:00');
        $this->settings->setPolicyOverlap(OverlapPolicy::Block);

        self::assertSame(! $overlaps, $this->check($this->entry('2026-06-09 ' . $start, '2026-06-09 ' . $end))->isAllowed());
    }

    public function testOverlapAllowedSaysNothing(): void
    {
        $this->saved('2026-06-09 10:00', '2026-06-09 11:00');
        $this->settings->setPolicyOverlap(OverlapPolicy::Allow);

        self::assertSame([], $this->check($this->entry('2026-06-09 10:00', '2026-06-09 11:00'))->codes());
    }

    public function testOverlapIgnoresOtherPeopleAndTheEntryItself(): void
    {
        $this->settings->setPolicyOverlap(OverlapPolicy::Block);
        $this->saved('2026-06-09 10:00', '2026-06-09 11:00', $this->activeMember());
        $own = $this->saved('2026-06-09 13:00', '2026-06-09 14:00');

        self::assertTrue($this->check($this->entry('2026-06-09 10:00', '2026-06-09 11:00'))->isAllowed());

        $own->reschedule(CarbonImmutable::parse('2026-06-09 13:30', 'UTC'), CarbonImmutable::parse('2026-06-09 14:30', 'UTC'));
        self::assertTrue($this->check($own, EntryChange::Update)->isAllowed());
    }

    public function testARunningTimerOverlapsUntilNow(): void
    {
        $this->settings->setPolicyOverlap(OverlapPolicy::Block);
        $timer = new TimeEntry();
        $timer->setUser($this->member);
        $timer->reschedule(CarbonImmutable::parse('2026-06-10 11:00', 'UTC'), null);
        $this->store->save($timer);

        self::assertFalse($this->check($this->entry('2026-06-10 11:30', '2026-06-10 11:45'))->isAllowed());
        self::assertTrue($this->check($this->entry('2026-06-10 10:00', '2026-06-10 11:00'))->isAllowed());
    }

    public function testTheOverlapMessageNamesTheOtherEntry(): void
    {
        $other = $this->saved('2026-06-09 10:00', '2026-06-09 11:00');
        $other->setDescription('Client call');
        $this->settings->setPolicyOverlap(OverlapPolicy::Warn);

        $warning = $this->check($this->entry('2026-06-09 10:30', '2026-06-09 11:30'))->warnings()[0];

        self::assertFalse($warning->blocking);
        self::assertSame('This entry overlaps "Client call".', $warning->text());

        $this->saved('2026-06-09 11:15', '2026-06-09 11:20');
        self::assertSame('This entry overlaps 2 other entries.', $this->check($this->entry('2026-06-09 10:30', '2026-06-09 11:30'))->warnings()[0]->text());
    }

    // Future days ------------------------------------------------------------------------------

    public function testFutureDaysOffAllowsAnyDay(): void
    {
        self::assertTrue($this->check($this->entry('2026-09-01 09:00', '2026-09-01 10:00'))->isAllowed());
    }

    public function testNoFutureDays(): void
    {
        $this->settings->setPolicyFutureDays(0);

        self::assertTrue($this->check($this->entry('2026-06-10 22:00', '2026-06-10 23:00'))->isAllowed());
        self::assertSame([Violation::FUTURE_DAY], $this->check($this->entry('2026-06-11 00:00', '2026-06-11 01:00'))->codes());
    }

    public function testSomeFutureDays(): void
    {
        $this->settings->setPolicyFutureDays(2);

        self::assertTrue($this->check($this->entry('2026-06-12 22:00', '2026-06-12 23:00'))->isAllowed());
        $result = $this->check($this->entry('2026-06-13 09:00', '2026-06-13 10:00'));
        self::assertSame([Violation::FUTURE_DAY], $result->codes());
        self::assertSame('Entries can be at most 2 days ahead.', $result->errors()[0]->text());
    }

    public function testFutureDaysFollowTheUsersOwnDay(): void
    {
        $this->settings->setPolicyFutureDays(0);
        // 12:00 UTC is 22:00 in Brisbane; 14:30 UTC is already tomorrow there.
        $this->context->timezone = new DateTimeZone('Australia/Brisbane');

        self::assertTrue($this->check($this->entry('2026-06-10 13:00', '2026-06-10 13:30'))->isAllowed());
        self::assertFalse($this->check($this->entry('2026-06-10 14:30', '2026-06-10 15:00'))->isAllowed());
    }

    // Shortest entry ---------------------------------------------------------------------------

    public function testMinimumSeconds(): void
    {
        $entry = $this->entry('2026-06-09 09:00', '2026-06-09 09:00:30');
        self::assertTrue($this->check($entry)->isAllowed());

        $this->settings->setPolicyMinSeconds(60);
        $result = $this->check($entry);
        self::assertSame([Violation::TOO_SHORT], $result->codes());
        self::assertSame('This workspace does not accept entries shorter than 0:01.', $result->errors()[0]->text());

        self::assertTrue($this->check($this->entry('2026-06-09 09:00', '2026-06-09 09:01'))->isAllowed());
    }

    // Daily total ------------------------------------------------------------------------------

    public function testDailyMaximumWarns(): void
    {
        $this->saved('2026-06-09 00:00', '2026-06-09 11:00');
        $entry = $this->entry('2026-06-09 12:00', '2026-06-09 13:30');
        self::assertSame([], $this->check($entry)->codes());

        $this->settings->setPolicyMaxDailySeconds(12 * 3600);
        $result = $this->check($entry);
        self::assertTrue($result->isAllowed());
        self::assertSame([Violation::DAILY_MAX], $result->codes());
        self::assertSame('This brings 2026-06-09 to 12:30, above the 12:00 a day this workspace expects.', $result->warnings()[0]->text());

        self::assertSame([], $this->check($this->entry('2026-06-09 12:00', '2026-06-09 13:00'))->codes());
        self::assertSame([], $this->check($this->entry('2026-06-08 12:00', '2026-06-08 13:30'))->codes());
    }

    public function testTimePoliciesSkipAnEntryWhoseTimesDidNotChange(): void
    {
        $this->settings->setPolicyFutureDays(0);
        $entry = $this->saved('2026-07-01 09:00', '2026-07-01 10:00');
        $entry->setDescription('Planned');

        self::assertTrue($this->check($entry, EntryChange::Update)->isAllowed());
    }

    private function check(TimeEntry $entry, EntryChange $change = EntryChange::Create): PolicyResult
    {
        return $this->policy()->check($entry, $change);
    }
}
