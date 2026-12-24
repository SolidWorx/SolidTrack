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

namespace App\Tests\Controller;

use App\Controller\ProjectController;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\TimeEntry;
use App\Enum\TimeEntrySource;
use App\Enum\TimeEntryStatus;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Money\Money;

#[CoversClass(ProjectController::class)]
final class ProjectShowPageTest extends WorkspaceTestCase
{
    public function testShowDisplaysProjectOverviewAndEntries(): void
    {
        $client = static::createClient();
        $em = $this->entityManager();
        $workspace = $this->createWorkspace();

        $user = $this->createMember($workspace, workspaceRole: 'owner');

        $project = null;
        $this->inWorkspace($workspace, function () use ($em, $user, &$project): void {
            $clientEntity = new Client();
            $clientEntity->setName('Acme')
                ->setCurrency('USD');
            $em->persist($clientEntity);

            $project = new Project();
            $project->setName('Marketing Website');
            $project->setClient($clientEntity);
            $project->setRate(Money::of('100', $project->getCurrency()));
            $em->persist($project);

            $entry = new TimeEntry();
            $entry->setUser($user)
                ->setProject($project)
                ->setStartedAt(CarbonImmutable::parse('2026-05-10 09:00:00'))
                ->setEndedAt(CarbonImmutable::parse('2026-05-10 11:00:00'))
                ->setBillable(true)
                ->setDescription('Landing page work')
                ->setStatus(TimeEntryStatus::COMPLETED)
                ->setSource(TimeEntrySource::Manual);
            $em->persist($entry);
            $em->flush();
        });

        $this->loginAs($client, $user);
        $client->request('GET', '/projects/' . $project?->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Marketing Website');
        self::assertSelectorTextContains('body', 'Total tracked');
        self::assertSelectorTextContains('body', 'Landing page work');
    }
}
