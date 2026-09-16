<?php

use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;
use Symfony\Component\DependencyInjection\Loader\Configurator\App;

return App::config(LoginExtension::defaultFormLoginConfig());
