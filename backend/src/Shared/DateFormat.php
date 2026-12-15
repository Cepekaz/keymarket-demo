<?php

declare(strict_types=1);

namespace App\Shared;

/**
 * Converts PostgreSQL timestamps ("2026-12-14 10:11:12.123+00") into ISO-8601
 * strings ("2026-12-14T10:11:12+00:00") that JavaScript's Date understands.
 */
final class DateFormat
{
    public static function iso(?string $databaseValue): ?string
    {
        if ($databaseValue === null || $databaseValue === '') {
            return null;
        }

        return new \DateTimeImmutable($databaseValue)->format(\DATE_ATOM);
    }
}
