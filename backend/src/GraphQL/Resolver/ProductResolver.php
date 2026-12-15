<?php

declare(strict_types=1);

namespace App\GraphQL\Resolver;

use App\Catalog\OfferRepository;
use App\Catalog\ProductRepository;

/**
 * Fields of "type Product" that need extra queries. They run ONLY when the client
 * asks for them: the store grid never requests "offers", so it never pays for them.
 */
final class ProductResolver
{
    public function __construct(
        private readonly OfferRepository $offers,
        private readonly ProductRepository $products,
    ) {
    }

    /**
     * @param array<string, mixed> $product
     *
     * @return list<array<string, mixed>>
     */
    public function offers(array $product): array
    {
        return array_map(
            static fn (array $offer) => $offer + ['product' => $product],
            $this->offers->forProduct((int) $product['id']),
        );
    }

    /**
     * @param array<string, mixed> $product
     *
     * @return list<array<string, mixed>>
     */
    public function otherVersions(array $product): array
    {
        return $this->products->familyVersions((string) $product['family'], (int) $product['id']);
    }
}
