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

use App\Entity\User;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;
use SolidWorx\Platform\PlatformBundle\Doctrine\Migration\UserTenantRoleBackfill;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * Brings the schema up to the platform's preferences and member roles.
 *
 * - users.timezone, users.locale and users.preferences hold the personal preferences.
 * - platform_tenant.timezone is the workspace timezone members fall back to.
 * - platform_user_tenant.role and deactivated_at carry the member's role; every existing workspace
 *   makes its first member (the one who created it) the owner, the rest stay members.
 * - platform_tenant_invitation stores invitations to join a workspace.
 *
 * Down drops all of it again.
 */
final class Version20261223160000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add user and workspace timezone, user locale and preferences, member roles and the invitation table';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $users = $schema->getTable(User::TABLE_NAME);
        $users->addColumn('timezone', Types::STRING, ['length' => 64, 'notnull' => false]);
        $users->addColumn('locale', Types::STRING, ['length' => 16, 'notnull' => false]);
        $users->addColumn('preferences', Types::JSON, ['notnull' => false]);

        $schema->getTable(Tenant::TABLE_NAME)
            ->addColumn('timezone', Types::STRING, ['length' => 64, 'notnull' => false]);

        $memberships = $schema->getTable(UserTenant::TABLE_NAME);
        $memberships->addColumn('role', Types::STRING, ['length' => 64, 'default' => 'member']);
        $memberships->addColumn('deactivated_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);

        $invitations = $schema->createTable(Invitation::TABLE_NAME);
        $invitations->addColumn('id', UlidType::NAME);
        $invitations->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $invitations->addColumn('accepted_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $invitations->addColumn('revoked_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $invitations->addColumn('email', Types::STRING, ['length' => 255]);
        $invitations->addColumn('role', Types::STRING, ['length' => 64]);
        $invitations->addColumn('token_hash', Types::STRING, ['length' => 64]);
        $invitations->addColumn('expires_at', Types::DATETIME_IMMUTABLE);
        $invitations->addColumn('tenant_id', UlidType::NAME);
        $invitations->addColumn('invited_by_id', UlidType::NAME, ['notnull' => false]);
        $invitations->setPrimaryKey(['id']);
        $invitations->addIndex(['tenant_id', 'email'], 'idx_invitation_tenant_email');
        $invitations->addUniqueIndex(['token_hash'], 'uniq_invitation_token_hash');
        $invitations->addIndex(['tenant_id']);
        $invitations->addIndex(['invited_by_id']);
        $invitations->addForeignKeyConstraint(Tenant::TABLE_NAME, ['tenant_id'], ['id'], ['onDelete' => 'CASCADE']);
        $invitations->addForeignKeyConstraint(User::TABLE_NAME, ['invited_by_id'], ['id'], ['onDelete' => 'SET NULL']);
    }

    /**
     * Data, not DDL, so it runs once the role column exists: each workspace's creator becomes its owner.
     */
    #[Override]
    public function postUp(Schema $schema): void
    {
        UserTenantRoleBackfill::run($this->connection);
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $schema->dropTable(Invitation::TABLE_NAME);

        $memberships = $schema->getTable(UserTenant::TABLE_NAME);
        $memberships->dropColumn('role');
        $memberships->dropColumn('deactivated_at');

        $schema->getTable(Tenant::TABLE_NAME)
            ->dropColumn('timezone');

        $users = $schema->getTable(User::TABLE_NAME);
        $users->dropColumn('timezone');
        $users->dropColumn('locale');
        $users->dropColumn('preferences');
    }
}
