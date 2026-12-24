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

use function array_filter;
use function array_map;
use function array_values;

/**
 * What {@see EntryPolicy} found: the rules an entry breaks, blocking or not.
 */
final readonly class PolicyResult
{
    /**
     * @param list<Violation> $violations
     */
    public function __construct(
        public array $violations = [],
    ) {
    }

    public function with(Violation ...$violations): self
    {
        return new self([...$this->violations, ...array_values($violations)]);
    }

    public function merge(self $other): self
    {
        return $this->with(...$other->violations);
    }

    public function isAllowed(): bool
    {
        return $this->errors() === [];
    }

    /**
     * @return list<Violation>
     */
    public function errors(): array
    {
        return array_values(array_filter($this->violations, static fn (Violation $violation): bool => $violation->blocking));
    }

    /**
     * @return list<Violation>
     */
    public function warnings(): array
    {
        return array_values(array_filter($this->violations, static fn (Violation $violation): bool => ! $violation->blocking));
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_map(static fn (Violation $violation): string => $violation->code, $this->violations);
    }

    public function has(string $code): bool
    {
        return array_any($this->violations, fn (Violation $violation): bool => $violation->code === $code);
    }
}
