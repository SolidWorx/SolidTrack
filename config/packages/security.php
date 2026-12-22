<?php

use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;

return LoginExtension::defaultFormLoginConfig([
    // Rules are evaluated top to bottom and the first match wins; the platform's two-factor rules
    // are placed ahead of these. Everything that is not listed as public needs a login, so a new
    // route is protected until someone deliberately opens it.
    'access_control' => [
        [
            'path' => '^/(login|_login_check)(/|$)',
            'roles' => 'PUBLIC_ACCESS',
        ],
        [
            'path' => '^/',
            'roles' => 'IS_AUTHENTICATED_REMEMBERED',
        ],
    ],
]);
