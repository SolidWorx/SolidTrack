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

namespace App\Twig\Extension;

use App\Domain\Workspace\MemberActivity;
use App\Entity\MemberProfile;
use App\Entity\User;
use App\Repository\MemberProfileRepository;
use Carbon\CarbonImmutable;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The extra columns of the members page.
 */
final readonly class MemberActivityExtension
{
    public function __construct(
        private MemberActivity $activity,
        private MemberProfileRepository $profiles,
    ) {
    }

    #[AsTwigFunction(name: 'member_profile')]
    public function profile(UserTenantInterface $membership): ?MemberProfile
    {
        return $membership instanceof UserTenant ? $this->profiles->findForMembership($membership) : null;
    }

    #[AsTwigFunction(name: 'member_seconds_this_week')]
    public function secondsThisWeek(User $user): int
    {
        return $this->activity->secondsThisWeek($user);
    }

    #[AsTwigFunction(name: 'member_last_entry')]
    public function lastEntry(User $user): ?CarbonImmutable
    {
        return $this->activity->lastEntryAt($user);
    }
}
