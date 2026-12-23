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

namespace App;

use Carbon\CarbonInterval;
use SolidWorx\Platform\PlatformBundle\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    public const string APP_VERSION = '0.1.0-dev';

    public function boot(): void
    {
        parent::boot();

        // Storage only: Carbon's Doctrine types (config/packages/doctrine.yaml) read stored times
        // in PHP's default timezone, so it must be UTC for stored times to read back as UTC.
        // Nothing shown to people depends on it: days and weeks come from PeriodResolver in the
        // user's timezone, and templates format times with the |user_* filters.
        date_default_timezone_set('UTC');
        mb_internal_encoding('UTF-8');
        ini_set('intl.default_locale', 'en_US');

        CarbonInterval::enableFloatSetters();
    }
}
