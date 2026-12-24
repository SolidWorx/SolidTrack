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

use App\Entity\Project;
use App\Entity\User;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use function in_array;

/**
 * What can be done to the workspace as a whole: its settings, its members, the lock date, the
 * hand-off to invoicing, and the things only an owner does.
 *
 * @extends Voter<string, Project|null>
 */
final class WorkspaceVoter extends Voter
{
    /**
     * Workspace settings, integrations and the workspace's API tokens: owners and admins.
     */
    public const string SETTINGS = 'WORKSPACE_SETTINGS';

    /**
     * Members, their roles and their rates: owners and admins. Admins never act on owners.
     */
    public const string MANAGE_MEMBERS = 'WORKSPACE_MANAGE_MEMBERS';

    /**
     * Set the lock date and edit locked entries: owners and admins.
     */
    public const string LOCK = 'WORKSPACE_LOCK';

    /**
     * Hand time off to invoicing and undo it. Subject: the project, when there is one.
     */
    public const string HAND_OFF = 'WORKSPACE_HAND_OFF';

    /**
     * Billing and the plan: owners only.
     */
    public const string BILLING = 'WORKSPACE_BILLING';

    /**
     * Delete the workspace: owners only.
     */
    public const string DELETE = 'WORKSPACE_DELETE';

    /**
     * Hand ownership to someone else: owners only.
     */
    public const string TRANSFER_OWNERSHIP = 'WORKSPACE_TRANSFER_OWNERSHIP';

    public const array ALL = [
        self::SETTINGS,
        self::MANAGE_MEMBERS,
        self::LOCK,
        self::HAND_OFF,
        self::BILLING,
        self::DELETE,
        self::TRANSFER_OWNERSHIP,
    ];

    public function __construct(
        private readonly WorkspaceAccess $access,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, self::ALL, strict: true)
            && ($subject === null || ($attribute === self::HAND_OFF && $subject instanceof Project));
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof User) {
            return false;
        }

        return match ($attribute) {
            self::SETTINGS, self::MANAGE_MEMBERS, self::LOCK => $this->access->isAdmin($user),
            self::HAND_OFF => $this->access->isAdmin($user) || $this->managerMayHandOff($user, $subject),
            default => $this->access->isOwner($user),
        };
    }

    private function managerMayHandOff(User $user, mixed $project): bool
    {
        return $project instanceof Project
            && $this->access->managesProject($user, $project)
            && $this->access->settings()?->canManagersHandOff() === true;
    }
}
