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

namespace App\Tests\Entity;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use App\Enum\TimeEntryStatus;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Carbon\CarbonImmutable;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * What the database itself guarantees about workspaces and running timers.
 */
#[CoversClass(Client::class)]
#[CoversClass(Project::class)]
#[CoversClass(Tag::class)]
#[CoversClass(TimeEntry::class)]
final class WorkspaceConstraintsTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testTwoWorkspacesCanUseTheSameNames(): void
    {
        $first = $this->createWorkspace('First');
        $second = $this->createWorkspace('Second');

        $tags = [];
        foreach ([$first, $second] as $workspace) {
            $client = $this->createClientIn($workspace, 'Acme');
            $this->createProjectIn($workspace, 'Website', $client);
            $tags[] = $this->createTagIn($workspace, 'meeting');
        }

        self::assertCount(2, $tags);
        self::assertNotEquals($tags[0]->getTenantId(), $tags[1]->getTenantId());
    }

    public function testANameCannotRepeatInsideAWorkspace(): void
    {
        $workspace = $this->createWorkspace();
        $client = $this->createClientIn($workspace, 'Acme');
        $this->createProjectIn($workspace, 'Website', $client);
        $this->createTagIn($workspace, 'meeting');

        $validator = static::getContainer()->get(ValidatorInterface::class);

        $duplicates = $this->inWorkspace($workspace, function () use ($client): array {
            $tag = new Tag();
            $tag->setName('meeting');
            $otherClient = new Client();
            $otherClient->setName('Acme');
            $project = new Project();
            $project->setName('Website');
            $project->setClient($client);

            return [$tag, $otherClient, $project];
        });

        foreach ($duplicates as $duplicate) {
            $violations = $this->inWorkspace($workspace, fn () => $validator->validate($duplicate));
            self::assertCount(1, $violations, $duplicate::class . ' should be rejected as a duplicate.');
        }
    }

    public function testTheDatabaseRefusesADuplicateNameInsideAWorkspace(): void
    {
        $workspace = $this->createWorkspace();
        $this->createTagIn($workspace, 'meeting');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createTagIn($workspace, 'meeting');
    }

    public function testTheValidatorAcceptsTheSameNameInAnotherWorkspace(): void
    {
        $first = $this->createWorkspace('First');
        $second = $this->createWorkspace('Second');
        $this->createTagIn($first, 'meeting');

        $validator = static::getContainer()->get(ValidatorInterface::class);
        $tag = new Tag();
        $tag->setName('meeting');

        self::assertCount(0, $this->inWorkspace($second, fn () => $validator->validate($tag)));
    }

    public function testARowCannotBeStoredWithoutAWorkspace(): void
    {
        $client = new Client();
        $client->setName('Orphan');
        $this->entityManager()
            ->persist($client);

        $this->expectException(NotNullConstraintViolationException::class);
        $this->entityManager()
            ->flush();
    }

    public function testTheDatabaseRefusesASecondRunningEntryForTheSameUserAndWorkspace(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $this->createRunningEntryIn($workspace, $member);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createRunningEntryIn($workspace, $member);
    }

    public function testFinishedEntriesDoNotCountAsRunning(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $project = $this->createProjectIn($workspace);

        $entries = [
            $this->createCompletedEntryIn($workspace, $member, $project),
            $this->createCompletedEntryIn($workspace, $member, $project),
            $this->createRunningEntryIn($workspace, $member),
        ];

        self::assertCount(3, array_unique(array_map(static fn (TimeEntry $entry): string => (string) $entry->getId(), $entries)));
    }

    public function testDifferentUsersCanRunTimersInTheSameWorkspace(): void
    {
        $workspace = $this->createWorkspace();

        $first = $this->createRunningEntryIn($workspace, $this->createMember($workspace));
        $second = $this->createRunningEntryIn($workspace, $this->createMember($workspace));

        self::assertNotEquals($first->getId(), $second->getId());
    }

    public function testStoppingATimerFreesTheUserToStartAnother(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $first = $this->createRunningEntryIn($workspace, $member);

        $this->inWorkspace($workspace, function () use ($first): void {
            $first->setStatus(TimeEntryStatus::COMPLETED)
                ->setDateEnd(CarbonImmutable::now());
            $this->entityManager()
                ->flush();
        });

        $second = $this->createRunningEntryIn($workspace, $member);

        self::assertNotEquals($first->getId(), $second->getId());
    }
}
