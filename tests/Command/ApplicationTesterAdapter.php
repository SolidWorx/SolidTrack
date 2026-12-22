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

namespace App\Tests\Command;

use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Runs `app:create-user` through the full application, so the platform's IO wiring is in place.
 */
final class ApplicationTesterAdapter
{
    public function __construct(
        private readonly ApplicationTester $tester
    ) {
    }

    /**
     * @param list<string> $inputs
     */
    public function setInputs(array $inputs): void
    {
        $this->tester->setInputs($inputs);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function execute(array $arguments): int
    {
        return $this->tester->run(['command' => 'app:create-user', ...$arguments], ['interactive' => true, 'decorated' => false]);
    }

    public function getDisplay(): string
    {
        return $this->tester->getDisplay();
    }
}
