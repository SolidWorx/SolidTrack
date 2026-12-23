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

namespace App\Domain\Rate;

use SolidWorx\Platform\PlatformBundle\Money\Currency;

/**
 * The currency a rate is in when its client has none: the app's default until workspaces get a
 * currency setting of their own.
 */
final readonly class DefaultCurrency
{
    public const string CODE = 'USD';

    /**
     * The currency of a client's rates: the client's own, or the default when it has none.
     */
    public static function resolve(?string $clientCurrency): Currency
    {
        return Currency::of($clientCurrency !== null && $clientCurrency !== '' ? $clientCurrency : self::CODE);
    }
}
