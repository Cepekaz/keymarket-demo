<?php

declare(strict_types=1);

namespace App\Homepage\Provider;

/**
 * Shared shape of every horizontal product list ("rail") on the homepage.
 */
final class ProductRail
{
    public const DEFAULT_LIMIT = 12;

    /**
     * @param array{id: int, title: ?string, config: array<string, mixed>} $block
     * @param list<array<string, mixed>>                                   $products
     *
     * @return array<string, mixed>|null GraphQL "ProductRailBlock", or null when empty
     */
    public static function build(array $block, array $products): ?array
    {
        if ($products === []) {
            return null;
        }

        return [
            '__typename' => 'ProductRailBlock',
            'id' => 'block-'.$block['id'],
            'title' => $block['title'] ?? '',
            'subtitle' => $block['config']['subtitle'] ?? null,
            'viewAllUrl' => $block['config']['viewAllUrl'] ?? null,
            'products' => $products,
        ];
    }

    /** @param array{config: array<string, mixed>} $block */
    public static function limit(array $block): int
    {
        return max(1, min(24, (int) ($block['config']['limit'] ?? self::DEFAULT_LIMIT)));
    }
}
