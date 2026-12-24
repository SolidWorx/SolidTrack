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

use App\Entity\Client;
use App\Entity\User;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use function in_array;

/**
 * Clients: everyone in the workspace sees them, owners and admins manage them.
 *
 * @extends Voter<string, Client|null>
 */
final class ClientVoter extends Voter
{
    public const string VIEW = 'CLIENT_VIEW';

    public const string CREATE = 'CLIENT_CREATE';

    public const string EDIT = 'CLIENT_EDIT';

    public const string ARCHIVE = 'CLIENT_ARCHIVE';

    public const string DELETE = 'CLIENT_DELETE';

    public function __construct(
        private readonly WorkspaceAccess $access,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::CREATE, self::EDIT, self::ARCHIVE, self::DELETE], strict: true)
            && ($subject === null || $subject instanceof Client);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof User) {
            return false;
        }

        return $attribute === self::VIEW ? $this->access->isMember($user) : $this->access->isAdmin($user);
    }
}
