<?php

declare(strict_types=1);

namespace App\Homepage\Provider;

use App\Catalog\ProductRepository;
use App\Homepage\HomepageBlockProvider;

/**
 * "Best sellers". Data source: sales counters (products.sold_count), which grow
 * with every paid order, so the rail reacts to real purchases.
 */
final class BestSellersProvider implements HomepageBlockProvider
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    public static function type(): string
    {
        return 'best_sellers';
    }

    public function provide(array $block): ?array
    {
        return ProductRail::build($block, $this->products->bestSellers(ProductRail::limit($block)));
    }
}
