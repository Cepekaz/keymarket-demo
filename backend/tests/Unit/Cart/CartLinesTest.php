<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cart;

use App\Cart\CartLines;
use App\Exception\UserError;
use PHPUnit\Framework\TestCase;

final class CartLinesTest extends TestCase
{
    public function testMergesDuplicateOffers(): void
    {
        $lines = CartLines::parse([
            ['offerId' => '12', 'quantity' => 1],
            ['offerId' => 40, 'quantity' => 2],
            ['offerId' => '12', 'quantity' => 3],
        ]);

        self::assertSame([12 => 4, 40 => 2], $lines);
    }

    public function testCapsQuantityPerOffer(): void
    {
        self::assertSame([7 => CartLines::MAX_QUANTITY], CartLines::parse([
            ['offerId' => 7, 'quantity' => 8],
            ['offerId' => 7, 'quantity' => 8],
        ]));
    }

    public function testRejectsEmptyCart(): void
    {
        $this->expectException(UserError::class);
        CartLines::parse([]);
    }

    public function testRejectsInvalidOfferId(): void
    {
        $this->expectException(UserError::class);
        CartLines::parse([['offerId' => 'abc', 'quantity' => 1]]);
    }

    public function testRejectsZeroQuantity(): void
    {
        $this->expectException(UserError::class);
        CartLines::parse([['offerId' => 3, 'quantity' => 0]]);
    }

    public function testRejectsTooManyDifferentOffers(): void
    {
        $this->expectException(UserError::class);
        CartLines::parse(array_map(
            static fn (int $id): array => ['offerId' => $id, 'quantity' => 1],
            range(1, CartLines::MAX_LINES + 1),
        ));
    }
}
