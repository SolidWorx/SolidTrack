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

namespace App\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\AbstractSQLiteDriver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Override;
use SensitiveParameter;

/**
 * Turns on foreign key enforcement, but only for SQLite connections.
 *
 * DBAL's own middleware of this kind sends the SQLite pragma to every platform, which fails on
 * PostgreSQL and MySQL.
 */
final class EnableSqliteForeignKeys implements Middleware
{
    #[Override]
    public function wrap(Driver $driver): Driver
    {
        if (! $driver instanceof AbstractSQLiteDriver) {
            return $driver;
        }

        return new class($driver) extends AbstractDriverMiddleware {
            #[Override]
            public function connect(#[SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                $connection->exec('PRAGMA foreign_keys=ON');

                return $connection;
            }
        };
    }
}
