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

namespace App\Domain\Report;

use Carbon\CarbonImmutable;
use Symfony\Component\Uid\Ulid;

/**
 * One group of a totals query: the requested dimensions, the billable flag, the project's hourly rate
 * and its client's currency, with the seconds and number of entries that fall in the group.
 *
 * Dimensions that were not requested are null. Rate and currency are part of every group, so amounts
 * are always worked out per rate and currency and never mix currencies.
 */
final readonly class TotalsRow
{
    public function __construct(
        public bool $billable,
        public ?float $rate,
        public ?string $currency,
        public int $seconds,
        public int $entries,
        public ?CarbonImmutable $lastEndedAt,
        public ?Ulid $projectId = null,
        public ?string $projectName = null,
        public ?string $projectColor = null,
        public ?Ulid $clientId = null,
        public ?string $clientName = null,
        public ?Ulid $tagId = null,
        public ?string $tagName = null,
        public ?string $tagColor = null,
        public ?string $description = null,
        public ?CarbonImmutable $startedAt = null,
    ) {
    }

    /**
     * What the rows' time is worth: billable time at the project's rate, in the client's currency.
     * Null unless the group is billable and has both a rate and a currency.
     */
    public function amount(): ?float
    {
        if (! $this->billable || $this->rate === null || $this->currency === null) {
            return null;
        }

        return $this->seconds / 3600 * $this->rate;
    }
}
