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

use App\Domain\Workspace\PendingWorkspaceDefaults;
use App\Domain\Workspace\WorkspaceSetup;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\TenantCreatedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * A new workspace gets its settings, from what onboarding asked, and its creator gets a profile.
 */
#[AsEventListener]
final readonly class TenantCreatedListener
{
    public function __construct(
        private WorkspaceSetup $setup,
        private PendingWorkspaceDefaults $pending,
        private UserTenantRepository $memberships,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(TenantCreatedEvent $event): void
    {
        $tenant = $event->getTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->setup->ensureSettings($tenant, $this->pending->take());

        $membership = $this->memberships->findMembership($event->getCreator(), $tenant);
        if ($membership instanceof UserTenant) {
            $this->setup->ensureProfile($membership);
        }

        $this->entityManager->flush();
    }
}
