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
use Doctrine\Migrations\AbstractMigration;
use Override;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;

final class Version20261222120000 extends AbstractMigration
{
    private const string TENANT_COLUMN = 'tenant_id';

    private const array TENANT_TABLES = [
        Client::TABLE_NAME,
        Project::TABLE_NAME,
        Tag::TABLE_NAME,
        TimeEntry::TABLE_NAME,
    ];

    #[Override]
    public function getDescription(): string
    {
        return 'Add the tenant foreign key (cascade on delete) to the tenant-aware tables';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        foreach (self::TENANT_TABLES as $tableName) {
            $schema->getTable($tableName)
                ->addForeignKeyConstraint(Tenant::TABLE_NAME, [self::TENANT_COLUMN], ['id'], ['onDelete' => 'CASCADE']);
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        foreach (self::TENANT_TABLES as $tableName) {
            $table = $schema->getTable($tableName);

            foreach ($table->getForeignKeys() as $foreignKey) {
                if ($foreignKey->getForeignTableName() === Tenant::TABLE_NAME) {
                    $table->removeForeignKey($foreignKey->getObjectName()->toString());
                }
            }
        }
    }
}
