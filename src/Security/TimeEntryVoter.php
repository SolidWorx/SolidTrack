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

use App\Entity\TimeEntry;
use App\Entity\User;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use function in_array;

/**
 * Time entries. Everyone sees and edits their own open time. Other people's time belongs to owners
 * and admins, and to whoever manages the entry's project. Locked entries only change for owners and admins.
 *
 * @extends Voter<string, TimeEntry>
 */
final class TimeEntryVoter extends Voter
{
    public const string VIEW = 'TIME_ENTRY_VIEW';

    public const string EDIT = 'TIME_ENTRY_EDIT';

    /**
     * Change an entry that falls on or before the lock date.
     */
    public const string EDIT_LOCKED = 'TIME_ENTRY_EDIT_LOCKED';

    public function __construct(
        private readonly WorkspaceAccess $access,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::EDIT_LOCKED], strict: true)
            && $subject instanceof TimeEntry;
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof User || ! $subject instanceof TimeEntry || ! $this->access->isMember($user)) {
            return false;
        }

        if ($attribute === self::EDIT_LOCKED) {
            return $this->access->isAdmin($user);
        }

        $owner = $subject->getUser();
        if ($owner instanceof User && $owner->getId()->equals($user->getId())) {
            return true;
        }

        return $this->access->isAdmin($user) || $this->access->managesProject($user, $subject->getProject());
    }
}
