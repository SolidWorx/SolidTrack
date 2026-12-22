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

namespace App\Domain\Seed;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

/**
 * What the demo seeder created, handed to every {@see DemoSeedContributor}.
 */
final readonly class DemoWorkspace
{
    /**
     * @param list<User>    $members  everyone except the owner
     * @param list<Client>  $clients
     * @param list<Project> $projects
     * @param list<Tag>     $tags
     */
    public function __construct(
        public Tenant $workspace,
        public User $owner,
        public array $members,
        public array $clients,
        public array $projects,
        public array $tags,
    ) {
    }

    /**
     * The owner followed by the members.
     *
     * @return list<User>
     */
    public function everyone(): array
    {
        return [$this->owner, ...$this->members];
    }
}
