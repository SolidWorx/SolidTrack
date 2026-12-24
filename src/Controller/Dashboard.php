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

namespace App\Controller;

use App\Domain\Time\PeriodIntent;
use App\Domain\Time\TimeContext;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/dashboard', name: 'dashboard')]
#[IsGranted(attribute: 'TENANT_ROLE_MEMBER')]
final readonly class Dashboard
{
    public function __construct(
        private TimeContext $timeContext,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[Template(template: 'dashboard/index.html.twig')]
    public function __invoke(): array
    {
        return [
            // The user's own clock, for the greeting; the dates on the page are formatted from it too.
            'now' => $this->timeContext->now(),
            'week' => $this->timeContext->period(PeriodIntent::ThisWeek),
        ];
    }
}
