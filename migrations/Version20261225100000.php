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

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;

/**
 * The platform lets a workspace store a week start of its own.
 */
final class Version20261225100000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add the workspace week start column';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $schema->getTable('platform_tenant')
            ->addColumn('week_start', Types::STRING, ['length' => 16, 'notnull' => false]);
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $schema->getTable('platform_tenant')->dropColumn('week_start');
    }
}
