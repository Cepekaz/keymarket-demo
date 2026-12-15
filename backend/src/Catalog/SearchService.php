<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * The two ways to look for products:
 *  - browse():  the full store page (filters, sorting, facets, pagination)
 *  - suggest(): instant results while typing in the header search box
 *
 * Both use the same typo-tolerant matching in ProductRepository.
 */
final class SearchService
{
    public const MAX_PAGE_SIZE = 60;
    private const MAX_SUGGESTIONS = 10;

    public function __construct(private readonly ProductRepository $products)
    {
    }

    /**
     * @return array<string, mixed> GraphQL "ProductPage"
     */
    public function browse(ProductFilter $filter, ?string $sort, int $page, int $pageSize): array
    {
        $page = max(1, min($page, 1000));
        $pageSize = max(1, min($pageSize, self::MAX_PAGE_SIZE));
        $sort ??= $filter->query !== '' ? 'RELEVANCE' : 'POPULAR';

        $result = $this->products->search($filter, $sort, $page, $pageSize);

        return [
            'items' => $result['items'],
            'total' => $result['total'],
            'page' => $page,
            'pageSize' => $pageSize,
            'totalPages' => (int) ceil($result['total'] / $pageSize),
            'facets' => $this->products->facets($filter),
            'didYouMean' => $this->didYouMean($filter->query, $result),
        ];
    }

    /**
     * @return array{products: list<array<string, mixed>>, total: int, didYouMean: ?string}
     */
    public function suggest(string $query, int $limit): array
    {
        $filter = new ProductFilter(query: TextNormalizer::normalize(mb_substr($query, 0, 100)));
        if (strlen($filter->query) < 2) {
            return ['products' => [], 'total' => 0, 'didYouMean' => null];
        }

        $limit = max(1, min($limit, self::MAX_SUGGESTIONS));
        $result = $this->products->search($filter, 'RELEVANCE', 1, $limit);

        return [
            'products' => $result['items'],
            'total' => $result['total'],
            'didYouMean' => $this->didYouMean($filter->query, $result),
        ];
    }

    /**
     * "Did you mean ...?":
     *  - nothing matched at all -> the closest product name, if any is close enough
     *    (ProductRepository::closestName());
     *  - only typo matches (no name contains the text) -> the name we actually matched.
     *
     * @param array{total: int, bestRank: ?int, bestName: ?string} $result
     */
    private function didYouMean(string $query, array $result): ?string
    {
        if ($query === '') {
            return null;
        }
        if ($result['total'] === 0) {
            return $this->products->closestName($query);
        }

        return $result['bestRank'] === 2 ? $result['bestName'] : null;
    }
}
