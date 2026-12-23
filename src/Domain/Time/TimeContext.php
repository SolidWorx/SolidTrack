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

namespace App\Domain\Time;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Which timezone and week start a view uses, and the periods in them.
 *
 * Personal views (my dashboard, my timesheet, my reports) use the signed-in user's timezone, which
 * falls back to the workspace's. Team views, lock dates, reminders to managers and the invoicing
 * hand-off use the workspace's, through {@see workspace()}.
 *
 * Every method without settings works in the personal ones.
 * @see \App\Tests\Domain\Time\TimeContextTest
 */
final readonly class TimeContext
{
    public function __construct(
        private PeriodResolver $resolver,
        private UserClock $userClock,
        private WorkspaceTimeSettings $workspaceSettings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The timezone of `$user` (the signed-in user when null), falling back to the workspace's, and
     * the workspace's week start.
     */
    public function personal(?UserInterface $user = null): TimeSettings
    {
        return new TimeSettings($this->userClock->timezone($user), $this->workspaceSettings->weekStart());
    }

    public function workspace(): TimeSettings
    {
        return new TimeSettings($this->workspaceSettings->timezone(), $this->workspaceSettings->weekStart());
    }

    /**
     * @param PeriodIntent|string $intent a {@see PeriodIntent}, its value, or `custom:Y-m-d..Y-m-d`
     */
    public function period(PeriodIntent|string $intent, ?TimeSettings $settings = null): Period
    {
        $settings ??= $this->personal();

        return $this->resolver->resolve($intent, $settings->timezone, $settings->weekStart, $this->clock->now());
    }

    /**
     * The local dates `$from` to `$to` (`Y-m-d`, both included), or `$fallback` when either is
     * missing or unreadable, or the range is backwards. For date pickers and URL parameters.
     */
    public function range(string $from, string $to, PeriodIntent $fallback = PeriodIntent::ThisWeek, ?TimeSettings $settings = null): Period
    {
        $settings ??= $this->personal();

        try {
            return $this->resolver->custom($from . '..' . $to, $settings->timezone);
        } catch (InvalidArgumentException) {
            return $this->period($fallback, $settings);
        }
    }

    /**
     * This week, or the week `$offset` weeks before (negative) or after it.
     */
    public function week(int $offset = 0, ?TimeSettings $settings = null): Period
    {
        $settings ??= $this->personal();
        // Weeks are added on the local calendar, so a daylight saving change cannot push the day over.
        $day = $this->now($settings)
            ->addWeeks($offset);

        return $this->resolver->week($day, $settings->timezone, $settings->weekStart);
    }

    /**
     * The week that contains `$instant`.
     */
    public function weekOf(DateTimeInterface $instant, ?TimeSettings $settings = null): Period
    {
        $settings ??= $this->personal();

        return $this->resolver->week($instant, $settings->timezone, $settings->weekStart);
    }

    /**
     * The local day that contains `$instant`.
     */
    public function dayOf(DateTimeInterface $instant, ?TimeSettings $settings = null): Period
    {
        return $this->resolver->day($instant, ($settings ?? $this->personal())->timezone);
    }

    /**
     * The current instant, in the settings' timezone.
     */
    public function now(?TimeSettings $settings = null): CarbonImmutable
    {
        return CarbonImmutable::instance($this->clock->now())->setTimezone(($settings ?? $this->personal())->timezone);
    }
}
