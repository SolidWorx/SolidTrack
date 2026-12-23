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
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole;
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
     * @param class-string<UserTenant> $userTenantClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TenantRepository $tenants,
        private UserTenantRepository $memberships,
        private WorkspaceSetup $setup,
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
     * The owner holds the owner role. The workspace gets its settings (the given defaults, or the
     * application's) and the owner a member profile, as when onboarding creates a workspace.
     */
    public function create(string $name, User $owner, ?WorkspaceDefaults $defaults = null): Tenant
    {
        $tenant = new Tenant($name, $owner->getId());
        $this->entityManager->persist($tenant);
        $this->addMember($tenant, $owner, TenantRole::OWNER);
        $this->setup->ensureSettings($tenant, $defaults);

        return $tenant;
    }

    /**
     * Adds the user to the workspace, with a member profile, unless they already belong to it.
     */
    public function addMember(Tenant $tenant, User $user, string $role = UserTenant::DEFAULT_ROLE): UserTenant
    {
        $existing = $this->memberships->findMembership($user, $tenant);
        if ($existing instanceof UserTenant) {
            return $existing;
        }

        $membership = new $this->userTenantClass($user, $tenant, $role);
        $this->entityManager->persist($membership);
        $this->setup->ensureProfile($membership);

        return $membership;
    }
}
