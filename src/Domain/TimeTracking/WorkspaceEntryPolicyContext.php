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

namespace App\Domain\TimeTracking;

use App\Domain\Time\Period;
use App\Domain\Time\TimeContext;
use App\Domain\Workspace\WorkspaceContext;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Override;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Uid\Ulid;

/**
 * The workspace in scope, its settings and members, and the user's own clock, for {@see EntryPolicy}.
 */
final readonly class WorkspaceEntryPolicyContext implements EntryPolicyContext
{
    public function __construct(
        private TenantContext $tenantContext,
        private WorkspaceContext $workspace,
        private UserTenantRepository $memberships,
        private TimeContext $timeContext,
    ) {
    }

    #[Override]
    public function settings(): ?WorkspaceSettings
    {
        return $this->workspace->settings();
    }

    #[Override]
    public function workspaceId(): ?Ulid
    {
        return $this->tenantContext->getTenantId();
    }

    #[Override]
    public function isActiveMember(User $user): bool
    {
        $workspace = $this->workspaceId();

        // With no workspace in scope there is no membership to check; the write guard keeps such
        // writes to console and test set-up.
        return ! $workspace instanceof Ulid || $this->memberships->hasAccess($user, $workspace);
    }

    #[Override]
    public function dayOf(User $user, DateTimeInterface $instant): Period
    {
        return $this->timeContext->dayOf($instant, $this->timeContext->personal($user));
    }

    #[Override]
    public function now(): CarbonImmutable
    {
        return $this->timeContext->now()->utc();
    }
}
