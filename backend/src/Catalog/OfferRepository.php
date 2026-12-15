<?php

declare(strict_types=1);

namespace App\Catalog;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Seller offers with their live stock (from the "offer_stock" view).
 */
final class OfferRepository
{
    private const SELECT = <<<'SQL'
        o.id, o.product_id, o.price_cents, o.currency, p.retail_price_cents,
        s.id AS seller_id, s.name AS seller_name, s.rating AS seller_rating,
        s.reviews_count AS seller_reviews_count, s.verified AS seller_verified,
        st.stock
        SQL;

    private const FROM = 'offers o JOIN sellers s ON s.id = o.seller_id JOIN offer_stock st ON st.offer_id = o.id JOIN products p ON p.id = o.product_id';

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Offers for the product page: offers with keys first, cheapest first.
     *
     * @return list<array<string, mixed>>
     */
    public function forProduct(int $productId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT '.self::SELECT.' FROM '.self::FROM
            .' WHERE o.product_id = :id ORDER BY (st.stock > 0) DESC, o.price_cents, s.rating DESC',
            ['id' => $productId],
        );

        return array_map(ProductMapper::offer(...), $rows);
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>> offers keyed by offer id
     */
    public function byIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->fetchAllAssociative(
            'SELECT '.self::SELECT.' FROM '.self::FROM.' WHERE o.id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $offers = [];
        foreach ($rows as $row) {
            $offers[(int) $row['id']] = ProductMapper::offer($row);
        }

        return $offers;
    }
}
