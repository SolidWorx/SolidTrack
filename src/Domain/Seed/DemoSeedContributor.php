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

namespace App\Domain\Seed;

use Random\Randomizer;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Extension point for the demo workspace.
 *
 * Features that add data the base seed does not know about (tasks, archived or private projects,
 * member roles, and so on) implement this interface; every implementation runs once, inside the
 * workspace, after the clients, projects, tags and time entries exist. Implementations are
 * registered automatically.
 */
#[AutoconfigureTag(name: self::TAG)]
interface DemoSeedContributor
{
    public const string TAG = 'app.demo_seed_contributor';

    public function seed(DemoWorkspace $demo, Randomizer $random): void;
}
