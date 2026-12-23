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

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Creates workspaces and adds people to them.
 *
 * Used by the console commands; the web onboarding flow uses the platform's own onboarder.
 * Nothing here flushes: callers decide the transaction boundary.
 */
final readonly class WorkspaceProvisioner
{
    /**
     * @param class-string<UserTenantInterface> $userTenantClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TenantRepository $tenants,
        private UserTenantRepository $memberships,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.models.user_tenant')]
        private string $userTenantClass,
    ) {
    }

    public function findByName(string $name): ?Tenant
    {
        $tenant = $this->tenants->findOneBy(['name' => $name], ['createdAt' => 'ASC']);

        return $tenant instanceof Tenant ? $tenant : null;
    }

    /**
     * Creates a workspace owned by the given user and makes them a member of it.
     *
     * The platform records the creator on the workspace; per-workspace roles do not exist yet,
     * so "owner" currently means the creator.
     */
    public function create(string $name, User $owner): Tenant
    {
        $tenant = new Tenant($name, $owner->getId());
        $this->entityManager->persist($tenant);
        $this->addMember($tenant, $owner);

        return $tenant;
    }

    /**
     * Adds the user to the workspace unless they already belong to it.
     */
    public function addMember(Tenant $tenant, User $user): void
    {
        if ($this->memberships->hasAccess($user, $tenant)) {
            return;
        }

        $this->entityManager->persist(new $this->userTenantClass($user, $tenant));
    }
}
