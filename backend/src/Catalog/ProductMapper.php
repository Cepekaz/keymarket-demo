<?php

declare(strict_types=1);

namespace App\Catalog;

use App\Shared\Money;

/**
 * Converts database rows into arrays shaped exactly like the GraphQL types.
 * (GraphQL then picks the fields the client asked for from these arrays.)
 */
final class ProductMapper
{
    /**
     * @param array<string, mixed> $row row selected with ProductRepository::SELECT
     *
     * @return array<string, mixed> GraphQL "Product"
     */
    public static function product(array $row): array
    {
        $minPrice = $row['min_price_cents'] !== null ? (int) $row['min_price_cents'] : null;

        return [
            'id' => (string) $row['id'],
            'slug' => $row['slug'],
            'name' => $row['name'],
            'title' => $row['title'],
            'family' => $row['family'],
            'type' => strtoupper((string) $row['type']),
            'platform' => [
                'code' => $row['platform'],
                'name' => $row['platform_name'],
                'device' => $row['platform_device'],
                'activation' => $row['platform_activation'],
            ],
            'region' => [
                'code' => $row['region'],
                'name' => $row['region_name'],
                'description' => $row['region_description'],
            ],
            'coverUrl' => $row['cover_url'],
            'heroUrl' => $row['hero_url'],
            'screenshots' => self::jsonList($row['screenshots']),
            'description' => $row['description'],
            'developer' => $row['developer'],
            'publisher' => $row['publisher'],
            'releaseDate' => $row['release_date'],
            'genres' => self::jsonList($row['genres']),
            'metacritic' => $row['metacritic'] !== null ? (int) $row['metacritic'] : null,
            'retailPrice' => Money::of((int) $row['retail_price_cents']),
            'lowestPrice' => $minPrice !== null ? Money::of($minPrice) : null,
            'discountPercent' => (int) $row['discount_percent'],
            'offerCount' => (int) $row['offer_count'],
            'inStock' => $minPrice !== null,
        ];
    }

    /**
     * @param array<string, mixed> $row row selected with OfferRepository::SELECT
     *
     * @return array<string, mixed> GraphQL "Offer"
     */
    public static function offer(array $row): array
    {
        $price = (int) $row['price_cents'];
        $retail = (int) $row['retail_price_cents'];

        return [
            'id' => (string) $row['id'],
            'productId' => (int) $row['product_id'],
            'seller' => [
                'id' => (string) $row['seller_id'],
                'name' => $row['seller_name'],
                'rating' => (float) $row['seller_rating'],
                'reviewsCount' => (int) $row['seller_reviews_count'],
                'verified' => in_array($row['seller_verified'], [true, 1, '1', 't', 'true'], true),
            ],
            'price' => Money::of($price, (string) $row['currency']),
            'stock' => (int) $row['stock'],
            'discountPercent' => $price < $retail ? (int) round(100 * ($retail - $price) / $retail) : 0,
        ];
    }

    /**
     * Postgres arrays are selected with to_json(), so they arrive as JSON text.
     *
     * @return list<string>
     */
    private static function jsonList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }
}
