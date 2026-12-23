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
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

/**
 * Saves the changes a workspace makes to its settings and name.
 */
final readonly class WorkspaceSettingsService
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    /**
     * Saves the settings, keeping the workspace's own timezone (the fallback for members who have
     * not chosen one) in step with them.
     */
    public function save(Tenant $tenant, WorkspaceSettings $settings): void
    {
        $tenant->setTimezone($settings->getTimezone());
        $this->entityManager->flush();
    }
}
