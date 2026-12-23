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

use App\Entity\Project;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;

/**
 * Drops projects.hourly_rate now that every rate lives in projects.rate_minor.
 *
 * Down adds the column back empty; the previous migration's down fills it from rate_minor.
 */
final class Version20261223120100 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Drop projects.hourly_rate';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $schema->getTable(Project::TABLE_NAME)
            ->dropColumn('hourly_rate');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $schema->getTable(Project::TABLE_NAME)
            ->addColumn('hourly_rate', Types::FLOAT, ['notnull' => false]);
    }
}
