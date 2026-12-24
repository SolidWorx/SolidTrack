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
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Symfony\Component\Uid\Ulid;

/**
 * What {@see EntryPolicy} needs to know about the workspace in scope and its people.
 */
interface EntryPolicyContext
{
    /**
     * The workspace's settings, or null when no workspace is in scope or it has none (every
     * workspace policy is then off).
     */
    public function settings(): ?WorkspaceSettings;

    public function workspaceId(): ?Ulid;

    /**
     * Whether the user is a member of the workspace in scope and not deactivated.
     */
    public function isActiveMember(User $user): bool;

    /**
     * The local day containing the instant, on the user's own clock.
     */
    public function dayOf(User $user, DateTimeInterface $instant): Period;

    public function now(): CarbonImmutable;
}
