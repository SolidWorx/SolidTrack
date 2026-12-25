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

namespace App\Entity\Concern;

use App\Entity\RoundingPolicy;
use App\Enum\RoundingMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An optional rounding policy that overrides the workspace's for one client or project. It is
 * stored as three nullable columns and kept null when there is no override. Stored only for now;
 * entries do not apply it yet.
 */
trait RoundingOverride
{
    #[ORM\Column(name: 'rounding_interval_seconds', type: Types::INTEGER, nullable: true)]
    private ?int $roundingIntervalSeconds = null;

    #[ORM\Column(name: 'rounding_mode', length: 16, nullable: true, enumType: RoundingMode::class)]
    private ?RoundingMode $roundingMode = null;

    #[ORM\Column(name: 'rounding_minimum_seconds', type: Types::INTEGER, nullable: true)]
    private ?int $roundingMinimumSeconds = null;

    public function getRounding(): ?RoundingPolicy
    {
        if ($this->roundingIntervalSeconds === null) {
            return null;
        }

        return new RoundingPolicy()
            ->setIntervalSeconds($this->roundingIntervalSeconds)
            ->setMode($this->roundingMode ?? RoundingMode::Nearest)
            ->setMinimumSeconds($this->roundingMinimumSeconds ?? 0);
    }

    public function setRounding(?RoundingPolicy $rounding): static
    {
        $this->roundingIntervalSeconds = $rounding?->getIntervalSeconds();
        $this->roundingMode = $rounding?->getMode();
        $this->roundingMinimumSeconds = $rounding?->getMinimumSeconds();

        return $this;
    }
}
