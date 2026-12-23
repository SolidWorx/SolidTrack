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

namespace App\Domain\Rate;

use SolidWorx\Platform\PlatformBundle\Money\Money;

/**
 * Billable seconds worked at one hourly rate. The rate carries its currency.
 */
final readonly class RateBucket
{
    public function __construct(
        public int $seconds,
        public Money $rate,
    ) {
    }
}
