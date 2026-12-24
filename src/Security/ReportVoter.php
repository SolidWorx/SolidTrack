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
 * Reports. Everyone sees reports of their own time. Team reports belong to owners and admins, and
 * to whoever manages the project when the report is about one project.
 *
 * @extends Voter<string, Project|null>
 */
final class ReportVoter extends Voter
{
    public const string VIEW_OWN = 'REPORT_VIEW_OWN';

    /**
     * Subject: the project the report covers; without one, the whole workspace.
     */
    public const string VIEW_TEAM = 'REPORT_VIEW_TEAM';

    public function __construct(
        private readonly WorkspaceAccess $access,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW_OWN, self::VIEW_TEAM], strict: true)
            && ($subject === null || $subject instanceof Project);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof User) {
            return false;
        }

        if ($attribute === self::VIEW_OWN) {
            return $this->access->isMember($user);
        }

        return $this->access->isAdmin($user) || $this->access->managesProject($user, $subject instanceof Project ? $subject : null);
    }
}
