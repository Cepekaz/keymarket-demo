<?php

declare(strict_types=1);

namespace App\Homepage\Provider;

use App\Catalog\ProductRepository;
use App\Homepage\HomepageBlockProvider;

/**
 * "New releases". Data source: catalog release dates.
 */
final class NewReleasesProvider implements HomepageBlockProvider
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    public static function type(): string
    {
        return 'new_releases';
    }

    public function provide(array $block): ?array
    {
        return ProductRail::build($block, $this->products->newReleases(ProductRail::limit($block)));
    }
}
