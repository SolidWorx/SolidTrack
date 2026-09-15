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

use App\Entity\Tag;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;
use Symfony\Bridge\Doctrine\Types\UlidType;

final class Version20260915104137 extends AbstractMigration
{
    private const string TENANT_COLUMN = 'tenant_id';

    private const array TENANT_TABLES = [
        'clients',
        'projects',
        'tags',
        'time_entries',
    ];

    #[Override]
    public function getDescription(): string
    {
        return 'Add tenant_id to the tenant-aware tables, scope the tags slug uniqueness per tenant, and widen users.totp_secret';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        foreach (self::TENANT_TABLES as $tableName) {
            $table = $schema->getTable($tableName);
            $table->addColumn(self::TENANT_COLUMN, UlidType::NAME, ['notnull' => false]);
            $table->addIndex([self::TENANT_COLUMN]);
        }

        $tags = $schema->getTable(Tag::TABLE_NAME);
        $tags->addUniqueIndex([self::TENANT_COLUMN, 'slug']);
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $tags = $schema->getTable(Tag::TABLE_NAME);
        $tags->addUniqueIndex(['slug']);

        foreach (self::TENANT_TABLES as $tableName) {
            $table = $schema->getTable($tableName);
            $table->dropColumn(self::TENANT_COLUMN);
        }
    }
}
