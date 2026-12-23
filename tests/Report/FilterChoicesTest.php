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

namespace App\Tests\Report;

use App\Report\FilterChoices;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

#[CoversClass(FilterChoices::class)]
final class FilterChoicesTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    private Tenant $workspace;

    private FilterChoices $choices;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workspace = $this->createWorkspace();
        $this->enterWorkspace($this->workspace);
        $this->choices = static::getContainer()->get(FilterChoices::class);
    }

    public function testArchivedItemsAreLeftOutByDefault(): void
    {
        $client = $this->createClientIn($this->workspace, 'Gone Ltd');
        $this->createProjectIn($this->workspace, 'Old project', $client)
            ->archive();
        $client->archive(CarbonImmutable::now());
        $this->createTagIn($this->workspace, 'old-tag')
            ->archive(CarbonImmutable::now());
        $this->createProjectIn($this->workspace, 'Live project', $this->createClientIn($this->workspace, 'Live Ltd'));
        $this->entityManager()
            ->flush();

        $options = $this->choices->choices('', '', [], false);

        self::assertSame(['Live project'], array_map('strval', $options['projects']));
        self::assertSame(['Live Ltd'], array_map('strval', $options['clients']));
        self::assertSame([], $options['tags']);
    }

    public function testIncludeArchivedBringsThemBack(): void
    {
        $client = $this->createClientIn($this->workspace, 'Gone Ltd');
        $this->createProjectIn($this->workspace, 'Old project', $client)
            ->archive();
        $client->archive(CarbonImmutable::now());
        $this->createTagIn($this->workspace, 'old-tag')
            ->archive(CarbonImmutable::now());
        $this->entityManager()
            ->flush();

        $options = $this->choices->choices('', '', [], true);

        self::assertSame(['Old project'], array_map('strval', $options['projects']));
        self::assertSame(['Gone Ltd'], array_map('strval', $options['clients']));
        self::assertSame(['old-tag'], array_map('strval', $options['tags']));
    }

    public function testAnArchivedItemThatIsSelectedStaysInTheList(): void
    {
        $client = $this->createClientIn($this->workspace, 'Gone Ltd');
        $project = $this->createProjectIn($this->workspace, 'Old project', $client);
        $project->archive();
        $client->archive(CarbonImmutable::now());
        $tag = $this->createTagIn($this->workspace, 'old-tag');
        $tag->archive(CarbonImmutable::now());
        $this->entityManager()
            ->flush();

        $options = $this->choices->choices((string) $client->getId(), (string) $project->getId(), [(string) $tag->getId()], false);

        self::assertSame(['Old project'], array_map('strval', $options['projects']));
        self::assertSame(['Gone Ltd'], array_map('strval', $options['clients']));
        self::assertSame(['old-tag'], array_map('strval', $options['tags']));
    }

    public function testSelectionsFromAnotherWorkspaceAreIgnored(): void
    {
        $other = $this->createWorkspace('Other');
        $foreign = $this->createClientIn($other, 'Foreign Ltd');
        $foreignProject = $this->createProjectIn($other, 'Foreign project', $foreign);
        $this->inWorkspace($other, function () use ($foreign): void {
            $foreign->archive(CarbonImmutable::now());
            $this->entityManager()
                ->flush();
        });
        $this->entityManager()
            ->clear();

        $options = $this->choices->choices((string) $foreign->getId(), (string) $foreignProject->getId(), [], false);

        self::assertSame([], $options['clients']);
        self::assertSame([], $options['projects']);
    }
}
