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

namespace App\Domain\Seed;

use App\Domain\Workspace\WorkingDays;
use App\Repository\MemberProfileRepository;
use Random\Randomizer;

/**
 * Gives the demo members different profiles, so capacity, working days and rates have something to show.
 */
final readonly class MemberProfileSeedContributor implements DemoSeedContributor
{
    public function __construct(
        private MemberProfileRepository $profiles
    ) {
    }

    public function seed(DemoWorkspace $demo, Randomizer $random): void
    {
        foreach ($this->profiles->listing() as $index => $profile) {
            // Every third member works four days a week; the rest keep the defaults.
            if ($index % 3 === 2) {
                $profile->setCapacitySecondsPerWeek(32 * 3600)
                    ->setWorkingDays(WorkingDays::fromDays([1, 2, 3, 4]));
            }

            $profile->setDefaultRateMinor(6000 + $index * 1500);
        }
    }
}
