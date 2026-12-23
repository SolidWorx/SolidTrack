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

namespace App\Stats;

use App\Time\Duration;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use SolidWorx\Platform\PlatformBundle\Money\Money;

final readonly class UsageSummary
{
    /**
     * @param list<Money> $amounts what the billable time is worth, one amount per currency
     */
    public function __construct(
        public CarbonInterval $totalDuration,
        public CarbonInterval $billableDuration,
        public array $amounts,
        public ?CarbonImmutable $lastActivity,
    ) {
    }

    public static function empty(): self
    {
        return new self(
            Duration::fromSeconds(0),
            Duration::fromSeconds(0),
            [],
            lastActivity: null,
        );
    }

    public function hasActivity(): bool
    {
        return $this->lastActivity instanceof CarbonImmutable;
    }
}
