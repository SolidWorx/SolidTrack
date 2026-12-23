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

namespace App\Report;

use App\Domain\Time\Period;
use Symfony\Component\Uid\Ulid;

final readonly class ReportFilter
{
    /**
     * @param list<Ulid> $tagIds
     */
    public function __construct(
        public Period $period,
        public ?Ulid $projectId = null,
        public ?Ulid $clientId = null,
        public array $tagIds = [],
        public ?bool $billable = null,
    ) {
    }

    /**
     * The date range comes resolved (see TimeContext::range()), so the filter never decides where a
     * day starts.
     *
     * @param list<string> $tagIds
     */
    public static function fromScalars(
        Period $period,
        ?string $projectId = null,
        ?string $clientId = null,
        array $tagIds = [],
        ?string $billable = null,
    ): self {
        $resolvedBillable = match ($billable) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };

        return new self(
            period: $period,
            projectId: $projectId !== null && $projectId !== '' && Ulid::isValid($projectId, Ulid::FORMAT_BASE_32) ? Ulid::fromString($projectId) : null,
            clientId: $clientId !== null && $clientId !== '' && Ulid::isValid($clientId, Ulid::FORMAT_BASE_32) ? Ulid::fromString($clientId) : null,
            tagIds: array_values(array_filter(array_map(
                static fn (string $id): ?Ulid => Ulid::isValid($id, Ulid::FORMAT_BASE_32) ? Ulid::fromString($id) : null,
                $tagIds,
            ))),
            billable: $resolvedBillable,
        );
    }
}
