<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * Store and search: filters, sorting, facets, pagination, typo tolerance, product page.
 */
final class CatalogTest extends ApiTestCase
{
    private const STORE = <<<'GRAPHQL'
        query Store($filter: ProductFilter, $sort: ProductSort, $page: Int, $pageSize: Int) {
          products(filter: $filter, sort: $sort, page: $page, pageSize: $pageSize) {
            total page pageSize totalPages didYouMean
            items { id name slug type inStock platform { code } lowestPrice { cents } }
            facets {
              platforms { value count }
              types { value count }
              priceRange { min max }
            }
          }
        }
        GRAPHQL;

    /**
     * @param array<string, mixed> $filter
     *
     * @return array<string, mixed> the "products" field
     */
    private function store(array $filter = [], ?string $sort = null, int $page = 1, int $pageSize = 24): array
    {
        return $this->query(self::STORE, ['filter' => $filter, 'sort' => $sort, 'page' => $page, 'pageSize' => $pageSize])['products'];
    }

    /** @return list<string> */
    private static function names(array $products): array
    {
        return array_column($products['items'], 'name');
    }

    public function testExactSearchFindsTheGameFirst(): void
    {
        $result = $this->store(['query' => 'elden ring'], pageSize: 10);

        self::assertGreaterThan(0, $result['total']);
        self::assertStringStartsWith('ELDEN RING', $result['items'][0]['name']);
        foreach (self::names($result) as $name) {
            self::assertStringContainsStringIgnoringCase('elden ring', $name);
        }
        self::assertNull($result['didYouMean'], 'An exact match needs no "did you mean"');
    }

    public function testSearchToleratesTypos(): void
    {
        $result = $this->store(['query' => 'cyberpnk']);

        self::assertGreaterThan(0, $result['total']);
        self::assertStringStartsWith('Cyberpunk 2077', $result['items'][0]['name']);
        self::assertStringStartsWith('Cyberpunk 2077', (string) $result['didYouMean']);

        $result = $this->store(['query' => 'wticher 3']);
        self::assertSame('The Witcher 3: Wild Hunt', $result['items'][0]['name'] ?? null);
    }

    public function testSwappedLettersStillFindTheGame(): void
    {
        // "wticher" -> "witcher": one swap (plain edit distance would count 2 changed letters).
        $result = $this->store(['query' => 'wticher']);
        self::assertSame('The Witcher 3: Wild Hunt', $result['items'][0]['name'] ?? null);
        self::assertSame('The Witcher 3: Wild Hunt', $result['didYouMean']);

        // Short words too ("rsut"), and only the right game: "froza" must not find Frostpunk.
        $typos = ['skyirm' => 'Skyrim', 'horzion' => 'Horizon', 'froza' => 'Forza', 'hdaes' => 'Hades', 'rsut' => 'Rust'];
        foreach ($typos as $typo => $game) {
            $result = $this->store(['query' => $typo]);
            self::assertGreaterThan(0, $result['total'], $typo);
            foreach (self::names($result) as $name) {
                self::assertStringContainsString($game, $name, "'{$typo}' found {$name}");
            }
        }
    }

    public function testRealWordsDoNotFindLookAlikes(): void
    {
        // "elden" and "elder" are both catalog words, so neither is a typo of the other.
        $words = ['elden' => 'ELDEN RING', 'elder' => 'Elder Scrolls', 'hunter' => 'Monster Hunter', 'light' => 'light'];
        foreach ($words as $word => $game) {
            $result = $this->store(['query' => $word]);
            self::assertGreaterThan(0, $result['total'], $word);
            foreach (self::names($result) as $name) {
                self::assertStringContainsStringIgnoringCase($game, $name, "'{$word}' found {$name}");
            }
            self::assertNull($result['didYouMean'], $word);
        }
    }

    public function testWordsMatchFromTheStartOfAWord(): void
    {
        // "witch" starts "witcher", but is only inside "switch" (all Nintendo Switch products).
        foreach (['witch' => 'The Witcher', 'star' => 'Star'] as $query => $start) {
            $result = $this->store(['query' => $query], pageSize: 50);
            self::assertGreaterThan(0, $result['total'], $query);
            foreach (self::names($result) as $name) {
                self::assertStringStartsWith($start, $name, "'{$query}' found {$name}");
            }
        }

        // A word that starts no word at all may be glued words or the end of a word...
        foreach (['hollowknight' => 'Hollow Knight', 'punk' => 'punk'] as $query => $part) {
            $result = $this->store(['query' => $query], pageSize: 50);
            self::assertGreaterThan(0, $result['total'], $query);
            foreach (self::names($result) as $name) {
                self::assertStringContainsStringIgnoringCase($part, $name, "'{$query}' found {$name}");
            }
        }

        // ...but not a piece from the middle of one: "nite" is inside "united" (a region).
        self::assertSame(0, $this->store(['query' => 'nite'])['total']);
    }

    public function testGamesWeDoNotSellFindNothing(): void
    {
        // Each looks a bit like a catalog word, but is not a typo of it: "mario" ~ "marine"
        // (Space Marine 2), "pokemon" ~ "poker", "hitman" ~ "human", "portal" ~ "mortal".
        foreach (['mario', 'pokemon', 'fortnite', 'halo', 'hitman', 'portal', 'call of duty'] as $query) {
            $result = $this->store(['query' => $query]);
            self::assertSame(0, $result['total'], $query);
            self::assertNull($result['didYouMean'], $query);
        }
    }

    public function testNearMissesGetADidYouMean(): void
    {
        // Short words must match as typed, so nothing is found, but "Did you mean" also
        // allows a typo in 3-letter words: "rng" ~ "ring", "dom" ~ "doom".
        $result = $this->store(['query' => 'eldn rng']);
        self::assertSame(0, $result['total']);
        self::assertStringStartsWith('ELDEN RING', (string) $result['didYouMean']);
        self::assertSame('DOOM: The Dark Ages', $this->store(['query' => 'dom'])['didYouMean']);

        // A game we sell with a number we don't: as a last resort, the closest game.
        $result = $this->store(['query' => 'witcher 4']);
        self::assertSame('The Witcher 3: Wild Hunt', $result['items'][0]['name'] ?? null);
        self::assertSame('The Witcher 3: Wild Hunt', $result['didYouMean']);
    }

    public function testSearchFindsPartialNamesAndIgnoresPunctuation(): void
    {
        self::assertSame('Hollow Knight: Silksong', $this->store(['query' => 'silks'])['items'][0]['name'] ?? null);
        self::assertSame("Baldur's Gate 3", $this->store(['query' => 'baldurs gate'])['items'][0]['name'] ?? null);
        self::assertSame('S.T.A.L.K.E.R. 2: Heart of Chornobyl', $this->store(['query' => 'stalker 2'])['items'][0]['name'] ?? null);
    }

    public function testShortWordsMustMatchExactly(): void
    {
        // "gta" is an alias of Grand Theft Auto V; it must not fuzzy-match random titles.
        $result = $this->store(['query' => 'gta']);

        self::assertGreaterThan(0, $result['total']);
        foreach (self::names($result) as $name) {
            self::assertSame('Grand Theft Auto V', $name);
        }
    }

    public function testNonsenseFindsNothing(): void
    {
        $result = $this->store(['query' => 'qzxwv kkjj']);

        self::assertSame(0, $result['total']);
        self::assertSame([], $result['items']);
        self::assertSame(0, $result['totalPages']);
    }

    public function testPlatformFilterAndFacetCounts(): void
    {
        $all = $this->store();
        $xbox = $this->store(['platforms' => ['xbox']]);

        self::assertGreaterThan(0, $xbox['total']);
        self::assertLessThan($all['total'], $xbox['total']);
        foreach ($xbox['items'] as $item) {
            self::assertSame('xbox', $item['platform']['code']);
        }

        // Facet counts ignore their own filter: the sidebar still shows every platform's count.
        $counts = array_column($xbox['facets']['platforms'], 'count', 'value');
        self::assertSame($xbox['total'], $counts['xbox']);
        self::assertSame($all['total'], array_sum($counts));
    }

    public function testTypeFilter(): void
    {
        $result = $this->store(['types' => ['GIFT_CARD']]);

        self::assertGreaterThan(0, $result['total']);
        self::assertSame(['GIFT_CARD'], array_values(array_unique(array_column($result['items'], 'type'))));
    }

    public function testPriceRangeFilterUsesTheCheapestOffer(): void
    {
        $result = $this->store(['minPrice' => 1000, 'maxPrice' => 2000], pageSize: 60);

        self::assertGreaterThan(0, $result['total']);
        foreach ($result['items'] as $item) {
            self::assertGreaterThanOrEqual(1000, $item['lowestPrice']['cents']);
            self::assertLessThanOrEqual(2000, $item['lowestPrice']['cents']);
        }
    }

    public function testSortingByPrice(): void
    {
        $ascending = array_map(fn ($i) => $i['lowestPrice']['cents'], $this->store(sort: 'PRICE_ASC', pageSize: 30)['items']);
        $descending = array_map(fn ($i) => $i['lowestPrice']['cents'], $this->store(sort: 'PRICE_DESC', pageSize: 30)['items']);

        $sorted = $ascending;
        sort($sorted);
        self::assertSame($sorted, $ascending);

        $sorted = $descending;
        rsort($sorted);
        self::assertSame($sorted, $descending);
    }

    public function testOutOfStockProductsAreHiddenUnlessAskedFor(): void
    {
        $inStock = $this->store(pageSize: 60);
        $everything = $this->store(['includeOutOfStock' => true]);

        self::assertGreaterThanOrEqual($inStock['total'], $everything['total']);
        foreach ($inStock['items'] as $item) {
            self::assertTrue($item['inStock']);
            self::assertNotNull($item['lowestPrice']);
        }
    }

    public function testPagination(): void
    {
        $first = $this->store(pageSize: 10);
        $second = $this->store(page: 2, pageSize: 10);

        self::assertSame((int) ceil($first['total'] / 10), $first['totalPages']);
        self::assertSame(2, $second['page']);
        self::assertCount(10, $second['items']);
        self::assertSame([], array_intersect(array_column($first['items'], 'id'), array_column($second['items'], 'id')));

        $pastTheEnd = $this->store(page: $first['totalPages'] + 1, pageSize: 10);
        self::assertSame([], $pastTheEnd['items']);
        self::assertSame($first['total'], $pastTheEnd['total']);
    }

    public function testProductPageListsOffersCheapestFirst(): void
    {
        // A product with several sellers that have keys.
        $slug = $this->db()->fetchOne(
            'SELECT p.slug FROM products p JOIN offers o ON o.product_id = p.id JOIN offer_stock s ON s.offer_id = o.id
             WHERE s.stock > 0 GROUP BY p.id, p.slug HAVING COUNT(*) >= 3 ORDER BY p.id LIMIT 1',
        );
        self::assertIsString($slug);

        $product = $this->query(
            'query($slug: String!) { product(slug: $slug) {
                id slug lowestPrice { cents }
                offers { stock price { cents } seller { name rating } }
                otherVersions { id slug }
            } }',
            ['slug' => $slug],
        )['product'];

        $inStockPrices = array_map(fn ($o) => $o['price']['cents'], array_filter($product['offers'], fn ($o) => $o['stock'] > 0));
        $sorted = $inStockPrices;
        sort($sorted);
        self::assertSame($sorted, array_values($inStockPrices));
        self::assertSame($sorted[0], $product['lowestPrice']['cents']);
        self::assertNotContains($product['id'], array_column($product['otherVersions'], 'id'));
    }

    public function testUnknownProductIsNull(): void
    {
        self::assertNull($this->query('{ product(slug: "no-such-game") { id } }')['product']);
    }

    public function testSearchSuggestions(): void
    {
        $data = $this->query('{ searchSuggestions(query: "hollow", limit: 3) { total products { name } } }')['searchSuggestions'];

        self::assertLessThanOrEqual(3, count($data['products']));
        self::assertGreaterThanOrEqual(count($data['products']), $data['total']);
        self::assertStringStartsWith('Hollow Knight', $data['products'][0]['name']);

        $tooShort = $this->query('{ searchSuggestions(query: "h") { total products { name } } }')['searchSuggestions'];
        self::assertSame(0, $tooShort['total']);
    }
}
