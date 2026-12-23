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

use App\Entity\TimeEntry;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Override;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function count;
use function is_string;

/**
 * Stores each time entry's duration in whole seconds and renames the time-entry columns and values.
 *
 * - date_start / date_end become started_at / ended_at, and entry_type becomes source.
 * - Status "tracking" becomes "running"; the source "tracking" becomes "timer".
 * - duration_seconds is new and is filled in PHP batches (portable across database vendors).
 *   Timestamps are stored in UTC, so the difference is taken in UTC.
 * - description grows from 255 to 500 characters.
 *
 * Down restores the old columns and values. The sources that did not exist before (grid, import, api,
 * calendar) fold back into "manual", and the persisted duration is dropped. The description column stays
 * at 500 characters, since narrowing it could cut off text that was saved in the meantime.
 */
final class Version20261223100000 extends AbstractMigration
{
    private const int BATCH_SIZE = 500;

    #[Override]
    public function getDescription(): string
    {
        return 'Persist time entry duration in seconds and rename date_start/date_end/entry_type to started_at/ended_at/source';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $entries = $schema->getTable(TimeEntry::TABLE_NAME);
        $entries->renameColumn('date_start', 'started_at');
        $entries->renameColumn('date_end', 'ended_at');
        $entries->renameColumn('entry_type', 'source');
        $entries->modifyColumn('description', ['length' => 500]);
        $entries->addColumn('duration_seconds', Types::INTEGER, ['notnull' => false]);
    }

    #[Override]
    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . TimeEntry::TABLE_NAME . ' SET status = ? WHERE status = ?',
            ['running', 'tracking'],
        );
        $this->connection->executeStatement(
            'UPDATE ' . TimeEntry::TABLE_NAME . ' SET source = ? WHERE source = ?',
            ['timer', 'tracking'],
        );

        $this->backfillDurations();
    }

    #[Override]
    public function preDown(Schema $schema): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . TimeEntry::TABLE_NAME . ' SET status = ? WHERE status = ?',
            ['tracking', 'running'],
        );
        $this->connection->executeStatement(
            'UPDATE ' . TimeEntry::TABLE_NAME . ' SET source = ? WHERE source = ?',
            ['tracking', 'timer'],
        );
        $this->connection->executeStatement(
            'UPDATE ' . TimeEntry::TABLE_NAME . ' SET source = ? WHERE source NOT IN (?, ?)',
            ['manual', 'manual', 'tracking'],
        );
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $entries = $schema->getTable(TimeEntry::TABLE_NAME);
        $entries->dropColumn('duration_seconds');
        $entries->renameColumn('started_at', 'date_start');
        $entries->renameColumn('ended_at', 'date_end');
        $entries->renameColumn('source', 'entry_type');
    }

    private function backfillDurations(): void
    {
        $utc = new DateTimeZone('UTC');
        $platform = $this->connection->getDatabasePlatform();
        $idType = Type::getType(UlidType::NAME);

        do {
            $rows = $this->connection->createQueryBuilder()
                ->select('id', 'started_at', 'ended_at')
                ->from(TimeEntry::TABLE_NAME)
                ->where('ended_at IS NOT NULL')
                ->andWhere('duration_seconds IS NULL')
                ->setMaxResults(self::BATCH_SIZE)
                ->executeQuery()
                ->fetchAllAssociative();

            $stored = 0;
            foreach ($rows as $row) {
                $stored += $this->storeDuration($idType, $platform, $row, $utc);
            }
            // Stop if a full batch stored nothing, so a row that cannot be updated cannot loop forever.
        } while ($stored > 0 && count($rows) === self::BATCH_SIZE);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function storeDuration(Type $idType, AbstractPlatform $platform, array $row, DateTimeZone $utc): int
    {
        $started = $row['started_at'];
        $ended = $row['ended_at'];
        if (! is_string($started) || ! is_string($ended)) {
            return 0;
        }

        $seconds = (new DateTimeImmutable($ended, $utc))->getTimestamp() - (new DateTimeImmutable($started, $utc))->getTimestamp();

        return (int) $this->connection->executeStatement(
            'UPDATE ' . TimeEntry::TABLE_NAME . ' SET duration_seconds = ? WHERE id = ?',
            [$seconds, $idType->convertToPHPValue($row['id'], $platform)],
            [Types::INTEGER, UlidType::NAME],
        );
    }
}
