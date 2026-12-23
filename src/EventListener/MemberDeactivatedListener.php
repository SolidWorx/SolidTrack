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

use App\Domain\Workspace\MemberDeactivation;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MemberDeactivatedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class MemberDeactivatedListener
{
    public function __construct(
        private MemberDeactivation $deactivation
    ) {
    }

    public function __invoke(MemberDeactivatedEvent $event): void
    {
        $this->deactivation->stopRunningTimer($event->getMembership());
    }
}
