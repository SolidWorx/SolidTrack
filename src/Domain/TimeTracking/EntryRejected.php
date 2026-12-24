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

use DomainException;
use function array_map;
use function implode;

/**
 * A change to an entry that breaks at least one blocking rule. Nothing was saved.
 */
final class EntryRejected extends DomainException
{
    public function __construct(
        public readonly PolicyResult $result,
    ) {
        parent::__construct(implode(' ', array_map(static fn (Violation $violation): string => $violation->text(), $result->errors())));
    }

    public static function because(Violation $violation): self
    {
        return new self(new PolicyResult([$violation]));
    }

    /**
     * @return list<Violation>
     */
    public function errors(): array
    {
        return $this->result->errors();
    }
}
