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

namespace App\Menu;

use App\Security\ReportVoter;
use App\Security\WorkspaceVoter;
use Knp\Menu\MenuItem;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;
use SolidWorx\Platform\PlatformBundle\Menu\Options;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class Builder
{
    public function __construct(
        private AuthorizationCheckerInterface $authorization
    ) {
    }

    #[MenuBuilder(name: 'sidebar')]
    public function sidebar(MenuItem $menu): void
    {
        $menu->addChild(
            'Dashboard',
            Options::create()
                ->route('dashboard')
                ->icon('home')
                ->build()
        );

        if ($this->authorization->isGranted(ReportVoter::VIEW_OWN)) {
            $menu->addChild(
                'Reports',
                Options::create()
                    ->route('app_report_index')
                    ->icon('report-analytics')
                    ->build()
            );
        }

        $menu->addChild(
            'Clients',
            Options::create()
                ->route('app_client_index')
                ->icon('users-group')
                ->build()
        );

        $menu->addChild(
            'Projects',
            Options::create()
                ->route('app_project_index')
                ->icon('mist')
                ->build()
        );

        $menu->addChild(
            'Tags',
            Options::create()
                ->route('app_tag_index')
                ->icon('tag')
                ->build()
        );

        if ($this->authorization->isGranted(WorkspaceVoter::SETTINGS)) {
            $menu->addChild(
                'Settings',
                Options::create()
                    ->route('app_workspace_settings')
                    ->icon('settings')
                    ->build()
            );
        }
    }
}
