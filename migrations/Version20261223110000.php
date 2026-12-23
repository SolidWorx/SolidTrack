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

namespace DoctrineMigrations;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\Tag;
use App\Entity\TimeEntry;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;

/**
 * Archives clients, projects and tags instead of deleting them.
 *
 * - projects.status is new; every existing project becomes "active".
 * - clients.archived_at and tags.archived_at are new; every existing row stays unarchived (null).
 * - The foreign keys from projects to clients, from time entries to projects and from the time entry tag
 *   table to tags become ON DELETE RESTRICT, so a database delete can no longer remove tracked time.
 *   The key from the tag table to time entries stays ON DELETE CASCADE, so deleting an entry still
 *   removes its tag rows.
 *
 * Down restores the cascading keys and drops the new columns.
 */
final class Version20261223110000 extends AbstractMigration
{
    private const string ENTRY_TAGS_TABLE = 'time_entry_tags';

    #[Override]
    public function getDescription(): string
    {
        return 'Add project status and client/tag archived_at, and restrict deletes of referenced clients, projects and tags';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $schema->getTable(Project::TABLE_NAME)
            ->addColumn('status', Types::STRING, ['length' => 20, 'default' => 'active']);
        $schema->getTable(Client::TABLE_NAME)
            ->addColumn('archived_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $schema->getTable(Tag::TABLE_NAME)
            ->addColumn('archived_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);

        $this->changeDeleteRule($schema->getTable(Project::TABLE_NAME), Client::TABLE_NAME, 'RESTRICT');
        $this->changeDeleteRule($schema->getTable(TimeEntry::TABLE_NAME), Project::TABLE_NAME, 'RESTRICT');
        $this->changeDeleteRule($schema->getTable(self::ENTRY_TAGS_TABLE), Tag::TABLE_NAME, 'RESTRICT');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->changeDeleteRule($schema->getTable(self::ENTRY_TAGS_TABLE), Tag::TABLE_NAME, 'CASCADE');
        $this->changeDeleteRule($schema->getTable(TimeEntry::TABLE_NAME), Project::TABLE_NAME, 'CASCADE');
        $this->changeDeleteRule($schema->getTable(Project::TABLE_NAME), Client::TABLE_NAME, 'CASCADE');

        $schema->getTable(Tag::TABLE_NAME)
            ->dropColumn('archived_at');
        $schema->getTable(Client::TABLE_NAME)
            ->dropColumn('archived_at');
        $schema->getTable(Project::TABLE_NAME)
            ->dropColumn('status');
    }

    /**
     * Replaces the foreign key towards the referenced table with one that has the given delete rule.
     * Name, columns and referenced columns stay as they were.
     */
    private function changeDeleteRule(Table $table, string $referencedTable, string $rule): void
    {
        foreach ($table->getForeignKeys() as $foreignKey) {
            if ($foreignKey->getForeignTableName() !== $referencedTable) {
                continue;
            }

            $table->removeForeignKey($foreignKey->getObjectName()->toString());
            $table->addForeignKeyConstraint(
                $referencedTable,
                $foreignKey->getLocalColumns(),
                $foreignKey->getForeignColumns(),
                ['onDelete' => $rule],
                $foreignKey->getObjectName()->toString(),
            );
        }
    }
}
