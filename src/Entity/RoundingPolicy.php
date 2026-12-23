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

namespace App\Entity;

use App\Enum\RoundingMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * How a workspace rounds tracked durations. Saved and shown now; applied to entries later.
 */
#[ORM\Embeddable]
class RoundingPolicy
{
    /**
     * The rounding steps in seconds a workspace may choose; 0 means no rounding.
     *
     * @var list<int>
     */
    public const array INTERVALS = [0, 60, 300, 360, 600, 900, 1800, 3600];

    #[ORM\Column(name: 'interval_seconds', type: Types::INTEGER, options: ['default' => 0])]
    #[Assert\Choice(choices: self::INTERVALS)]
    private int $intervalSeconds = 0;

    #[ORM\Column(name: 'mode', length: 16, enumType: RoundingMode::class, options: ['default' => 'nearest'])]
    private RoundingMode $mode = RoundingMode::Nearest;

    #[ORM\Column(name: 'minimum_seconds', type: Types::INTEGER, options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $minimumSeconds = 0;

    public function getIntervalSeconds(): int
    {
        return $this->intervalSeconds;
    }

    public function setIntervalSeconds(int $intervalSeconds): static
    {
        $this->intervalSeconds = $intervalSeconds;

        return $this;
    }

    public function getMode(): RoundingMode
    {
        return $this->mode;
    }

    public function setMode(RoundingMode $mode): static
    {
        $this->mode = $mode;

        return $this;
    }

    public function getMinimumSeconds(): int
    {
        return $this->minimumSeconds;
    }

    public function setMinimumSeconds(int $minimumSeconds): static
    {
        $this->minimumSeconds = $minimumSeconds;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->intervalSeconds > 0;
    }
}
