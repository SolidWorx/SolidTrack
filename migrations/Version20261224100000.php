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

use App\Entity\WorkspaceSettings;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;

/**
 * Adds the four workspace toggles that tune the role matrix. Every workspace that already exists
 * gets the defaults.
 */
final class Version20261224100000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add the workspace permission toggles';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $settings = $schema->getTable(WorkspaceSettings::TABLE_NAME);
        $settings->addColumn('members_see_own_amounts', Types::BOOLEAN, ['default' => false]);
        $settings->addColumn('managers_see_rates', Types::BOOLEAN, ['default' => true]);
        $settings->addColumn('members_create_tags', Types::BOOLEAN, ['default' => true]);
        $settings->addColumn('managers_hand_off', Types::BOOLEAN, ['default' => false]);
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $settings = $schema->getTable(WorkspaceSettings::TABLE_NAME);
        $settings->dropColumn('members_see_own_amounts');
        $settings->dropColumn('managers_see_rates');
        $settings->dropColumn('members_create_tags');
        $settings->dropColumn('managers_hand_off');
    }
}
