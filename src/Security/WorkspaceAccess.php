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

namespace App\Security;

use App\Domain\Workspace\WorkspaceContext;
use App\Entity\Project;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Ulid;

/**
 * What the voters ask about the person acting in the workspace in scope: their role, whether they
 * manage a project, and the workspace toggles. Someone who is not an active member has no role, and
 * so is refused everything.
 */
final readonly class WorkspaceAccess
{
    public const string OWNER = 'owner';

    public const string ADMIN = 'admin';

    public function __construct(
        private TenantContext $tenantContext,
        private UserTenantRepository $memberships,
        private TenantRoleProviderInterface $roles,
        private WorkspaceContext $workspace,
        private ProjectManagerLookup $projectManagers,
    ) {
    }

    /**
     * The user as the application's user, or null for anyone else (an anonymous visitor).
     */
    public function actor(?UserInterface $user): ?User
    {
        return $user instanceof User ? $user : null;
    }

    public function isMember(User $user): bool
    {
        return $this->role($user) !== null;
    }

    public function isOwner(User $user): bool
    {
        return $this->role($user) === self::OWNER;
    }

    /**
     * Owners and admins.
     */
    public function isAdmin(User $user): bool
    {
        return $this->atLeast($user, self::ADMIN);
    }

    public function managesProject(User $user, ?Project $project): bool
    {
        return $project instanceof Project && $this->isMember($user) && $this->projectManagers->manages($user, $project);
    }

    public function settings(): ?WorkspaceSettings
    {
        return $this->workspace->settings();
    }

    private function role(User $user): ?string
    {
        $tenantId = $this->tenantContext->getTenantId();

        return $tenantId instanceof Ulid ? $this->memberships->findRole($user, $tenantId) : null;
    }

    private function atLeast(User $user, string $minimum): bool
    {
        $tenantId = $this->tenantContext->getTenantId();
        $role = $this->role($user);

        return $tenantId instanceof Ulid && $role !== null && $this->roles->isAtLeast($tenantId, $role, $minimum);
    }
}
