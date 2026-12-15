<?php

declare(strict_types=1);

namespace App\Homepage\Provider;

use App\Catalog\ProductRepository;
use App\Homepage\HomepageBlockProvider;

/**
 * "Top deals". Data source: live seller prices compared with the official retail
 * price, so the biggest discounts right now are shown first.
 */
final class DealsProvider implements HomepageBlockProvider
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    public static function type(): string
    {
        return 'deals';
    }

    public function provide(array $block): ?array
    {
        return ProductRail::build($block, $this->products->biggestDiscounts(ProductRail::limit($block)));
    }
}
