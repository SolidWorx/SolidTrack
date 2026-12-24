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

use App\Entity\Tag;
use App\Entity\User;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use function in_array;

/**
 * Tags: everyone in the workspace sees them. Owners and admins manage them; with the workspace
 * setting on, every member may also create one.
 *
 * @extends Voter<string, Tag|null>
 */
final class TagVoter extends Voter
{
    public const string VIEW = 'TAG_VIEW';

    public const string CREATE = 'TAG_CREATE';

    public const string EDIT = 'TAG_EDIT';

    public const string ARCHIVE = 'TAG_ARCHIVE';

    public const string DELETE = 'TAG_DELETE';

    public function __construct(
        private readonly WorkspaceAccess $access,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::CREATE, self::EDIT, self::ARCHIVE, self::DELETE], strict: true)
            && ($subject === null || $subject instanceof Tag);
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
            self::CREATE => $this->access->isAdmin($user)
                || ($this->access->isMember($user) && $this->access->settings()?->canMembersCreateTags() === true),
            default => $this->access->isAdmin($user),
        };
    }
}
