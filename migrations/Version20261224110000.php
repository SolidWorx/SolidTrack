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

use App\Doctrine\Migration\ClientCurrencyBackfill;
use App\Entity\Client;
use App\Entity\Project;
use App\Entity\ProjectMember;
use App\Entity\Tag;
use App\Entity\Task;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use LogicException;
use Override;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function sprintf;

/**
 * Completes the client, project and task data model.
 *
 * - clients get a code, email, notes, default rate and rounding override, and their currency is
 *   required: clients without one take their workspace's currency (or USD when it has none).
 * - projects may have no client (internal projects) and get a code, description, visibility,
 *   billable default, start and due dates and a rounding override.
 * - tasks and project members are new (time entries get their task in the next migration).
 * - clients, projects, tasks and tags can be soft-deleted, and workspaces keep a default task list.
 *
 * Down removes all of it again. Projects without a client cannot go back to requiring one, so internal
 * projects are deleted first; if one still has tracked time, the foreign key stops the down migration.
 */
final class Version20261224110000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add tasks, project members, soft delete and the extra client and project fields';
    }

    /**
     * Data, not DDL: clients without a currency take the one of their workspace so the column can be
     * made required.
     */
    #[Override]
    public function preUp(Schema $schema): void
    {
        ClientCurrencyBackfill::run($this->connection);
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $clients = $schema->getTable(Client::TABLE_NAME);
        $clients->modifyColumn('currency', ['notnull' => true]);
        $clients->addColumn('code', Types::STRING, ['length' => 32, 'notnull' => false]);
        $clients->addColumn('email', Types::STRING, ['length' => 255, 'notnull' => false]);
        $clients->addColumn('notes', Types::TEXT, ['notnull' => false]);
        $clients->addColumn('default_rate_minor', Types::BIGINT, ['notnull' => false]);
        $this->addRoundingOverride($clients);
        $this->addSoftDelete($clients);
        $clients->addUniqueIndex(['tenant_id', 'code']);

        $projects = $schema->getTable(Project::TABLE_NAME);
        $projects->modifyColumn('client_id', ['notnull' => false]);
        $projects->addColumn('code', Types::STRING, ['length' => 32, 'notnull' => false]);
        $projects->addColumn('description', Types::TEXT, ['notnull' => false]);
        $projects->addColumn('visibility', Types::STRING, ['length' => 20, 'default' => 'public']);
        $projects->addColumn('billable_default', Types::BOOLEAN, ['default' => true]);
        $projects->addColumn('starts_on', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $projects->addColumn('due_on', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $this->addRoundingOverride($projects);
        $this->addSoftDelete($projects);
        $projects->addUniqueIndex(['tenant_id', 'code']);

        $this->addSoftDelete($schema->getTable(Tag::TABLE_NAME));

        $tasks = $schema->createTable(Task::TABLE_NAME);
        $tasks->addColumn('id', UlidType::NAME);
        $tasks->addColumn('name', Types::STRING, ['length' => 150]);
        $tasks->addColumn('billable', Types::BOOLEAN, ['notnull' => false]);
        $tasks->addColumn('position', Types::INTEGER, ['default' => 0]);
        $tasks->addColumn('archived_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $tasks->addColumn('project_id', UlidType::NAME);
        $tasks->addColumn('tenant_id', UlidType::NAME);
        $this->addSoftDelete($tasks);
        $tasks->setPrimaryKey(['id']);
        $tasks->addIndex(['tenant_id']);
        $tasks->addUniqueIndex(['tenant_id', 'project_id', 'name']);
        $tasks->addIndex(['project_id']);
        $tasks->addForeignKeyConstraint(Project::TABLE_NAME, ['project_id'], ['id'], ['onDelete' => 'CASCADE']);
        $tasks->addForeignKeyConstraint(Tenant::TABLE_NAME, ['tenant_id'], ['id'], ['onDelete' => 'CASCADE']);

        $members = $schema->createTable(ProjectMember::TABLE_NAME);
        $members->addColumn('id', UlidType::NAME);
        $members->addColumn('role', Types::STRING, ['length' => 20, 'default' => 'member']);
        $members->addColumn('rate_minor', Types::BIGINT, ['notnull' => false]);
        $members->addColumn('project_id', UlidType::NAME);
        $members->addColumn('user_id', UlidType::NAME);
        $members->addColumn('tenant_id', UlidType::NAME);
        $members->setPrimaryKey(['id']);
        $members->addIndex(['tenant_id']);
        $members->addUniqueIndex(['tenant_id', 'project_id', 'user_id']);
        $members->addIndex(['project_id']);
        $members->addIndex(['user_id']);
        $members->addForeignKeyConstraint(Project::TABLE_NAME, ['project_id'], ['id'], ['onDelete' => 'CASCADE']);
        $members->addForeignKeyConstraint(User::TABLE_NAME, ['user_id'], ['id'], ['onDelete' => 'RESTRICT']);
        $members->addForeignKeyConstraint(Tenant::TABLE_NAME, ['tenant_id'], ['id'], ['onDelete' => 'CASCADE']);

        $schema->getTable(WorkspaceSettings::TABLE_NAME)
            ->addColumn('default_tasks', Types::JSON, ['notnull' => false]);
    }

    #[Override]
    public function preDown(Schema $schema): void
    {
        // Internal projects have no client, which the old schema does not allow.
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE client_id IS NULL', Project::TABLE_NAME));
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $schema->getTable(WorkspaceSettings::TABLE_NAME)->dropColumn('default_tasks');

        $schema->dropTable(ProjectMember::TABLE_NAME);
        $schema->dropTable(Task::TABLE_NAME);

        $this->dropSoftDelete($schema->getTable(Tag::TABLE_NAME));

        $projects = $schema->getTable(Project::TABLE_NAME);
        $projects->dropIndex($this->codeIndexName($projects));
        $this->dropSoftDelete($projects);
        $this->dropRoundingOverride($projects);
        foreach (['code', 'description', 'visibility', 'billable_default', 'starts_on', 'due_on'] as $column) {
            $projects->dropColumn($column);
        }

        $projects->modifyColumn('client_id', ['notnull' => true]);

        $clients = $schema->getTable(Client::TABLE_NAME);
        $clients->dropIndex($this->codeIndexName($clients));
        $this->dropSoftDelete($clients);
        $this->dropRoundingOverride($clients);
        foreach (['code', 'email', 'notes', 'default_rate_minor'] as $column) {
            $clients->dropColumn($column);
        }

        $clients->modifyColumn('currency', ['notnull' => false]);
    }

    private function addRoundingOverride(Table $table): void
    {
        $table->addColumn('rounding_interval_seconds', Types::INTEGER, ['notnull' => false]);
        $table->addColumn('rounding_mode', Types::STRING, ['length' => 16, 'notnull' => false]);
        $table->addColumn('rounding_minimum_seconds', Types::INTEGER, ['notnull' => false]);
    }

    private function dropRoundingOverride(Table $table): void
    {
        $table->dropColumn('rounding_interval_seconds');
        $table->dropColumn('rounding_mode');
        $table->dropColumn('rounding_minimum_seconds');
    }

    private function addSoftDelete(Table $table): void
    {
        $table->addColumn('deleted_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('deleted_by', UlidType::NAME, ['notnull' => false]);
        $table->addIndex(['deleted_by']);
        $table->addForeignKeyConstraint(User::TABLE_NAME, ['deleted_by'], ['id'], ['onDelete' => 'SET NULL']);
    }

    private function dropSoftDelete(Table $table): void
    {
        foreach ($table->getForeignKeys() as $foreignKey) {
            if ($foreignKey->getReferencingColumnNames()[0]->toString() === 'deleted_by') {
                $table->dropForeignKey($foreignKey->getObjectName()->toString());
            }
        }

        foreach ($table->getIndexes() as $index) {
            if ($index->getIndexedColumns()[0]->getColumnName()->toString() === 'deleted_by') {
                $table->dropIndex($index->getObjectName()->toString());
            }
        }

        $table->dropColumn('deleted_at');
        $table->dropColumn('deleted_by');
    }

    private function codeIndexName(Table $table): string
    {
        foreach ($table->getIndexes() as $index) {
            $columns = array_map(static fn ($column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
            if ($columns === ['tenant_id', 'code']) {
                return $index->getObjectName()->toString();
            }
        }

        throw new LogicException('The code index is missing.');
    }
}
