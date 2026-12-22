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
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\AbortMigration;
use Override;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function array_map;
use function sprintf;

/**
 * Makes the workspace mandatory on every domain table and adds the running-timer constraint.
 *
 * Rows without a workspace cannot be given one safely, so the migration refuses to run while any
 * exist and says how many there are and where. Assign them to a workspace (or delete them) first,
 * for example: UPDATE clients SET tenant_id = <workspace id> WHERE tenant_id IS NULL. Existing
 * installs that went through workspace onboarding have no such rows.
 *
 * Likewise a user with two running entries in one workspace is refused: stop one of them first.
 */
final class Version20261222130000 extends AbstractMigration
{
    private const array TABLES = [Client::TABLE_NAME, Project::TABLE_NAME, Tag::TABLE_NAME, TimeEntry::TABLE_NAME];

    #[Override]
    public function getDescription(): string
    {
        return 'Make tenant_id NOT NULL on the domain tables and allow at most one running time entry per user and workspace';
    }

    #[Override]
    public function preUp(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $count = (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE tenant_id IS NULL', $table));

            if ($count > 0) {
                throw new AbortMigration(sprintf(
                    'Cannot make tenant_id mandatory: %d row(s) in "%s" belong to no workspace. Assign them to a workspace (UPDATE %s SET tenant_id = <workspace id> WHERE tenant_id IS NULL) or delete them, then run the migration again.',
                    $count,
                    $table,
                    $table,
                ));
            }
        }

        $duplicates = (int) $this->connection->fetchOne(sprintf(
            "SELECT COUNT(*) FROM (SELECT 1 FROM %s WHERE status = 'tracking' GROUP BY tenant_id, user_id HAVING COUNT(*) > 1) running",
            TimeEntry::TABLE_NAME,
        ));

        if ($duplicates > 0) {
            throw new AbortMigration(sprintf(
                '%d user(s) have more than one running time entry in the same workspace. Stop all but one of them, then run the migration again.',
                $duplicates,
            ));
        }
    }

    #[Override]
    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $schema->getTable($table)
                ->modifyColumn('tenant_id', ['notnull' => true]);
        }

        $entries = $schema->getTable(TimeEntry::TABLE_NAME);
        $entries->addColumn('running_user_id', UlidType::NAME, ['notnull' => false]);
        $entries->addUniqueIndex(['tenant_id', 'running_user_id'], 'uniq_time_entries_running_user');
    }

    #[Override]
    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement(sprintf(
            "UPDATE %s SET running_user_id = user_id WHERE status = 'tracking'",
            TimeEntry::TABLE_NAME,
        ));
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $entries = $schema->getTable(TimeEntry::TABLE_NAME);
        self::dropIndexOn($entries, 'tenant_id', 'running_user_id');
        $entries->dropColumn('running_user_id');

        foreach (self::TABLES as $table) {
            $schema->getTable($table)
                ->modifyColumn('tenant_id', ['notnull' => false]);
        }
    }

    /**
     * Drops the index spanning exactly the given columns, so index names stay Doctrine's to generate.
     */
    private static function dropIndexOn(Table $table, string ...$columns): void
    {
        foreach ($table->getIndexes() as $name => $index) {
            $indexedColumns = array_map(
                static fn (IndexedColumn $indexedColumn): string => $indexedColumn->getColumnName()
                    ->toString(),
                $index->getIndexedColumns(),
            );

            if ($indexedColumns === $columns) {
                $table->dropIndex($name);

                return;
            }
        }
    }
}
