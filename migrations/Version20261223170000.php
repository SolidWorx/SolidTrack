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

use App\Entity\MemberProfile;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Entity\WorkspaceSettings;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function is_string;
use function sprintf;

/**
 * Adds the workspace settings and member profiles, and stops a user with time from being deleted.
 *
 * - workspace_settings holds one row per workspace; every existing workspace gets one with the
 *   defaults, keeping the timezone the workspace already had.
 * - member_profiles holds one row per membership; every existing member gets one with the defaults.
 * - The foreign key from time entries to users no longer lets the database delete a user who has time.
 *
 * Down drops the tables and puts the foreign key back as it was.
 */
final class Version20261223170000 extends AbstractMigration
{
    private const string TIME_ENTRY_USER_FK = 'FK_797F12A3A76ED395';

    #[Override]
    public function getDescription(): string
    {
        return 'Add workspace settings and member profiles, and restrict deleting users who have time entries';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $settings = $schema->createTable(WorkspaceSettings::TABLE_NAME);
        $settings->addColumn('id', UlidType::NAME);
        $settings->addColumn('tenant_id', UlidType::NAME);
        $settings->addColumn('timezone', Types::STRING, ['length' => 64]);
        $settings->addColumn('currency', Types::STRING, ['length' => 3, 'fixed' => true]);
        $settings->addColumn('week_start', Types::SMALLINT, ['default' => 1]);
        $settings->addColumn('entry_mode', Types::STRING, ['length' => 32, 'default' => 'timer_and_range']);
        $settings->addColumn('default_rate_minor', Types::BIGINT, ['notnull' => false]);
        $settings->addColumn('rounding_interval_seconds', Types::INTEGER, ['default' => 0]);
        $settings->addColumn('rounding_mode', Types::STRING, ['length' => 16, 'default' => 'nearest']);
        $settings->addColumn('rounding_minimum_seconds', Types::INTEGER, ['default' => 0]);
        $settings->addColumn('policy_require_project', Types::BOOLEAN, ['default' => false]);
        $settings->addColumn('policy_require_task', Types::BOOLEAN, ['default' => false]);
        $settings->addColumn('policy_require_description', Types::BOOLEAN, ['default' => false]);
        $settings->addColumn('policy_require_tag', Types::BOOLEAN, ['default' => false]);
        $settings->addColumn('policy_overlap', Types::STRING, ['length' => 8, 'default' => 'warn']);
        $settings->addColumn('policy_future_days', Types::INTEGER, ['notnull' => false, 'default' => 0]);
        $settings->addColumn('policy_min_seconds', Types::INTEGER, ['default' => 0]);
        $settings->addColumn('policy_max_daily_seconds', Types::INTEGER, ['default' => 43200]);
        $settings->addColumn('timer_max_seconds', Types::INTEGER, ['notnull' => false, 'default' => 43200]);
        $settings->addColumn('lock_date', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $settings->addColumn('auto_lock_after_days', Types::SMALLINT, ['notnull' => false]);
        $settings->addColumn('default_billable', Types::BOOLEAN, ['default' => true]);
        $settings->setPrimaryKey(['id']);
        $settings->addUniqueIndex(['tenant_id'], 'uniq_workspace_settings_tenant');
        $settings->addForeignKeyConstraint(Tenant::TABLE_NAME, ['tenant_id'], ['id'], ['onDelete' => 'CASCADE']);

        $profiles = $schema->createTable(MemberProfile::TABLE_NAME);
        $profiles->addColumn('id', UlidType::NAME);
        $profiles->addColumn('tenant_id', UlidType::NAME);
        $profiles->addColumn('membership_id', UlidType::NAME);
        $profiles->addColumn('capacity_seconds_per_week', Types::INTEGER, ['default' => MemberProfile::DEFAULT_CAPACITY_SECONDS]);
        $profiles->addColumn('working_days', Types::SMALLINT, ['default' => 31]);
        $profiles->addColumn('default_rate_minor', Types::BIGINT, ['notnull' => false]);
        $profiles->addColumn('started_on', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $profiles->addColumn('ended_on', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $profiles->setPrimaryKey(['id']);
        $profiles->addUniqueIndex(['membership_id']);
        $profiles->addIndex(['tenant_id']);
        $profiles->addForeignKeyConstraint(Tenant::TABLE_NAME, ['tenant_id'], ['id'], ['onDelete' => 'CASCADE']);
        $profiles->addForeignKeyConstraint(UserTenant::TABLE_NAME, ['membership_id'], ['id'], ['onDelete' => 'CASCADE']);

        $timeEntries = $schema->getTable(TimeEntry::TABLE_NAME);
        $timeEntries->removeForeignKey(self::TIME_ENTRY_USER_FK);
        $timeEntries->addForeignKeyConstraint(User::TABLE_NAME, ['user_id'], ['id'], ['onDelete' => 'RESTRICT'], self::TIME_ENTRY_USER_FK);
    }

    /**
     * Data, not DDL, so it runs once the tables exist: every workspace and member that is already
     * there gets what a new one would.
     */
    #[Override]
    public function postUp(Schema $schema): void
    {
        $workspaces = $this->connection->fetchAllAssociative(sprintf('SELECT id, timezone FROM %s', Tenant::TABLE_NAME));
        foreach ($workspaces as $workspace) {
            $timezone = is_string($workspace['timezone']) && $workspace['timezone'] !== '' ? $workspace['timezone'] : WorkspaceSettings::DEFAULT_TIMEZONE;

            $this->connection->insert(WorkspaceSettings::TABLE_NAME, [
                'id' => new Ulid(),
                'tenant_id' => Ulid::fromString($workspace['id']),
                'timezone' => $timezone,
                'currency' => WorkspaceSettings::DEFAULT_CURRENCY,
            ], [
                'id' => UlidType::NAME,
                'tenant_id' => UlidType::NAME,
            ]);
        }

        $memberships = $this->connection->fetchAllAssociative(sprintf('SELECT id, tenant_id FROM %s', UserTenant::TABLE_NAME));
        foreach ($memberships as $membership) {
            $this->connection->insert(MemberProfile::TABLE_NAME, [
                'id' => new Ulid(),
                'tenant_id' => Ulid::fromString($membership['tenant_id']),
                'membership_id' => Ulid::fromString($membership['id']),
            ], [
                'id' => UlidType::NAME,
                'tenant_id' => UlidType::NAME,
                'membership_id' => UlidType::NAME,
            ]);
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $timeEntries = $schema->getTable(TimeEntry::TABLE_NAME);
        $timeEntries->removeForeignKey(self::TIME_ENTRY_USER_FK);
        $timeEntries->addForeignKeyConstraint(User::TABLE_NAME, ['user_id'], ['id'], [], self::TIME_ENTRY_USER_FK);

        $schema->dropTable(MemberProfile::TABLE_NAME);
        $schema->dropTable(WorkspaceSettings::TABLE_NAME);
    }
}
