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

/**
 * Running totals of one report group, or of one line inside a group, while rows are added to it.
 */
final class GroupTotals
{
    public int $seconds = 0;

    public int $billableSeconds = 0;

    /**
     * @var array<string, float> keyed by currency code
     */
    public array $amounts = [];

    /**
     * @var array<string, Tag> keyed by tag id (RFC 4122)
     */
    public array $tags = [];

    /**
     * @var array<string, self> keyed by line label
     */
    public array $children = [];

    public function __construct(
        public readonly string $label,
        public readonly ?string $color = null,
        public readonly ?string $sub = null,
    ) {
    }

    public function add(TotalsRow $row): void
    {
        $this->seconds += $row->seconds;
        if ($row->billable) {
            $this->billableSeconds += $row->seconds;
        }

        $amount = $row->amount();
        if ($amount !== null && $row->currency !== null) {
            $this->amounts[$row->currency] = ($this->amounts[$row->currency] ?? 0.0) + $amount;
        }
    }

    public function child(string $label): self
    {
        return $this->children[$label] ??= new self($label);
    }
}
