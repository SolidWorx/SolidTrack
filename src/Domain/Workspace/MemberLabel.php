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

use App\Entity\User;
use App\Repository\MemberProfileRepository;
use Symfony\Contracts\Service\ResetInterface;
use function trim;

/**
 * How a member is named wherever people are listed: their name, or their email when they have none,
 * followed by "(deactivated)" when the workspace has deactivated them. Deactivated members stay in
 * reports with all their time, so the label is what tells them apart.
 * @see \App\Tests\Domain\Workspace\MemberLabelTest
 */
final class MemberLabel implements ResetInterface
{
    public const string DEACTIVATED_SUFFIX = '(deactivated)';

    /**
     * @var array<string, true>|null
     */
    private ?array $deactivated = null;

    public function __construct(
        private readonly MemberProfileRepository $profiles
    ) {
    }

    public function label(User $user): string
    {
        $name = trim(($user->getFirstName() ?? '') . ' ' . ($user->getLastName() ?? ''));
        $name = $name === '' ? ($user->getEmail() ?? '') : $name;

        return $this->isDeactivated($user) ? $name . ' ' . self::DEACTIVATED_SUFFIX : $name;
    }

    public function isDeactivated(User $user): bool
    {
        $this->deactivated ??= $this->profiles->deactivatedUserIds();

        return isset($this->deactivated[(string) $user->getId()]);
    }

    public function reset(): void
    {
        $this->deactivated = null;
    }
}
