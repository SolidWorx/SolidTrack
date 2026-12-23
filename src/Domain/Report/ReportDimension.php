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

namespace App\Domain\Report;

/**
 * What a totals query groups by, on top of the always-present split by billable flag, rate and currency.
 */
enum ReportDimension
{
    case Project;
    case Client;
    case Tag;
    case Description;
    case StartedAt;
}
