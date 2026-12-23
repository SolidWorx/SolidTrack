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
use App\Entity\User;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function array_map;

final class Version20260915111058 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Create the tenant and membership tables, scope the client/project/tag uniqueness per tenant, and add the platform user columns';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $tenants = $schema->createTable(Tenant::TABLE_NAME);
        $tenants->addColumn('id', UlidType::NAME);
        $tenants->addColumn('name', Types::STRING, ['length' => 255]);
        $tenants->addColumn('domain', Types::STRING, ['length' => 255, 'notnull' => false]);
        $tenants->addColumn('created_by_id', UlidType::NAME, ['notnull' => false]);
        $tenants->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $tenants->setPrimaryKey(['id']);
        $tenants->addUniqueIndex(['domain']);

        $userTenants = $schema->createTable(UserTenant::TABLE_NAME);
        $userTenants->addColumn('id', UlidType::NAME);
        $userTenants->addColumn('user_id', UlidType::NAME);
        $userTenants->addColumn('tenant_id', UlidType::NAME);
        $userTenants->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $userTenants->setPrimaryKey(['id']);
        $userTenants->addUniqueIndex(['user_id', 'tenant_id'], 'uniq_user_tenant');
        $userTenants->addIndex(['user_id']);
        $userTenants->addIndex(['tenant_id']);
        $userTenants->addForeignKeyConstraint(User::TABLE_NAME, ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
        $userTenants->addForeignKeyConstraint(Tenant::TABLE_NAME, ['tenant_id'], ['id'], ['onDelete' => 'CASCADE']);

        $schema->getTable(Client::TABLE_NAME)
            ->addUniqueIndex(['tenant_id', 'name']);

        $projects = $schema->getTable(Project::TABLE_NAME);
        $projects->modifyColumn('color', ['default' => null]);
        $projects->addUniqueIndex(['tenant_id', 'client_id', 'name']);

        $tags = $schema->getTable(Tag::TABLE_NAME);
        self::dropIndexOn($tags, 'tenant_id', 'slug');
        self::dropIndexOn($tags, 'slug');
        $tags->addUniqueIndex(['tenant_id', 'name']);

        $users = $schema->getTable(User::TABLE_NAME);
        $users->addColumn('first_name', Types::STRING, ['length' => 45, 'notnull' => false]);
        $users->addColumn('last_name', Types::STRING, ['length' => 45, 'notnull' => false]);
        $users->addColumn('mobile', Types::STRING, ['length' => 255, 'notnull' => false]);
        $users->addColumn('enabled', Types::BOOLEAN);
        $users->addColumn('verified', Types::BOOLEAN);
        $users->addColumn('last_login', Types::DATETIME_MUTABLE, ['notnull' => false]);
        $users->addColumn('google_id', Types::STRING, ['length' => 45, 'notnull' => false]);
        $users->addColumn('totp_secret', Types::STRING, ['length' => 64, 'notnull' => false]);
        $users->addColumn('auth_code', Types::STRING, ['length' => 45, 'notnull' => false]);
        $users->addColumn('email_auth_enabled', Types::BOOLEAN, ['notnull' => false]);
        $users->addColumn('trusted_version', Types::INTEGER, ['default' => 0]);
        $users->addColumn('backup_codes', Types::JSON, ['notnull' => false]);
        self::dropIndexOn($users, 'email');
        $users->addUniqueIndex(['email']);

        $messengerMessages = $schema->getTable('messenger_messages');
        self::dropIndexOn($messengerMessages, 'queue_name');
        self::dropIndexOn($messengerMessages, 'available_at');
        self::dropIndexOn($messengerMessages, 'delivered_at');
        $messengerMessages->addIndex(['queue_name', 'available_at', 'delivered_at', 'id']);
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $schema->dropTable(UserTenant::TABLE_NAME);
        $schema->dropTable(Tenant::TABLE_NAME);

        self::dropIndexOn($schema->getTable(Client::TABLE_NAME), 'tenant_id', 'name');

        $projects = $schema->getTable(Project::TABLE_NAME);
        self::dropIndexOn($projects, 'tenant_id', 'client_id', 'name');
        $projects->modifyColumn('color', ['default' => Project::DEFAULT_COLOR]);

        $tags = $schema->getTable(Tag::TABLE_NAME);
        self::dropIndexOn($tags, 'tenant_id', 'name');
        $tags->addUniqueIndex(['tenant_id', 'slug']);
        $tags->addUniqueIndex(['slug']);

        $users = $schema->getTable(User::TABLE_NAME);
        $users->dropColumn('first_name');
        $users->dropColumn('last_name');
        $users->dropColumn('mobile');
        $users->dropColumn('enabled');
        $users->dropColumn('verified');
        $users->dropColumn('last_login');
        $users->dropColumn('google_id');
        $users->dropColumn('totp_secret');
        $users->dropColumn('auth_code');
        $users->dropColumn('email_auth_enabled');
        $users->dropColumn('trusted_version');
        $users->dropColumn('backup_codes');
        self::dropIndexOn($users, 'email');
        // Restores the explicit name Version20240729173616 gave this index.
        $users->addUniqueIndex(['email'], 'UNIQ_IDENTIFIER_EMAIL');

        $messengerMessages = $schema->getTable('messenger_messages');
        self::dropIndexOn($messengerMessages, 'queue_name', 'available_at', 'delivered_at', 'id');
        $messengerMessages->addIndex(['queue_name']);
        $messengerMessages->addIndex(['available_at']);
        $messengerMessages->addIndex(['delivered_at']);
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
