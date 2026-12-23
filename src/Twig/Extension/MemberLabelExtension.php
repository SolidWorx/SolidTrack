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

namespace App\Twig\Extension;

use App\Domain\Workspace\MemberLabel;
use App\Entity\User;
use Twig\Attribute\AsTwigFilter;

final readonly class MemberLabelExtension
{
    public function __construct(
        private MemberLabel $labels
    ) {
    }

    /**
     * `{{ user|member_label }}`: the member's name, with "(deactivated)" after it when they are.
     */
    #[AsTwigFilter(name: 'member_label')]
    public function label(User $user): string
    {
        return $this->labels->label($user);
    }
}
