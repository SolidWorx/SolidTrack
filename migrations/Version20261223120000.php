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

use App\Domain\Rate\DefaultCurrency;
use App\Entity\Client;
use App\Entity\Project;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function count;
use function is_int;
use function is_numeric;
use function is_string;
use function json_encode;

/**
 * Adds projects.rate_minor, the hourly rate in minor units of the project's currency, and fills it
 * from the old hourly_rate column (dropped by the next migration).
 *
 * The currency is the project's client's, or the app default when the client has none. The old rate is
 * read as the exact decimal it was written as (0.1 + 0.2 is 0.30000000000000004, so 0.30) and rounded
 * half-even to the digits of that currency: 85.555 USD becomes 8556, 85.545 becomes 8554, 1234.5 JPY
 * becomes 1234. It is filled in PHP batches, which is portable across database vendors.
 *
 * Down puts the rates back in hourly_rate, as the major-unit decimal of each rate.
 */
final class Version20261223120000 extends AbstractMigration
{
    private const int BATCH_SIZE = 500;

    #[Override]
    public function getDescription(): string
    {
        return 'Add projects.rate_minor and convert the hourly rate into minor units of the client currency';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $table = $schema->getTable(Project::TABLE_NAME);
        if (!$table->hasColumn('rate_minor')) {
            $table
                ->addColumn('rate_minor', Types::BIGINT, ['notnull' => false]);
        }
    }

    #[Override]
    public function postUp(Schema $schema): void
    {
        $this->convertBatches(
            'hourly_rate',
            'rate_minor',
            function (mixed $stored, ?string $currency): int {
                $major = is_string($stored) ? $stored : json_encode((float) (is_numeric($stored) ? $stored + 0 : 0));

                return Money::of((string) $major, DefaultCurrency::resolve($currency), Money::DEFAULT_ROUNDING)->getAmountMinor();
            },
        );
    }

    #[Override]
    public function preDown(Schema $schema): void
    {
        $this->convertBatches(
            'rate_minor',
            'hourly_rate',
            static fn (mixed $stored, ?string $currency): float => (float) Money::ofMinor(is_int($stored) ? $stored : (string) $stored, DefaultCurrency::resolve($currency))->getAmount(),
        );
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $schema->getTable(Project::TABLE_NAME)
            ->dropColumn('rate_minor');
    }

    /**
     * Copies every project's value from one rate column to the other until none is left to convert.
     *
     * @param callable(mixed, ?string): (int|float) $convert
     */
    private function convertBatches(string $from, string $to, callable $convert): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $idType = Type::getType(UlidType::NAME);
        $toType = $to === 'rate_minor' ? Types::BIGINT : Types::FLOAT;

        do {
            $rows = $this->connection->createQueryBuilder()
                ->select('p.id', 'p.' . $from . ' AS `stored`', 'c.currency')
                ->from(Project::TABLE_NAME, 'p')
                ->leftJoin('p', Client::TABLE_NAME, 'c', 'c.id = p.client_id')
                ->where('p.' . $from . ' IS NOT NULL')
                ->andWhere('p.' . $to . ' IS NULL')
                ->setMaxResults(self::BATCH_SIZE)
                ->executeQuery()
                ->fetchAllAssociative();

            $stored = 0;
            foreach ($rows as $row) {
                $currency = is_string($row['currency']) ? $row['currency'] : null;
                $stored += (int) $this->connection->update(
                    Project::TABLE_NAME,
                    [$to => $convert($row['stored'], $currency)],
                    ['id' => $this->id($idType, $platform, $row['id'])],
                    [$toType, UlidType::NAME],
                );
            }
            // Stop if a full batch stored nothing, so a row that cannot be updated cannot loop forever.
        } while ($stored > 0 && count($rows) === self::BATCH_SIZE);
    }

    private function id(Type $idType, AbstractPlatform $platform, mixed $id): mixed
    {
        return $idType->convertToPHPValue($id, $platform);
    }
}
