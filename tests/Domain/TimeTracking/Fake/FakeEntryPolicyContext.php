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
use App\Domain\Time\PeriodResolver;
use App\Domain\TimeTracking\EntryPolicyContext;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use Override;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;
use function in_array;

/**
 * A workspace with settings, members and a clock set by the test.
 */
final class FakeEntryPolicyContext implements EntryPolicyContext
{
    /**
     * @var list<User>
     */
    public array $activeMembers = [];

    public function __construct(
        public ?WorkspaceSettings $workspaceSettings,
        public Ulid $workspace,
        public CarbonImmutable $now,
        public DateTimeZone $timezone = new DateTimeZone('UTC'),
    ) {
    }

    #[Override]
    public function settings(): ?WorkspaceSettings
    {
        return $this->workspaceSettings;
    }

    #[Override]
    public function workspaceId(): Ulid
    {
        return $this->workspace;
    }

    #[Override]
    public function isActiveMember(User $user): bool
    {
        return in_array($user, $this->activeMembers, true);
    }

    #[Override]
    public function dayOf(User $user, DateTimeInterface $instant): Period
    {
        return (new PeriodResolver(new MockClock($this->now)))->day($instant, $this->timezone);
    }

    #[Override]
    public function now(): CarbonImmutable
    {
        return $this->now;
    }
}
