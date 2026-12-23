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

use Carbon\WeekDay;
use DateTimeZone;
use InvalidArgumentException;
use Override;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function sprintf;
use function strtolower;
use function ucfirst;

/**
 * Workspace time settings from configuration, the same for every workspace, until workspaces get
 * their own settings page.
 *
 * The timezone is the platform's default timezone (`platform.preferences.default_timezone`,
 * UTC unless set), which is also what {@see UserClock} falls back to, so personal and workspace
 * views agree for members who have not chosen a timezone. The week start is `app.week_start`.
 */
#[AsAlias(id: WorkspaceTimeSettings::class)]
final readonly class ConfiguredWorkspaceTimeSettings implements WorkspaceTimeSettings
{
    private DateTimeZone $timezone;

    private WeekDay $weekStart;

    public function __construct(
        #[Autowire(param: 'solidworx_platform.preferences.default_timezone')]
        string $timezone = 'UTC',
        #[Autowire(param: 'app.week_start')]
        string $weekStart = 'monday',
    ) {
        if (! UserClock::isValid($timezone)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a timezone identifier.', $timezone));
        }

        $this->timezone = new DateTimeZone($timezone);
        $this->weekStart = WeekDay::tryFrom(match (strtolower($weekStart)) {
            'sunday' => 0,
            'monday' => 1,
            'saturday' => 6,
            default => -1,
        }) ?? throw new InvalidArgumentException(sprintf('The week starts on monday, sunday or saturday, not "%s".', ucfirst($weekStart)));
    }

    #[Override]
    public function timezone(): DateTimeZone
    {
        return $this->timezone;
    }

    #[Override]
    public function weekStart(): WeekDay
    {
        return $this->weekStart;
    }
}
