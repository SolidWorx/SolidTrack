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

namespace App\EventListener;

use SolidWorx\Platform\PlatformBundle\Tenant\Event\MembersTableEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Adds capacity, this week's hours and the last entry to the platform's members table, and a link
 * to the member's profile.
 */
#[AsEventListener]
final readonly class MembersTableListener
{
    public function __invoke(MembersTableEvent $event): void
    {
        $event->addColumn('capacity', 'Capacity', 'members/_capacity.html.twig');
        $event->addColumn('this_week', 'This week', 'members/_this_week.html.twig');
        $event->addColumn('last_entry', 'Last entry', 'members/_last_entry.html.twig');
        $event->addAction('members/_edit_profile.html.twig');
    }
}
