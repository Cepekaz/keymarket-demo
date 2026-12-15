<?php

declare(strict_types=1);

namespace App\Shared;

final class Sql
{
    /** PostgreSQL booleans can arrive as true/false or 't'/'f' depending on the driver. */
    public static function bool(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 't', 'true'], true);
    }

    public static function isUuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value);
    }
}
