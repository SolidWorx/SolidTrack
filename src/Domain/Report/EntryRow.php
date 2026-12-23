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

use App\Entity\Tag;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Symfony\Component\Uid\Ulid;

/**
 * A time entry as a report lists it: plain values, with the project and client reduced to what the list shows.
 */
final readonly class EntryRow
{
    /**
     * @param list<Tag> $tags
     */
    public function __construct(
        public Ulid $id,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $endedAt,
        public ?CarbonInterval $duration,
        public ?string $description,
        public bool $billable,
        public ?string $projectName,
        public ?string $projectColor,
        public ?string $clientName,
        public array $tags = [],
    ) {
    }

    /**
     * @param list<Tag> $tags
     */
    public function withTags(array $tags): self
    {
        return new self(
            $this->id,
            $this->startedAt,
            $this->endedAt,
            $this->duration,
            $this->description,
            $this->billable,
            $this->projectName,
            $this->projectColor,
            $this->clientName,
            $tags,
        );
    }
}
