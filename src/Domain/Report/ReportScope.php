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

use App\Domain\Time\Period;
use App\Entity\User;
use App\Report\ReportFilter;
use DateTimeInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Which of a user's completed time entries a report covers.
 *
 * Entries are matched on the time they started, in the half-open interval `[from, to)`: an entry that
 * starts exactly at `to` belongs to the next period. Running entries never match: they have no duration yet.
 */
final readonly class ReportScope
{
    /**
     * @param list<Ulid> $tagIds an entry matches when it has at least one of these tags
     */
    public function __construct(
        public User $user,
        public ?DateTimeInterface $from = null,
        public ?DateTimeInterface $to = null,
        public ?Ulid $projectId = null,
        public ?Ulid $clientId = null,
        public array $tagIds = [],
        public ?bool $billable = null,
    ) {
    }

    public static function fromFilter(User $user, ReportFilter $filter): self
    {
        return new self($user, $filter->period->start, $filter->period->end, $filter->projectId, $filter->clientId, $filter->tagIds, $filter->billable);
    }

    public static function forPeriod(User $user, ?Period $period): self
    {
        return new self($user, $period?->start, $period?->end);
    }

    public function between(?DateTimeInterface $from, ?DateTimeInterface $to): self
    {
        return new self($this->user, $from, $to, $this->projectId, $this->clientId, $this->tagIds, $this->billable);
    }
}
