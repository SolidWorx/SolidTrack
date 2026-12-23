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

use App\Domain\Workspace\WorkspaceSetup;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationAcceptedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Someone who joins through an invitation gets a member profile with the defaults.
 */
#[AsEventListener]
final readonly class InvitationAcceptedListener
{
    public function __construct(
        private WorkspaceSetup $setup,
        private EntityManagerInterface $entityManager,
        private TenantManager $tenantManager,
    ) {
    }

    public function __invoke(InvitationAcceptedEvent $event): void
    {
        $membership = $event->getMembership();
        if (! $membership instanceof UserTenant) {
            return;
        }

        // The member may be signed in to another workspace; the profile belongs to this one.
        $this->tenantManager->runAs($membership->getTenant(), function () use ($membership): void {
            $this->setup->ensureProfile($membership);
            $this->entityManager->flush();
        });
    }
}
