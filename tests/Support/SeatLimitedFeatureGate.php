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

namespace App\Tests\Support;

use Override;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureValue;
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\PlatformBundle\Feature\UpgradeOptions;

/**
 * The feature gate of the tests: no limit, until a test sets a number of seats with
 * {@see self::limitSeats()}. Call {@see self::reset()} when the test is over.
 */
final class SeatLimitedFeatureGate implements FeatureGate
{
    private static ?int $seats = null;

    public static function limitSeats(?int $seats): void
    {
        self::$seats = $seats;
    }

    public static function reset(): void
    {
        self::$seats = null;
    }

    #[Override]
    public function resolve(string $featureKey, ?SubscribableInterface $for = null): FeatureValue
    {
        return new FeatureValue($featureKey, FeatureType::INTEGER, self::$seats ?? FeatureValue::UNLIMITED);
    }

    #[Override]
    public function isEnabled(string $featureKey, ?SubscribableInterface $for = null): bool
    {
        return true;
    }

    #[Override]
    public function canUse(string $featureKey, int $currentUsage = 0, ?SubscribableInterface $for = null): bool
    {
        return self::$seats === null || $currentUsage < self::$seats;
    }

    #[Override]
    public function remaining(string $featureKey, int $currentUsage = 0, ?SubscribableInterface $for = null): ?int
    {
        return self::$seats === null ? null : max(0, self::$seats - $currentUsage);
    }

    #[Override]
    public function upgradeOptions(string $featureKey): UpgradeOptions
    {
        return new UpgradeOptions([]);
    }
}
