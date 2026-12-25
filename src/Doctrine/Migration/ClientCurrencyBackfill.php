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

namespace App\Doctrine\Migration;

use App\Domain\Rate\DefaultCurrency;
use App\Entity\Client;
use App\Entity\WorkspaceSettings;
use Doctrine\DBAL\Connection;
use function sprintf;

/**
 * Gives every client that has no currency the one of its workspace, or the app default when the
 * workspace has no settings. Runs before the currency column is made required.
 *
 * @see \App\Tests\Doctrine\Migration\ClientCurrencyBackfillTest
 */
final readonly class ClientCurrencyBackfill
{
    /**
     * @return int the number of clients that were updated
     */
    public static function run(Connection $connection): int
    {
        return (int) $connection->executeStatement(
            sprintf(
                'UPDATE %1$s SET currency = COALESCE((SELECT s.currency FROM %2$s s WHERE s.tenant_id = %1$s.tenant_id), :fallback) WHERE currency IS NULL OR currency = \'\'',
                Client::TABLE_NAME,
                WorkspaceSettings::TABLE_NAME,
            ),
            ['fallback' => DefaultCurrency::CODE],
        );
    }
}
