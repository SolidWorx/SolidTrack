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
use App\Entity\User;
use App\Tests\Support\CreatesWorkspaceData;
use App\Tests\Support\WorkspaceTestCase;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * What the database itself refuses: tracked time cannot be removed by deleting what it points at.
 */
#[CoversClass(Client::class)]
#[CoversClass(Project::class)]
#[CoversClass(Tag::class)]
#[CoversClass(TimeEntry::class)]
#[CoversClass(User::class)]
final class ArchiveConstraintsTest extends WorkspaceTestCase
{
    use CreatesWorkspaceData;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testDeletingAProjectWithEntriesFails(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $project = $this->createProjectIn($workspace);
        $this->createCompletedEntryIn($workspace, $member, $project);

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->deleteRow(Project::TABLE_NAME, $project->getId());
    }

    public function testDeletingAClientWithProjectsFails(): void
    {
        $workspace = $this->createWorkspace();
        $project = $this->createProjectIn($workspace);

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->deleteRow(Client::TABLE_NAME, $project->getClient()?->getId());
    }

    public function testDeletingATagUsedOnAnEntryFails(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $entry = $this->createCompletedEntryIn($workspace, $member, $this->createProjectIn($workspace));
        $tag = $this->createTagIn($workspace, 'used');
        $entry->addTag($tag);
        $this->entityManager()
            ->flush();

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->deleteRow(Tag::TABLE_NAME, $tag->getId());
    }

    public function testDeletingAnEntryStillRemovesItsTagLinks(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $entry = $this->createCompletedEntryIn($workspace, $member, $this->createProjectIn($workspace));
        $tag = $this->createTagIn($workspace, 'used');
        $entry->addTag($tag);
        $this->entityManager()
            ->flush();

        $this->deleteRow(TimeEntry::TABLE_NAME, $entry->getId());

        $links = $this->entityManager()
            ->getConnection()
            ->fetchOne('SELECT COUNT(*) FROM time_entry_tags');
        self::assertEquals(0, $links);
    }

    public function testDeletingAUserWithTimeEntriesFails(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $this->createCompletedEntryIn($workspace, $member, $this->createProjectIn($workspace));

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->deleteRow(User::TABLE_NAME, $member->getId());
    }

    public function testAUserWithoutTimeCanStillBeDeletedFromTheDatabase(): void
    {
        $workspace = $this->createWorkspace();
        $member = $this->createMember($workspace);
        $this->entityManager()->getConnection()->executeStatement('DELETE FROM platform_user_tenant WHERE 1=1');

        self::assertSame(1, $this->deleteRow(User::TABLE_NAME, $member->getId()));
    }

    public function testAnUnusedProjectCanBeDeletedFromTheDatabase(): void
    {
        $workspace = $this->createWorkspace();
        $project = $this->createProjectIn($workspace);

        self::assertSame(1, $this->deleteRow(Project::TABLE_NAME, $project->getId()));
    }

    private function deleteRow(string $table, mixed $id): int
    {
        return (int) $this->entityManager()
            ->getConnection()
            ->executeStatement(sprintf('DELETE FROM %s WHERE id = ?', $table), [$id], [UlidType::NAME]);
    }
}
