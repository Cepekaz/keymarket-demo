<?php

declare(strict_types=1);

namespace App\Cart;

use App\Catalog\OfferRepository;
use App\Catalog\ProductRepository;
use App\Shared\Money;

/**
 * The cart itself lives in the browser (localStorage), so visitors can fill it
 * without an account. This service re-prices it on every view: current price,
 * current stock and a "problem" per line, so the UI never shows a stale price.
 */
final class CartService
{
    public function __construct(
        private readonly OfferRepository $offers,
        private readonly ProductRepository $products,
    ) {
    }

    /**
     * @param list<array{offerId: string|int, quantity: int}> $items
     *
     * @return array<string, mixed> GraphQL "Cart"
     */
    public function price(array $items): array
    {
        if ($items === []) {
            return ['lines' => [], 'total' => Money::of(0), 'itemCount' => 0, 'hasProblems' => false];
        }

        $quantities = CartLines::parse($items);
        $offers = $this->offers->byIds(array_keys($quantities));

        // Attach product data to each offer with one query for all products (no N+1 queries).
        $productIds = array_values(array_unique(array_map(static fn (array $o) => $o['productId'], $offers)));
        $products = $this->products->findByIds($productIds);

        $lines = [];
        $total = 0;
        $itemCount = 0;
        $hasProblems = false;

        foreach ($quantities as $offerId => $quantity) {
            $offer = $offers[$offerId] ?? null;
            if ($offer === null) {
                $lines[] = ['offerId' => (string) $offerId, 'offer' => null, 'quantity' => $quantity, 'available' => 0, 'lineTotal' => Money::of(0), 'problem' => 'NOT_FOUND'];
                $hasProblems = true;
                continue;
            }

            $offer['product'] = $products[$offer['productId']] ?? null;
            $problem = match (true) {
                $offer['stock'] === 0 => 'OUT_OF_STOCK',
                $offer['stock'] < $quantity => 'INSUFFICIENT_STOCK',
                default => null,
            };

            $lineTotal = $offer['price']['cents'] * $quantity;
            if ($problem === null) {
                $total += $lineTotal;
                $itemCount += $quantity;
            } else {
                $hasProblems = true;
            }

            $lines[] = [
                'offerId' => (string) $offerId,
                'offer' => $offer,
                'quantity' => $quantity,
                'available' => $offer['stock'],
                'lineTotal' => Money::of($lineTotal),
                'problem' => $problem,
            ];
        }

        return ['lines' => $lines, 'total' => Money::of($total), 'itemCount' => $itemCount, 'hasProblems' => $hasProblems];
    }
}
