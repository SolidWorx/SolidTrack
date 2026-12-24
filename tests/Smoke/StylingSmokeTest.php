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

namespace App\Tests\Smoke;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Money\Money;

/**
 * Every page renders.
 *
 * The templates share a handful of building blocks (`StatCard`, `_tag_chips`,
 * `_pagination`, the platform's page-header blocks), so a change to one of them
 * can break pages far from where it was edited.
 */
#[CoversNothing]
final class StylingSmokeTest extends WorkspaceTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'dashboard' => ['/dashboard'];
        yield 'report summary' => ['/reports?type=summary'];
        yield 'report detailed' => ['/reports?type=detailed'];
        yield 'projects' => ['/projects'];
        yield 'clients' => ['/clients'];
        yield 'tags' => ['/tags'];
        yield 'new project' => ['/projects/new'];
        yield 'new client' => ['/clients/new'];
        yield 'new tag' => ['/tags/new'];
    }

    #[DataProvider('pages')]
    public function testPageRenders(string $uri): void
    {
        $browser = static::createClient();
        $em = $this->entityManager();
        $workspace = $this->createWorkspace();
        $user = $this->createMember($workspace, workspaceRole: 'owner');

        $this->inWorkspace($workspace, static function () use ($em, $user): void {

            $clientEntity = new Client();
            $clientEntity->setName('Acme')
                ->setCurrency('USD');
            $em->persist($clientEntity);

            $project = new Project();
            $project->setName('Marketing Website');
            $project->setClient($clientEntity)
                ->setRate(Money::of('100', 'USD'));
            $em->persist($project);

            $tag = new Tag();
            $tag->setName('design')
                ->setColor('#e91e63');
            $em->persist($tag);

            $entry = new TimeEntry();
            $entry->setUser($user)
                ->setProject($project)
                ->setStartedAt(CarbonImmutable::now()->subHours(3))
                ->setEndedAt(CarbonImmutable::now()->subHour())
                ->setBillable(true)
                ->setDescription('Landing page work')
                ->setStatus(TimeEntryStatus::COMPLETED)
                ->setSource(TimeEntrySource::Manual);
            $entry->addTag($tag);
            $em->persist($entry);

            $entry2 = new TimeEntry();
            $entry2->setUser($user)
                ->setProject($project)
                ->setStartedAt(CarbonImmutable::now()->subHours(8))
                ->setEndedAt(CarbonImmutable::now()->subHours(7))
                ->setBillable(false)
                ->setDescription('Standup')
                ->setStatus(TimeEntryStatus::COMPLETED)
                ->setSource(TimeEntrySource::Manual);
            $em->persist($entry2);

            $em->flush();
        });

        $this->loginAs($browser, $user);
        // `/projects` and `/clients` 301 to a trailing-slash duplicate route.
        $browser->followRedirects();
        $browser->request('GET', $uri);

        self::assertResponseIsSuccessful();
        // A page that redirects to workspace selection or onboarding is still a 200, so make
        // sure we ended up where we asked to go.
        self::assertContains($browser->getRequest()->getPathInfo(), [$uri, $uri . '/', explode('?', $uri)[0], explode('?', $uri)[0] . '/']);
    }
}
