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

use App\Domain\Time\WorkspaceTimeSettings;
use App\Entity\WorkspaceSettings;
use App\Repository\WorkspaceSettingsRepository;
use Carbon\WeekDay;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Uid\Ulid;

/**
 * The timezone and week start of the workspace in scope, read from its settings.
 *
 * Outside a workspace (a console command, say) or before its settings exist, the application
 * defaults apply: UTC and weeks that start on Monday.
 */
#[AsAlias(id: WorkspaceTimeSettings::class)]
final class DoctrineWorkspaceTimeSettings implements WorkspaceTimeSettings
{
    private ?WorkspaceSettings $cached = null;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly WorkspaceSettingsRepository $settings,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function timezone(): DateTimeZone
    {
        $timezone = $this->current()?->getTimezone();

        return new DateTimeZone(UserClock::isValid($timezone) ? (string) $timezone : WorkspaceSettings::DEFAULT_TIMEZONE);
    }

    #[Override]
    public function weekStart(): WeekDay
    {
        // ISO-8601 numbers run 1 (Monday) to 7 (Sunday); Carbon counts Sunday as 0.
        return WeekDay::from(($this->current()?->getWeekStart() ?? WorkspaceSettings::DEFAULT_WEEK_START) % 7);
    }

    private function current(): ?WorkspaceSettings
    {
        $tenantId = $this->tenantContext->getTenantId();
        if (! $tenantId instanceof Ulid) {
            return null;
        }

        // Kept for the rest of the request, unless the entity manager was cleared or the workspace changed.
        if ($this->cached instanceof WorkspaceSettings
            && $this->cached->getTenantId()?->equals($tenantId) === true
            && $this->entityManager->contains($this->cached)) {
            return $this->cached;
        }

        return $this->cached = $this->settings->findForTenant($tenantId);
    }
}
