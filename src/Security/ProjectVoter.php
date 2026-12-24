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
 * Projects: everyone in the workspace sees them, owners and admins manage them. Whoever manages a
 * project (see {@see ProjectManagerLookup}) also manages its tasks.
 *
 * @extends Voter<string, Project|null>
 */
final class ProjectVoter extends Voter
{
    public const string VIEW = 'PROJECT_VIEW';

    public const string CREATE = 'PROJECT_CREATE';

    public const string EDIT = 'PROJECT_EDIT';

    public const string ARCHIVE = 'PROJECT_ARCHIVE';

    public const string DELETE = 'PROJECT_DELETE';

    public const string MANAGE_TASKS = 'PROJECT_MANAGE_TASKS';

    public function __construct(
        private readonly WorkspaceAccess $access,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::CREATE, self::EDIT, self::ARCHIVE, self::DELETE, self::MANAGE_TASKS], strict: true)
            && ($subject === null || $subject instanceof Project);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof User) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => $this->access->isMember($user),
            self::MANAGE_TASKS => $this->access->isAdmin($user) || $this->access->managesProject($user, $subject instanceof Project ? $subject : null),
            default => $this->access->isAdmin($user),
        };
    }
}
