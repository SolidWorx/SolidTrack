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

use App\Entity\TimeEntry;
use App\Entity\User;
use App\Repository\TimeEntryRepository;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;

/**
 * What a workspace does when one of its members is deactivated.
 *
 * The platform stops the member from entering the workspace; this stops the timer they left
 * running, at the moment of deactivation. Nothing they tracked is touched.
 * @see \App\Tests\Domain\Workspace\MemberDeactivationTest
 */
final readonly class MemberDeactivation
{
    public function __construct(
        private TenantManager $tenantManager,
        private TimeEntryRepository $timeEntries,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return ?TimeEntry the timer that was stopped, if one was running
     */
    public function stopRunningTimer(UserTenantInterface $membership): ?TimeEntry
    {
        $user = $membership->getUser();
        if (! $user instanceof User) {
            return null;
        }

        return $this->tenantManager->runAs($membership->getTenant(), function () use ($membership, $user): ?TimeEntry {
            $running = $this->timeEntries->findActiveTrackersForUser($user);
            if (! $running instanceof TimeEntry) {
                return null;
            }

            $stoppedAt = CarbonImmutable::instance($membership->getDeactivatedAt() ?? CarbonImmutable::now());
            $startedAt = $running->getStartedAt();
            // A timer never ends before it began, however the clocks line up.
            if ($startedAt instanceof CarbonImmutable && $stoppedAt < $startedAt) {
                $stoppedAt = CarbonImmutable::instance($startedAt);
            }

            $running->complete($stoppedAt);
            $this->entityManager->flush();

            return $running;
        });
    }
}
