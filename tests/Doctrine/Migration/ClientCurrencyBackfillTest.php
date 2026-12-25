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

namespace App\Tests\Doctrine\Migration;

use App\Doctrine\Migration\ClientCurrencyBackfill;
use App\Entity\Client;
use App\Entity\WorkspaceSettings;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClientCurrencyBackfill::class)]
final class ClientCurrencyBackfillTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement(sprintf('CREATE TABLE %s (id INTEGER PRIMARY KEY, tenant_id INTEGER NOT NULL, currency VARCHAR(3) DEFAULT NULL, name VARCHAR(20))', Client::TABLE_NAME));
        $this->connection->executeStatement(sprintf('CREATE TABLE %s (id INTEGER PRIMARY KEY, tenant_id INTEGER NOT NULL, currency CHAR(3) NOT NULL)', WorkspaceSettings::TABLE_NAME));
    }

    public function testAClientWithoutACurrencyTakesItsWorkspacesCurrency(): void
    {
        $this->connection->insert(WorkspaceSettings::TABLE_NAME, ['id' => 1, 'tenant_id' => 1, 'currency' => 'ZAR']);
        $this->connection->insert(WorkspaceSettings::TABLE_NAME, ['id' => 2, 'tenant_id' => 2, 'currency' => 'EUR']);
        $this->insertClient(1, 1, null);
        $this->insertClient(2, 1, '');
        $this->insertClient(3, 2, null);

        self::assertSame(3, ClientCurrencyBackfill::run($this->connection));

        self::assertSame(['ZAR', 'ZAR', 'EUR'], $this->currencies());
    }

    public function testAClientThatHasACurrencyKeepsIt(): void
    {
        $this->connection->insert(WorkspaceSettings::TABLE_NAME, ['id' => 1, 'tenant_id' => 1, 'currency' => 'ZAR']);
        $this->insertClient(1, 1, 'GBP');

        self::assertSame(0, ClientCurrencyBackfill::run($this->connection));

        self::assertSame(['GBP'], $this->currencies());
    }

    public function testAWorkspaceWithoutSettingsGetsTheDefaultCurrency(): void
    {
        $this->insertClient(1, 9, null);

        ClientCurrencyBackfill::run($this->connection);

        self::assertSame(['USD'], $this->currencies());
    }

    private function insertClient(int $id, int $tenant, ?string $currency): void
    {
        $this->connection->insert(Client::TABLE_NAME, ['id' => $id, 'tenant_id' => $tenant, 'currency' => $currency, 'name' => 'c' . $id]);
    }

    /**
     * @return list<string>
     */
    private function currencies(): array
    {
        return array_map(static fn (mixed $currency): string => is_string($currency) ? $currency : '', $this->connection->fetchFirstColumn(sprintf('SELECT currency FROM %s ORDER BY id', Client::TABLE_NAME)));
    }
}
