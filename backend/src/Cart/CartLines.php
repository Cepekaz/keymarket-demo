<?php

declare(strict_types=1);

namespace App\Cart;

use App\Exception\UserError;

/**
 * Validates the cart items sent by the browser and merges duplicates.
 * The browser only sends (offerId, quantity); prices always come from the database.
 */
final class CartLines
{
    public const MAX_LINES = 20;
    public const MAX_QUANTITY = 10;

    /**
     * @param list<array{offerId: string|int, quantity: int}> $items
     *
     * @return array<int, int> quantity per offer id, e.g. [12 => 2, 40 => 1]
     */
    public static function parse(array $items): array
    {
        if ($items === []) {
            throw new UserError('Your cart is empty.');
        }

        $quantities = [];
        foreach ($items as $item) {
            $offerId = filter_var($item['offerId'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($offerId === false) {
                throw new UserError('Invalid offer in cart.');
            }
            $quantity = (int) $item['quantity'];
            if ($quantity < 1) {
                throw new UserError('Quantity must be at least 1.');
            }
            $quantities[$offerId] = min(self::MAX_QUANTITY, ($quantities[$offerId] ?? 0) + $quantity);
        }

        if (count($quantities) > self::MAX_LINES) {
            throw new UserError(sprintf('A cart can hold at most %d different offers.', self::MAX_LINES));
        }

        return $quantities;
    }
}
