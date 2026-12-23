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

namespace App\Form;

use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The rule every rate input shares: an empty rate is fine, a negative one is not.
 */
final readonly class RateConstraint
{
    public const string NEGATIVE_MESSAGE = 'Rate must be 0 or greater.';

    public static function nonNegative(): Callback
    {
        return new Callback(static function (?Money $rate, ExecutionContextInterface $context): void {
            if ($rate instanceof Money && $rate->isNegative()) {
                $context->addViolation(self::NEGATIVE_MESSAGE);
            }
        });
    }
}
