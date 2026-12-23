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

namespace App\Domain\Archive;

/**
 * How much tracked time refers to a client, project or tag.
 */
final readonly class ItemUsage
{
    public function __construct(
        public int $entries = 0,
        public int $seconds = 0,
    ) {
    }

    public function isUsed(): bool
    {
        return $this->entries > 0;
    }

    /**
     * Whole hours, rounded to the nearest hour, for messages.
     */
    public function hours(): int
    {
        return (int) round($this->seconds / 3600);
    }
}
