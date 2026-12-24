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
use App\Entity\TimeEntry;
use App\Entity\User;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Who sees money. Owners and admins see every rate and amount. Whoever manages a project sees its
 * rates and amounts when the workspace allows it. Anyone else sees the amounts on their own
 * entries only when the workspace allows it, and never a rate.
 *
 * @extends Voter<string, Project|TimeEntry|null>
 */
final class RateVisibilityVoter extends Voter
{
    /**
     * A rate: a project's, a member's or a client's. Subject: the project, if any.
     */
    public const string RATE = 'RATE_VIEW';

    /**
     * An amount earned. Subject: a time entry, a project (the person's own time on it), or nothing
     * (the person's own time overall).
     */
    public const string AMOUNT = 'AMOUNT_VIEW';

    public function __construct(
        private readonly WorkspaceAccess $access,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::RATE => $subject === null || $subject instanceof Project,
            self::AMOUNT => $subject === null || $subject instanceof Project || $subject instanceof TimeEntry,
            default => false,
        };
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof User || ! $this->access->isMember($user)) {
            return false;
        }

        if ($this->access->isAdmin($user)) {
            return true;
        }

        $project = $subject instanceof TimeEntry ? $subject->getProject() : $subject;
        $settings = $this->access->settings();
        if ($this->access->managesProject($user, $project instanceof Project ? $project : null) && $settings?->canManagersSeeRates() === true) {
            return true;
        }

        if ($attribute === self::RATE) {
            return false;
        }

        return $settings?->canMembersSeeOwnAmounts() === true && $this->isOwn($subject, $user);
    }

    private function isOwn(mixed $subject, User $user): bool
    {
        if (! $subject instanceof TimeEntry) {
            return true;
        }

        return $subject->getUser()?->getId()->equals($user->getId()) === true;
    }
}
