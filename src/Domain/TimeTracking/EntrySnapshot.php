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

namespace App\Domain\TimeTracking;

use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use DateTimeInterface;
use function array_values;
use function in_array;

/**
 * An entry as it was last saved. Rules about a part of an entry apply when that part changes, so
 * an older entry can still be edited elsewhere after an item is archived or a policy is switched on.
 */
final readonly class EntrySnapshot
{
    /**
     * @param list<Tag> $tags
     */
    public function __construct(
        public ?Project $project,
        public array $tags,
        public ?string $description,
        public ?DateTimeInterface $startedAt,
        public ?DateTimeInterface $endedAt,
    ) {
    }

    public static function of(TimeEntry $entry): self
    {
        return new self(
            $entry->getProject(),
            array_values($entry->getTags()->toArray()),
            $entry->getDescription(),
            $entry->getStartedAt(),
            $entry->getEndedAt(),
        );
    }

    public function hadProject(?Project $project): bool
    {
        return $this->project === $project;
    }

    public function hadTag(Tag $tag): bool
    {
        return in_array($tag, $this->tags, strict: true);
    }

    public function hadDescription(?string $description): bool
    {
        return $this->description === $description;
    }

    public function hadTags(TimeEntry $entry): bool
    {
        $tags = array_values($entry->getTags()->toArray());

        if (count($tags) !== count($this->tags)) {
            return false;
        }
        return array_all($tags, fn (Tag $tag): bool => $this->hadTag($tag));
    }

    public function hadTimes(TimeEntry $entry): bool
    {
        return self::sameInstant($this->startedAt, $entry->getStartedAt())
            && self::sameInstant($this->endedAt, $entry->getEndedAt());
    }

    private static function sameInstant(?DateTimeInterface $a, ?DateTimeInterface $b): bool
    {
        if (! $a instanceof DateTimeInterface || ! $b instanceof DateTimeInterface) {
            return $a === $b;
        }

        return $a->getTimestamp() === $b->getTimestamp();
    }
}
