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

namespace App\Repository;

use App\Entity\WorkspaceSettings;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * @extends EntityRepository<WorkspaceSettings>
 */
final class WorkspaceSettingsRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkspaceSettings::class);
    }

    public function findForTenant(Ulid $tenantId): ?WorkspaceSettings
    {
        $settings = $this->createQueryBuilder('s')
            ->where('IDENTITY(s.tenant) = :tenant')
            ->setParameter('tenant', $tenantId, UlidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $settings instanceof WorkspaceSettings ? $settings : null;
    }
}
