<?php

declare(strict_types=1);

namespace App\GraphQL\Resolver;

use App\Catalog\ProductRepository;

final class OfferResolver
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    /**
     * Offer.product: usually already attached by the parent (cart, product page);
     * loaded from the database only as a fallback.
     *
     * @param array<string, mixed> $offer
     *
     * @return array<string, mixed>
     */
    public function product(array $offer): array
    {
        return $offer['product']
            ?? $this->products->findById((int) $offer['productId'])
            ?? throw new \LogicException('Offer without product.');
    }
}
