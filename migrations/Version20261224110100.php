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

use App\Entity\Task;
use App\Entity\TimeEntry;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * Lets a time entry point at a task. It is its own migration so that going down removes the foreign
 * key before the tasks table is dropped, which PostgreSQL requires.
 */
final class Version20261224110100 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add the task to time entries';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $entries = $schema->getTable(TimeEntry::TABLE_NAME);
        $entries->addColumn('task_id', UlidType::NAME, ['notnull' => false]);
        $entries->addIndex(['task_id']);
        $entries->addForeignKeyConstraint(Task::TABLE_NAME, ['task_id'], ['id'], ['onDelete' => 'RESTRICT']);
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $entries = $schema->getTable(TimeEntry::TABLE_NAME);
        foreach ($entries->getForeignKeys() as $foreignKey) {
            if ($foreignKey->getReferencedTableName()->toString() === Task::TABLE_NAME) {
                $entries->dropForeignKey($foreignKey->getObjectName()->toString());
            }
        }

        foreach ($entries->getIndexes() as $index) {
            if ($index->getIndexedColumns()[0]->getColumnName()->toString() === 'task_id') {
                $entries->dropIndex($index->getObjectName()->toString());
            }
        }

        $entries->dropColumn('task_id');
    }
}
