<?php

declare(strict_types=1);

namespace App\Homepage\Provider;

use App\Catalog\ProductRepository;
use App\Homepage\HomepageBlockProvider;

/**
 * Most popular products of one type, e.g. gift cards or subscriptions.
 * Which type is configured in the block row: {"productType": "gift_card"}.
 */
final class ProductTypeRailProvider implements HomepageBlockProvider
{
    private const ALLOWED_TYPES = ['game', 'dlc', 'gift_card', 'subscription'];

    public function __construct(private readonly ProductRepository $products)
    {
    }

    public static function type(): string
    {
        return 'product_type_rail';
    }

    public function provide(array $block): ?array
    {
        $type = (string) ($block['config']['productType'] ?? '');
        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            throw new \InvalidArgumentException(sprintf('Block %d has an invalid productType "%s".', $block['id'], $type));
        }

        return ProductRail::build($block, $this->products->popularOfType($type, ProductRail::limit($block)));
    }
}
