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

use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;
use SolidWorx\Platform\PlatformBundle\Menu\Options;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The navigation down the side of the workspace settings pages.
 */
final readonly class WorkspaceSettingsMenu
{
    public const string NAME = 'workspace_settings';

    public function __construct(
        private AuthorizationCheckerInterface $authorization
    ) {
    }

    #[MenuBuilder(name: self::NAME)]
    public function build(ItemInterface $menu): void
    {
        if (! $this->authorization->isGranted('TENANT_ROLE_ADMIN')) {
            return;
        }

        $menu->addChild('Workspace', Options::create()->route('app_workspace_settings')->icon('building')->build());
        $menu->addChild('Member profiles', Options::create()->route('app_member_profile_index')->icon('id')->build());
        $menu->addChild('Roles and invitations', Options::create()->route('solidworx_platform_tenant_members')->icon('users')->build());
    }
}
