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

namespace App\Domain\Time;

use Carbon\WeekDay;
use DateTimeZone;

/**
 * The workspace's own timezone and week start: used for team views, lock dates, reminders to
 * managers and the invoicing hand-off, and as the fallback for members without a timezone.
 */
interface WorkspaceTimeSettings
{
    public function timezone(): DateTimeZone;

    public function weekStart(): WeekDay;
}
