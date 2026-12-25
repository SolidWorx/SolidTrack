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

/**
 * What a person is on one project. A manager gets the manager column of the role matrix on it.
 */
enum ProjectRole: string
{
    case Manager = 'manager';
    case Member = 'member';
}
