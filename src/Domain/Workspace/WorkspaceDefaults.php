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

namespace App\Domain\Workspace;

use App\Entity\WorkspaceSettings;

/**
 * The values a new workspace starts with: what onboarding asked for, or the application defaults.
 */
final class WorkspaceDefaults
{
    public function __construct(
        public string $currency = WorkspaceSettings::DEFAULT_CURRENCY,
        public string $timezone = WorkspaceSettings::DEFAULT_TIMEZONE,
        public int $weekStart = WorkspaceSettings::DEFAULT_WEEK_START,
    ) {
    }
}
