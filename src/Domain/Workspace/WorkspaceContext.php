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
use App\Repository\WorkspaceSettingsRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Uid\Ulid;

/**
 * Questions about the workspace in scope that features ask before deciding what to show.
 * @see \App\Tests\Domain\Workspace\WorkspaceContextTest
 */
final readonly class WorkspaceContext
{
    public function __construct(
        private TenantContext $tenantContext,
        private WorkspaceSettingsRepository $settings,
        private UserTenantRepository $memberships,
    ) {
    }

    public function settings(): ?WorkspaceSettings
    {
        $tenantId = $this->tenantContext->getTenantId();

        return $tenantId instanceof Ulid ? $this->settings->findForTenant($tenantId) : null;
    }

    /**
     * Whether exactly one person is active in the workspace. Team screens hide themselves then.
     */
    public function isSolo(): bool
    {
        $tenantId = $this->tenantContext->getTenantId();
        if (! $tenantId instanceof Ulid) {
            return false;
        }

        return $this->memberships->countActive($tenantId) === 1;
    }
}
