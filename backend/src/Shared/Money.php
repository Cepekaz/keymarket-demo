<?php

declare(strict_types=1);

namespace App\Shared;

/**
 * Money is always handled as an integer number of cents.
 * Floats are never used for prices: 0.1 + 0.2 !== 0.3 in floating point.
 */
final class Money
{
    public const CURRENCY = 'EUR';

    /**
     * @return array{cents: int, currency: string} shape of the GraphQL "Money" type
     */
    public static function of(int $cents, string $currency = self::CURRENCY): array
    {
        return ['cents' => $cents, 'currency' => $currency];
    }
}
