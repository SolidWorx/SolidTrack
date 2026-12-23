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

use App\Entity\MemberProfile;
use App\Entity\WorkspaceSettings;
use App\Repository\MemberProfileRepository;
use App\Repository\WorkspaceSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;

/**
 * Gives a workspace its settings and each of its members a profile, once.
 *
 * Every way into a workspace (onboarding, an accepted invitation, the console, the demo seed) goes
 * through here, so a workspace never lacks either. Calling it twice changes nothing.
 * @see \App\Tests\Domain\Workspace\WorkspaceSetupTest
 */
final readonly class WorkspaceSetup
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceSettingsRepository $settings,
        private MemberProfileRepository $profiles,
    ) {
    }

    /**
     * Persists, without flushing: the caller flushes with the workspace in scope, which the
     * platform's write guard requires for tenant data.
     */
    public function ensureSettings(Tenant $tenant, ?WorkspaceDefaults $defaults = null): WorkspaceSettings
    {
        $existing = $this->settings->findForTenant($tenant->getId());
        if ($existing instanceof WorkspaceSettings) {
            return $existing;
        }

        $defaults ??= new WorkspaceDefaults();
        $settings = new WorkspaceSettings();
        $settings->setCurrency($defaults->currency)
            ->setTimezone($defaults->timezone)
            ->setWeekStart($defaults->weekStart);
        $settings->setTenant($tenant);
        $this->entityManager->persist($settings);

        // The workspace timezone is also what members without their own timezone fall back to.
        $tenant->setTimezone($defaults->timezone);

        return $settings;
    }

    public function ensureProfile(UserTenant $membership): MemberProfile
    {
        $existing = $this->profiles->findForMembership($membership);
        if ($existing instanceof MemberProfile) {
            return $existing;
        }

        $profile = new MemberProfile($membership);
        $profile->setTenant($membership->getTenant());
        $this->entityManager->persist($profile);

        return $profile;
    }
}
