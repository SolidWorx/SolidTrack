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

/**
 * What is about to happen to an entry. {@see EntryPolicy} and {@see LockGuard} decide on it.
 */
enum EntryChange: string
{
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';

    /**
     * A timer starts, or an entry is continued as a new timer.
     */
    case Start = 'start';

    /**
     * A running timer stops. A timer may run past 24 hours, so the length limit does not apply.
     */
    case Stop = 'stop';

    /**
     * A running timer is thrown away without keeping its time.
     */
    case Discard = 'discard';

    public function removes(): bool
    {
        return $this === self::Delete || $this === self::Discard;
    }
}
