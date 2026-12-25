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

namespace App\Domain\Archive;

use RuntimeException;

/**
 * Thrown when an archive, restore or delete is not allowed for the item in its current state.
 */
final class ArchiveException extends RuntimeException
{
    public static function inUse(string $kind, ItemUsage $usage): self
    {
        return new self(sprintf('The %s has %d time entries and cannot be deleted. Archive it instead.', $kind, $usage->entries));
    }

    public static function locked(string $kind): self
    {
        return new self(sprintf('The %s has time entries that are locked or invoiced and cannot be deleted.', $kind));
    }

    public static function clientDeleted(string $client): self
    {
        return new self(sprintf('Restore the client %s from the trash before restoring its projects.', $client));
    }

    public static function projectDeleted(string $project): self
    {
        return new self(sprintf('Restore the project %s from the trash before restoring its tasks.', $project));
    }

    public static function clientArchived(string $client): self
    {
        return new self(sprintf('Restore the client %s before restoring its projects.', $client));
    }

    /**
     * @param list<string> $names
     */
    public static function archivedItems(array $names): self
    {
        return new self(sprintf('Time cannot be tracked on archived items: %s.', implode(', ', $names)));
    }
}
