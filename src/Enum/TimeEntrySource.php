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

namespace App\Enum;

enum TimeEntrySource: string
{
    case Timer = 'timer';
    case Manual = 'manual';
    case Grid = 'grid';
    case Import = 'import';
    case Api = 'api';
    case Calendar = 'calendar';
}
