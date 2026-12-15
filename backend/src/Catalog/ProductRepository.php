<?php

declare(strict_types=1);

namespace App\Catalog;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * All SQL that reads products. Products are read from the "product_listing"
 * view, which adds the cheapest in-stock price and the discount to each product.
 */
final class ProductRepository
{
    /** Columns every product query selects (ProductMapper::product() reads them). */
    private const SELECT = <<<'SQL'
        p.id, p.slug, p.name, p.title, p.family, p.type, p.platform, p.region, p.description,
        p.developer, p.publisher, p.release_date, to_json(p.genres) AS genres, p.cover_url, p.hero_url,
        to_json(p.screenshots) AS screenshots, p.retail_price_cents, p.sold_count, p.metacritic,
        p.min_price_cents, p.offer_count, p.discount_percent,
        pl.name AS platform_name, pl.device AS platform_device, pl.activation AS platform_activation,
        pl.sort_order AS platform_order,
        r.name AS region_name, r.description AS region_description, r.sort_order AS region_order
        SQL;

    private const FROM = 'product_listing p JOIN platforms pl ON pl.code = p.platform JOIN regions r ON r.code = p.region';

    /*
     * Text search. A product matches a query word when (see allWordsMatch()):
     *  1. one of its words starts with the query word: "witch" finds "witcher" but not
     *     "switch", and "silks" already finds "silksong" while typing;
     *  2. or, only if NO product has a word starting with it (so it is glued or misspelled,
     *     and it has 4+ letters):
     *     a) it is glued words ("hollowknight") or the end of a word ("punk" in Cyberpunk),
     *        but not a piece from the middle of a word ("nite" in "united");
     *     b) if no product contains it either: the product has a word spelled almost the same,
     *        with the same first letter. That is 1 changed letter, 2 in words of 8+ letters
     *        (PostgreSQL fuzzystrmatch, Levenshtein edit distance: "cyberpnk" -> "cyberpunk"),
     *        or two neighbouring letters swapped ("wticher" -> "witcher", "rsut" -> "rust").
     * So real words never pull in look-alikes ("elden" never finds "elder"), and games we
     * don't sell find nothing: "mario" is not close enough to "marine" (Space Marine 2).
     */
    private const MIN_FUZZY_LENGTH = 4;            // shorter words must match as typed ("cod" must not find "god")
    private const TWO_EDITS_LENGTH = 8;            // 2 typos only in words this long ("hitman" must not find "human")
    private const SUGGESTION_MIN_FUZZY_LENGTH = 3; // "Did you mean": 3-letter words may have a typo too ("eldn rng")
    private const PHRASE_SIMILARITY = 0.5;         // last resort for several words, see textMatch()

    private const TYPE_LABELS = ['game' => 'Games', 'dlc' => 'DLCs', 'gift_card' => 'Gift cards', 'subscription' => 'Subscriptions'];

    private const SORTS = [
        'RELEVANCE' => 'm.match_rank, m.match_score DESC, m.sold_count DESC, m.id',
        'POPULAR' => 'm.sold_count DESC, m.id',
        'PRICE_ASC' => 'm.min_price_cents ASC NULLS LAST, m.sold_count DESC, m.id',
        'PRICE_DESC' => 'm.min_price_cents DESC NULLS LAST, m.id',
        'NEWEST' => 'm.release_date DESC NULLS LAST, m.sold_count DESC, m.id',
        'DISCOUNT' => 'm.discount_percent DESC, m.sold_count DESC, m.id',
    ];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        $row = $this->db->fetchAssociative('SELECT '.self::SELECT.' FROM '.self::FROM.' WHERE p.slug = :slug', ['slug' => $slug]);

        return $row === false ? null : ProductMapper::product($row);
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT '.self::SELECT.' FROM '.self::FROM.' WHERE p.id = :id', ['id' => $id]);

        return $row === false ? null : ProductMapper::product($row);
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>> products keyed by id, loaded in one query
     */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->fetchAllAssociative(
            'SELECT '.self::SELECT.' FROM '.self::FROM.' WHERE p.id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $products = [];
        foreach ($rows as $row) {
            $products[(int) $row['id']] = ProductMapper::product($row);
        }

        return $products;
    }

    /**
     * The other platform/region versions of the same game ("Other versions" on the product page).
     *
     * @return list<array<string, mixed>>
     */
    public function familyVersions(string $family, int $excludeId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT '.self::SELECT.' FROM '.self::FROM.' WHERE p.family = :family AND p.id <> :id ORDER BY pl.sort_order, r.sort_order, p.retail_price_cents',
            ['family' => $family, 'id' => $excludeId],
        );

        return array_map(ProductMapper::product(...), $rows);
    }

    /**
     * The store query: filters + text search + sorting + one page of results.
     *
     * @return array{items: list<array<string, mixed>>, total: int, bestRank: ?int, bestName: ?string}
     */
    public function search(ProductFilter $filter, string $sort, int $page, int $pageSize): array
    {
        [$where, $params, $types] = $this->conditions($filter);
        $hasQuery = $filter->query !== '';

        // How well each product matches the text: 0 = name starts with it, 1 = contains it, 2 = typo or glued words.
        $rank = '0';
        $score = '0';
        if ($hasQuery) {
            $rank = 'CASE WHEN p.search_text LIKE :q_prefix THEN 0 WHEN p.search_text LIKE :q_like THEN 1 ELSE 2 END';
            $score = 'word_similarity(:q, p.search_text)';
            $params['q'] = $filter->query;
            $params['q_prefix'] = $filter->query.'%';
            $params['q_like'] = '%'.$filter->query.'%';
        }

        // Window functions (OVER ()) see all matching rows before LIMIT, so one query
        // returns the page AND the total count AND the best match for "did you mean".
        $sql = 'WITH matches AS ('
            .'SELECT '.self::SELECT.", {$rank} AS match_rank, {$score} AS match_score"
            .' FROM '.self::FROM.' WHERE '.implode(' AND ', $where)
            .') SELECT m.*, COUNT(*) OVER () AS total_count, MIN(m.match_rank) OVER () AS best_rank,'
            .' FIRST_VALUE(m.name) OVER (ORDER BY m.match_rank, m.match_score DESC, m.sold_count DESC) AS best_name'
            .' FROM matches m ORDER BY '.(self::SORTS[$sort] ?? self::SORTS['POPULAR'])
            .' LIMIT :limit OFFSET :offset';

        $params['limit'] = $pageSize;
        $params['offset'] = ($page - 1) * $pageSize;
        $types['limit'] = ParameterType::INTEGER;
        $types['offset'] = ParameterType::INTEGER;

        $rows = $this->db->fetchAllAssociative($sql, $params, $types);

        if ($rows === []) {
            // Empty page: either nothing matches, or the page number is past the end.
            $total = $page > 1 ? $this->count($filter) : 0;

            return ['items' => [], 'total' => $total, 'bestRank' => null, 'bestName' => null];
        }

        return [
            'items' => array_map(ProductMapper::product(...), $rows),
            'total' => (int) $rows[0]['total_count'],
            'bestRank' => $hasQuery ? (int) $rows[0]['best_rank'] : null,
            'bestName' => $hasQuery ? (string) $rows[0]['best_name'] : null,
        ];
    }

    public function count(ProductFilter $filter): int
    {
        [$where, $params, $types] = $this->conditions($filter);

        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM '.self::FROM.' WHERE '.implode(' AND ', $where), $params, $types);
    }

    /**
     * Counts for the store sidebar. Each facet ignores its own filter, so after picking
     * "Steam" you still see how many Xbox products there are (standard faceted search).
     *
     * @return array<string, mixed> GraphQL "Facets"
     */
    public function facets(ProductFilter $filter): array
    {
        return [
            'platforms' => $this->lookupFacet($filter, 'platform', 'platforms'),
            'regions' => $this->lookupFacet($filter, 'region', 'regions'),
            'types' => $this->typeFacet($filter),
            'priceRange' => $this->priceRange($filter),
        ];
    }

    /**
     * "Did you mean ...?" for a query that found nothing: the closest product that matches
     * when 3-letter words may be typos too ("eldn rng" -> ELDEN RING). A game we don't sell
     * gets no suggestion ("mario" must not suggest Warhammer 40,000: Space Marine 2).
     */
    public function closestName(string $normalizedQuery): ?string
    {
        $words = TextNormalizer::words($normalizedQuery);
        if (strlen($normalizedQuery) < 3) {
            return null;
        }

        $name = $this->db->fetchOne(
            'SELECT s.name FROM products s WHERE '.$this->allWordsMatch($words, 's', self::SUGGESTION_MIN_FUZZY_LENGTH)
            .' ORDER BY strict_word_similarity(:q, s.search_text) DESC, s.sold_count DESC LIMIT 1',
            ['q' => $normalizedQuery] + self::wordParams($words),
        );

        return $name === false ? null : (string) $name;
    }

    // ------------------------------------------------------------------ homepage rails

    /** @return list<array<string, mixed>> one product per game, most sold first */
    public function bestSellers(int $limit): array
    {
        return $this->onePerFamily("p.type IN ('game', 'dlc')", 'p.sold_count DESC', $limit);
    }

    /** @return list<array<string, mixed>> one product per game, biggest discount first */
    public function biggestDiscounts(int $limit): array
    {
        return $this->onePerFamily("p.type IN ('game', 'dlc') AND p.discount_percent > 0", 'p.discount_percent DESC, p.sold_count DESC', $limit);
    }

    /** @return list<array<string, mixed>> one product per game, newest release first */
    public function newReleases(int $limit): array
    {
        return $this->onePerFamily("p.type = 'game' AND p.release_date <= CURRENT_DATE", 'p.release_date DESC, p.sold_count DESC', $limit);
    }

    /** @return list<array<string, mixed>> e.g. the most popular gift cards, one per brand */
    public function popularOfType(string $type, int $limit): array
    {
        return $this->onePerFamily('p.type = :type', 'p.sold_count DESC', $limit, ['type' => $type]);
    }

    // ------------------------------------------------------------------ internals

    /**
     * DISTINCT ON (family) keeps one version per game (the first one by $order),
     * so a rail does not show "ELDEN RING" three times for PC, Xbox and PlayStation.
     *
     * @param array<string, mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    private function onePerFamily(string $condition, string $order, int $limit, array $params = []): array
    {
        $sql = 'SELECT * FROM ('
            .'SELECT DISTINCT ON (p.family) '.self::SELECT.' FROM '.self::FROM
            ." WHERE p.min_price_cents IS NOT NULL AND {$condition}"
            ." ORDER BY p.family, {$order}"
            .') best ORDER BY '.str_replace('p.', 'best.', $order).' LIMIT :limit';

        $params['limit'] = $limit;
        $rows = $this->db->fetchAllAssociative($sql, $params, ['limit' => ParameterType::INTEGER]);

        return array_map(ProductMapper::product(...), $rows);
    }

    /**
     * Builds the WHERE clauses for a filter. $skip leaves one dimension out (used by facets).
     *
     * @return array{0: list<string>, 1: array<string, mixed>, 2: array<string, ArrayParameterType|ParameterType>}
     */
    private function conditions(ProductFilter $filter, ?string $skip = null): array
    {
        $where = [];
        $params = [];
        $types = [];

        if (!$filter->includeOutOfStock) {
            $where[] = 'p.min_price_cents IS NOT NULL';
        }

        if ($filter->query !== '') {
            [$textSql, $textParams] = $this->textMatch($filter->query);
            $where[] = $textSql;
            $params += $textParams;
        }

        foreach (['platform' => $filter->platforms, 'region' => $filter->regions, 'type' => $filter->types] as $column => $values) {
            if ($skip !== $column && $values !== []) {
                $where[] = "p.{$column} IN (:{$column}_values)";
                $params["{$column}_values"] = $values;
                $types["{$column}_values"] = ArrayParameterType::STRING;
            }
        }

        if ($skip !== 'price') {
            if ($filter->minPrice !== null) {
                $where[] = 'p.min_price_cents >= :min_price';
                $params['min_price'] = $filter->minPrice;
                $types['min_price'] = ParameterType::INTEGER;
            }
            if ($filter->maxPrice !== null) {
                $where[] = 'p.min_price_cents <= :max_price';
                $params['max_price'] = $filter->maxPrice;
                $types['max_price'] = ParameterType::INTEGER;
            }
        }

        return [$where === [] ? ['TRUE'] : $where, $params, $types];
    }

    /**
     * Text matching: a product matches when EVERY word of the query matches it (rules at the
     * top). Only when no product matches word by word is a query of several words compared
     * as a whole, as a last resort. pg_trgm strict_word_similarity() = the share of 3-letter
     * chunks the query has in common with whole words of the text: "red ded redemtion" vs
     * Red Dead Redemption 2 = 0.55, "witcher 4" vs The Witcher 3 = 0.8, but "among us" (a
     * game we don't sell) vs The Last of Us = 0.33.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function textMatch(string $query): array
    {
        $words = TextNormalizer::words($query);
        $params = self::wordParams($words);

        $sql = $this->allWordsMatch($words, 'p', self::MIN_FUZZY_LENGTH);
        if (count($words) > 1 && strlen($query) >= self::MIN_FUZZY_LENGTH) {
            $params['q_phrase'] = $query;
            $sql = "({$sql} OR (NOT EXISTS (SELECT 1 FROM products k WHERE {$this->allWordsMatch($words, 'k', self::MIN_FUZZY_LENGTH)})"
                .' AND strict_word_similarity(:q_phrase, p.search_text) >= '.self::PHRASE_SIMILARITY.'))';
        }

        return [$sql, $params];
    }

    /**
     * SQL condition: every query word matches the search_text of the table alias $t.
     * Words shorter than $fuzzyFrom must match as typed (rule 1 at the top).
     *
     * @param list<string> $words
     */
    private function allWordsMatch(array $words, string $t, int $fuzzyFrom): string
    {
        $clauses = [];
        foreach ($words as $i => $word) {
            // Rule 1: the text starts with the word, or a later word does (after a space).
            $asTyped = "({$t}.search_text LIKE :w{$i}_start OR {$t}.search_text LIKE :w{$i}_word)";
            if (strlen($word) < $fuzzyFrom) {
                $clauses[] = $asTyped;
                continue;
            }

            // Rule 2b: a word of the product is spelled almost the same.
            $edits = strlen($word) >= self::TWO_EDITS_LENGTH ? 2 : 1;
            $typo = "EXISTS (SELECT 1 FROM unnest(string_to_array({$t}.search_text, ' ')) AS tw(word) WHERE"
                ." (left(tw.word, 1) = left(:w{$i}, 1) AND levenshtein_less_equal(tw.word, :w{$i}, {$edits}) <= {$edits})"
                ." OR tw.word LIKE ANY (CAST(:w{$i}_swaps AS text[])))";

            // Rule 2a comes first: "song" is the end of "silksong", not a typo of "sony".
            // Only for 4+ letters: the 3-letter "dom" would be found at the end of "kingdom".
            if (strlen($word) >= self::MIN_FUZZY_LENGTH) {
                $typo = "CASE WHEN EXISTS (SELECT 1 FROM products g WHERE g.search_text ~ :w{$i}_glued)"
                    ." THEN {$t}.search_text ~ :w{$i}_glued ELSE {$typo} END";
            }

            // Rule 2 applies only when no product at all has a word starting with this word.
            $clauses[] = "({$asTyped} OR (NOT EXISTS (SELECT 1 FROM products known"
                ." WHERE known.search_text LIKE :w{$i}_start OR known.search_text LIKE :w{$i}_word) AND {$typo}))";
        }

        return '('.implode(' AND ', $clauses).')';
    }

    /**
     * Query parameters for allWordsMatch(). Words are normalized to [a-z0-9], so they
     * cannot contain LIKE wildcards (% or _) or regular expression symbols: no escaping.
     *
     * @param list<string> $words
     *
     * @return array<string, string>
     */
    private static function wordParams(array $words): array
    {
        $params = [];
        foreach ($words as $i => $word) {
            $params["w{$i}"] = $word;
            $params["w{$i}_start"] = $word.'%';       // "witch%": the text starts with it
            $params["w{$i}_word"] = '% '.$word.'%';   // "% witch%": a later word starts with it
            $params["w{$i}_swaps"] = self::swapPatterns($word);

            // Regular expression for rule 2a. "punk" -> "(^| )p ?u ?n ?k|p ?u ?n ?k( |$)": its
            // letters, with or without a space between them (glued words), starting where a
            // word starts or ending where a word ends.
            $letters = implode(' ?', str_split($word));
            $params["w{$i}_glued"] = "(^| ){$letters}|{$letters}( |$)";
        }

        return $params;
    }

    /**
     * "rsut" -> "{srut%,rust%,rstu%}": the word with each pair of neighbouring letters
     * swapped, as a PostgreSQL array of LIKE prefixes (a prefix, so "wtich" already finds
     * "witcher" while typing). Plain edit distance counts a swap as 2 edits, too many for
     * words under 8 letters.
     */
    private static function swapPatterns(string $word): string
    {
        $patterns = [];
        for ($i = 0, $last = strlen($word) - 1; $i < $last; ++$i) {
            if ($word[$i] !== $word[$i + 1]) {
                $patterns[] = substr($word, 0, $i).$word[$i + 1].$word[$i].substr($word, $i + 2).'%';
            }
        }

        return '{'.implode(',', array_unique($patterns)).'}';
    }

    /** @return list<array{value: string, label: string, count: int}> */
    private function lookupFacet(ProductFilter $filter, string $column, string $table): array
    {
        [$where, $params, $types] = $this->conditions($filter, $column);

        // LEFT JOIN from the lookup table so values with 0 matches are listed too.
        $rows = $this->db->fetchAllAssociative(
            "SELECT t.code AS value, t.name AS label, COUNT(p.id) AS count FROM {$table} t"
            ." LEFT JOIN product_listing p ON p.{$column} = t.code AND ".implode(' AND ', $where)
            .' GROUP BY t.code, t.name, t.sort_order ORDER BY t.sort_order',
            $params,
            $types,
        );

        return array_map(static fn (array $r) => ['value' => $r['value'], 'label' => $r['label'], 'count' => (int) $r['count']], $rows);
    }

    /** @return list<array{value: string, label: string, count: int}> */
    private function typeFacet(ProductFilter $filter): array
    {
        [$where, $params, $types] = $this->conditions($filter, 'type');
        $counts = $this->db->fetchAllKeyValue(
            'SELECT p.type, COUNT(*) FROM product_listing p WHERE '.implode(' AND ', $where).' GROUP BY p.type',
            $params,
            $types,
        );

        $facet = [];
        foreach (self::TYPE_LABELS as $type => $label) {
            $facet[] = ['value' => strtoupper($type), 'label' => $label, 'count' => (int) ($counts[$type] ?? 0)];
        }

        return $facet;
    }

    /** @return array{min: int, max: int}|null */
    private function priceRange(ProductFilter $filter): ?array
    {
        [$where, $params, $types] = $this->conditions($filter, 'price');
        $row = $this->db->fetchAssociative(
            'SELECT MIN(p.min_price_cents) AS min, MAX(p.min_price_cents) AS max FROM product_listing p WHERE '.implode(' AND ', $where),
            $params,
            $types,
        );

        if ($row === false || $row['min'] === null) {
            return null;
        }

        return ['min' => (int) $row['min'], 'max' => (int) $row['max']];
    }
}
