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

use App\Entity\MemberProfile;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SortDirection;
use Symfony\Component\Uid\Ulid;
use function is_string;

/**
 * @extends EntityRepository<MemberProfile>
 */
final class MemberProfileRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MemberProfile::class);
    }

    public function findForMembership(UserTenant $membership): ?MemberProfile
    {
        return $this->findOneBy(['membership' => $membership]);
    }

    /**
     * The profiles of the workspace in scope: active members first, then deactivated ones, by name.
     *
     * @return list<MemberProfile>
     */
    public function listing(): array
    {
        $profiles = $this->createQueryBuilder('p')
            ->addSelect('m', 'u')
            ->join('p.membership', 'm')
            ->join('m.user', 'u')
            ->orderBy('u.firstName', SortDirection::Ascending)
            ->addOrderBy('u.email', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $profiles = array_values($profiles);
        usort($profiles, static fn (MemberProfile $a, MemberProfile $b): int => $a->isDeactivated() <=> $b->isDeactivated());

        return $profiles;
    }

    /**
     * The ids of the users the workspace in scope has deactivated.
     *
     * @return array<string, true>
     */
    public function deactivatedUserIds(): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('IDENTITY(m.user) AS userId')
            ->join('p.membership', 'm')
            ->where('m.deactivatedAt IS NOT NULL')
            ->getQuery()
            ->getSingleColumnResult();

        $ids = [];
        foreach ($rows as $id) {
            if (is_string($id)) {
                $ids[(string) Ulid::fromString($id)] = true;
            }
        }

        return $ids;
    }
}
