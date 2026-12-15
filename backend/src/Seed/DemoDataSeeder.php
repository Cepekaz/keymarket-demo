<?php

declare(strict_types=1);

namespace App\Seed;

use App\Catalog\TextNormalizer;
use Doctrine\DBAL\Connection;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Fills an empty database with the demo shop: platforms, regions, sellers,
 * products (every game in several platform/region versions), offers with
 * prices, digital keys, homepage content and one demo user.
 *
 * Input: data/catalog.json and data/homepage.json. Prices, stock and keys are
 * generated with a fixed random seed, so every run produces the same shop.
 */
final class DemoDataSeeder
{
    public const DEMO_EMAIL = 'demo@eneba.test';
    public const DEMO_PASSWORD = 'demo1234';

    private const RANDOM_SEED = 20261214;
    private const REFERENCE_DATE = '2026-12-14'; // "today" for price calculations, fixed for repeatability
    private const KEY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O or 1/I look-alikes
    private const ADVISORY_LOCK_ID = 727274;

    /** How popular each platform/region version is compared to the main PC GLOBAL version. */
    private const CONSOLE_SHARE = ['xbox' => 0.55, 'psn' => 0.6, 'nintendo' => 0.4];

    private const TYPE_WORDS = [
        'game' => 'game',
        'dlc' => 'dlc expansion add on',
        'gift_card' => 'gift card wallet top up',
        'subscription' => 'subscription membership',
    ];

    private Randomizer $rng;

    public function __construct(
        private readonly Connection $db,
        #[Autowire('%kernel.project_dir%/data')]
        private readonly string $dataDir,
    ) {
    }

    /**
     * @return array<string, int>|null row counts, or null when the database already had products
     */
    public function seed(bool $force = false): ?array
    {
        $catalog = $this->readJson('catalog.json');
        $homepage = $this->readJson('homepage.json');
        $this->rng = new Randomizer(new Mt19937(self::RANDOM_SEED));

        return $this->db->transactional(function () use ($catalog, $homepage, $force): ?array {
            // Two servers starting at the same time must not both seed.
            $this->db->executeQuery('SELECT pg_advisory_xact_lock('.self::ADVISORY_LOCK_ID.')');

            if (!$force && (bool) $this->db->fetchOne('SELECT EXISTS (SELECT 1 FROM products)')) {
                return null;
            }
            if ($force) {
                $this->db->executeStatement(
                    'TRUNCATE payments, product_keys, order_items, orders, users, offers, products, sellers, '
                    .'platforms, regions, homepage_blocks, banners, categories RESTART IDENTITY CASCADE'
                );
            }

            $platforms = array_column($catalog['platforms'], null, 'code');
            $regions = array_column($catalog['regions'], null, 'code');

            $this->insertMany('platforms', ['code', 'name', 'device', 'activation', 'sort_order'], array_map(
                static fn (array $p, int $i): array => [$p['code'], $p['name'], $p['device'], $p['activation'], $i + 1],
                $catalog['platforms'],
                array_keys($catalog['platforms']),
            ));
            $this->insertMany('regions', ['code', 'name', 'description', 'sort_order'], array_map(
                static fn (array $r, int $i): array => [$r['code'], $r['name'], $r['description'], $i + 1],
                $catalog['regions'],
                array_keys($catalog['regions']),
            ));

            $sellerIds = array_column($this->insertMany(
                'sellers',
                ['name', 'rating', 'reviews_count', 'verified'],
                array_map(static fn (array $s): array => [$s['name'], $s['rating'], $s['reviews'], $s['verified'] ? 'true' : 'false'], $catalog['sellers']),
                'id, name',
            ), 'id', 'name');
            $sellers = array_map(static fn (array $s): array => $s + ['id' => (int) $sellerIds[$s['name']]], $catalog['sellers']);

            // ---- products: one row per (game, platform, region) version
            $productRows = [];
            $pricing = []; // slug => data needed to price its offers
            $items = array_merge($catalog['games'], $catalog['giftCards'], $catalog['subscriptions']);
            foreach ($items as $item) {
                foreach ($this->versions($item) as [$platformCode, $regionCode, $share]) {
                    $platform = $platforms[$platformCode];
                    $region = $regions[$regionCode];
                    $title = $this->title($item, $platform, $region);
                    $slug = str_replace(' ', '-', TextNormalizer::normalize($title));
                    $retail = $this->retailPrice($item, $platform);

                    $productRows[] = [
                        $slug,
                        $item['name'],
                        $title,
                        $item['family'],
                        $item['type'],
                        $platformCode,
                        $regionCode,
                        $this->description($item, $platform, $region),
                        $item['developer'] ?? null,
                        $item['publisher'] ?? null,
                        $item['releaseDate'] ?? null,
                        self::pgArray($item['genres'] ?? []),
                        $item['coverUrl'],
                        $item['heroUrl'] ?? null,
                        self::pgArray($item['screenshots'] ?? []),
                        $retail,
                        $this->searchText($item, $platform, $region),
                        (int) round($item['popularity'] ** 2 / 8 * $share * $this->rng->getFloat(0.8, 1.2)),
                        $item['metacritic'] ?? null,
                    ];
                    $pricing[$slug] = ['item' => $item, 'retail' => $retail, 'share' => $share, 'regional' => $regionCode !== 'global'];
                }
            }
            $productIds = array_column($this->insertMany(
                'products',
                ['slug', 'name', 'title', 'family', 'type', 'platform', 'region', 'description', 'developer', 'publisher',
                    'release_date', 'genres', 'cover_url', 'hero_url', 'screenshots', 'retail_price_cents', 'search_text', 'sold_count', 'metacritic'],
                $productRows,
                'id, slug',
                ['release_date' => 'DATE', 'genres' => 'TEXT[]', 'screenshots' => 'TEXT[]'],
            ), 'id', 'slug');

            // ---- offers: 2-6 sellers per product, each with its own price and stock
            $offerRows = [];
            $stock = []; // "productId:sellerId" => number of keys
            foreach ($pricing as $slug => $p) {
                $productId = (int) $productIds[$slug];
                $base = $this->baseDiscount($p['item']) * ($p['regional'] ? 0.94 : 1.0);
                $pop = $p['item']['popularity'];
                $count = 2 + $this->rng->getInt(0, 1) + (int) ($pop >= 60) + (int) ($pop >= 80) + (int) ($p['share'] >= 0.9);
                foreach (array_slice($this->rng->shuffleArray($sellers), 0, $count) as $seller) {
                    $level = in_array($p['item']['type'], ['gift_card', 'subscription'], true) ? 1.0 : $seller['priceLevel'];
                    $price = max(49, (int) round($p['retail'] * $base * $level * $this->rng->getFloat(0.97, 1.06)));
                    $offerRows[] = [$productId, $seller['id'], $price];
                    $stock[$productId.':'.$seller['id']] = $this->rng->getInt(1, 100) <= 12 ? 0 : $this->rng->getInt(1, 12);
                }
            }
            $offers = $this->insertMany('offers', ['product_id', 'seller_id', 'price_cents'], $offerRows, 'id, product_id, seller_id');

            // ---- keys
            $productPlatform = array_combine(array_column($productRows, 0), array_column($productRows, 5));
            $platformOfProduct = [];
            foreach ($productIds as $slug => $id) {
                $platformOfProduct[(int) $id] = $productPlatform[$slug];
            }
            $keyRows = [];
            foreach ($offers as $offer) {
                $format = $platforms[$platformOfProduct[(int) $offer['product_id']]]['keyFormat'];
                for ($i = $stock[$offer['product_id'].':'.$offer['seller_id']]; $i > 0; --$i) {
                    $keyRows[] = [(int) $offer['id'], $this->keyCode($format)];
                }
            }
            $this->insertMany('product_keys', ['offer_id', 'code'], $keyRows);

            // ---- homepage content
            $heroByFamily = [];
            foreach ($catalog['games'] as $game) {
                $heroByFamily[$game['family']] ??= $game['heroUrl'];
            }
            $bannerRows = [];
            foreach ($homepage['banners'] as $i => $banner) {
                $this->assertLinkExists($banner['linkUrl'], $productIds);
                $bannerRows[] = [$banner['title'], $banner['subtitle'], $heroByFamily[$banner['imageFrom']]
                    ?? throw new \RuntimeException("Unknown banner image family {$banner['imageFrom']}"), $banner['ctaLabel'], $banner['linkUrl'], $i + 1];
            }
            $this->insertMany('banners', ['title', 'subtitle', 'image_url', 'cta_label', 'link_url', 'position'], $bannerRows);
            $this->insertMany('categories', ['name', 'icon', 'link_url', 'position'], array_map(
                static fn (array $c, int $i): array => [$c['name'], $c['icon'], $c['linkUrl'], $i + 1],
                $homepage['categories'],
                array_keys($homepage['categories']),
            ));
            $this->insertMany('homepage_blocks', ['position', 'type', 'title', 'config'], array_map(
                static fn (array $b, int $i): array => [($i + 1) * 10, $b['type'], $b['title'], json_encode($b['config'], JSON_THROW_ON_ERROR)],
                $homepage['blocks'],
                array_keys($homepage['blocks']),
            ), '', ['config' => 'JSONB']);

            // ---- demo account (password is printed in the README on purpose)
            $this->db->executeStatement(
                'INSERT INTO users (email, password_hash, display_name) VALUES (:email, :hash, :name) ON CONFLICT (email) DO NOTHING',
                ['email' => self::DEMO_EMAIL, 'hash' => password_hash(self::DEMO_PASSWORD, PASSWORD_DEFAULT), 'name' => 'Demo Gamer'],
            );

            return [
                'platforms' => count($platforms),
                'regions' => count($regions),
                'sellers' => count($sellers),
                'products' => count($productRows),
                'offers' => count($offers),
                'keys' => count($keyRows),
                'banners' => count($bannerRows),
                'categories' => count($homepage['categories']),
                'homepage blocks' => count($homepage['blocks']),
            ];
        });
    }

    /**
     * Which versions of an item exist: [platform, region, share of the item's popularity].
     *
     * @param array<string, mixed> $item
     *
     * @return list<array{string, string, float}>
     */
    private function versions(array $item): array
    {
        if (!in_array($item['type'], ['game', 'dlc'], true)) {
            return [[$item['platform'], $item['region'], 1.0]];
        }

        $popular = $item['popularity'] >= 85;
        $versions = [[$item['pcStore'], 'global', 1.0]];
        if ($item['popularity'] >= 75) {
            $versions[] = [$item['pcStore'], 'europe', 0.45]; // region-locked keys are cheaper
        }
        foreach ($item['consoles'] as $console) {
            $versions[] = [$console, 'europe', self::CONSOLE_SHARE[$console]];
            if ($popular && $console === 'xbox') {
                $versions[] = ['xbox', 'north_america', 0.3];
            }
            if ($popular && $console === 'psn') {
                $versions[] = ['psn', 'united_kingdom', 0.25];
            }
        }

        return $versions;
    }

    /**
     * Eneba-style listing titles:
     *   "ELDEN RING (PC) Steam Key GLOBAL", "Steam Gift Card 20 EUR Steam Key EUROPE".
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $platform
     * @param array<string, mixed> $region
     */
    private function title(array $item, array $platform, array $region): string
    {
        $device = in_array($item['type'], ['game', 'dlc'], true) && $platform['titleDevice'] !== null
            ? ' ('.$platform['titleDevice'].')'
            : '';

        return $item['name'].$device.' '.$platform['keyLabel'].' '.$region['name'];
    }

    /**
     * Console editions of full-price games cost 10 EUR more, like in real stores.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $platform
     */
    private function retailPrice(array $item, array $platform): int
    {
        $retail = (int) $item['retailPriceCents'];
        $isConsole = isset(self::CONSOLE_SHARE[$platform['code']]);

        return $item['type'] === 'game' && $isConsole && $retail >= 3999 ? $retail + 1000 : $retail;
    }

    /**
     * Older games are sold with bigger discounts; gift cards stay close to face value.
     *
     * @param array<string, mixed> $item
     */
    private function baseDiscount(array $item): float
    {
        if ($item['type'] === 'gift_card') {
            return $this->rng->getFloat(0.94, 1.03);
        }
        if ($item['type'] === 'subscription') {
            return $this->rng->getFloat(0.72, 0.95);
        }

        $ageYears = (strtotime(self::REFERENCE_DATE) - strtotime($item['releaseDate'])) / (365.25 * 86400);
        [$min, $max] = match (true) {
            $ageYears < 0.5 => [0.78, 0.97],
            $ageYears < 1.5 => [0.62, 0.90],
            $ageYears < 3 => [0.48, 0.82],
            default => [0.30, 0.72],
        };

        return $this->rng->getFloat($min, $max);
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $platform
     * @param array<string, mixed> $region
     */
    private function description(array $item, array $platform, array $region): string
    {
        $where = $region['description'];

        return match ($item['type']) {
            'game' => "{$item['tagline']}\n\nThis is a digital key for the {$platform['device']} version of {$item['name']}, activated on {$platform['name']}. {$where} The key is shown right after payment and stays in your order history.",
            'dlc' => "{$item['tagline']}\n\nThis is downloadable content: you need the base game {$item['baseGame']} on {$platform['name']} to play it. {$where} The key is shown right after payment and stays in your order history.",
            'gift_card' => "{$item['tagline']}\n\nThe code adds money to your {$platform['name']} account, which you can spend on games, add-ons and more. {$where}",
            default => "{$item['tagline']}\n\nThe code starts or extends your membership on {$platform['name']}. {$where}",
        };
    }

    /**
     * Everything a shopper might type to find this product, normalized once here so
     * the search query only has to compare plain lowercase words.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $platform
     * @param array<string, mixed> $region
     */
    private function searchText(array $item, array $platform, array $region): string
    {
        $parts = [
            $item['name'],
            implode(' ', $item['aliases']),
            $item['baseGame'] ?? '',
            $platform['name'],
            $platform['device'],
            implode(' ', $platform['aliases']),
            $region['name'],
            self::TYPE_WORDS[$item['type']],
        ];

        return TextNormalizer::normalize(implode(' ', $parts));
    }

    /** @param list<int> $groups e.g. [5, 5, 5] -> "7KQ2M-XW9PA-3HTRD" */
    private function keyCode(array $groups): string
    {
        return implode('-', array_map(fn (int $length): string => $this->rng->getBytesFromString(self::KEY_ALPHABET, $length), $groups));
    }

    /** @param array<string, int|string> $productIds slug => id */
    private function assertLinkExists(string $url, array $productIds): void
    {
        if (str_starts_with($url, '/product/') && !isset($productIds[substr($url, strlen('/product/'))])) {
            throw new \RuntimeException("Banner links to a product that does not exist: {$url}");
        }
    }

    /**
     * Multi-row INSERT in chunks (one round trip per chunk instead of per row).
     *
     * @param list<string>            $columns
     * @param list<list<mixed>>       $rows
     * @param array<string, string>   $casts column => SQL type, for values sent as text (dates, arrays, JSON)
     *
     * @return list<array<string, mixed>> the RETURNING rows
     */
    private function insertMany(string $table, array $columns, array $rows, string $returning = '', array $casts = []): array
    {
        $placeholder = '('.implode(', ', array_map(
            static fn (string $column): string => isset($casts[$column]) ? "CAST(? AS {$casts[$column]})" : '?',
            $columns,
        )).')';
        $chunkSize = intdiv(20000, count($columns)); // Postgres allows up to 65535 parameters per statement

        $returned = [];
        foreach (array_chunk($rows, $chunkSize) as $chunk) {
            $sql = sprintf('INSERT INTO %s (%s) VALUES %s', $table, implode(', ', $columns), implode(', ', array_fill(0, count($chunk), $placeholder)));
            $params = array_merge(...$chunk);
            if ($returning === '') {
                $this->db->executeStatement($sql, $params);
            } else {
                array_push($returned, ...$this->db->fetchAllAssociative($sql.' RETURNING '.$returning, $params));
            }
        }

        return $returned;
    }

    /** @param list<string> $values -> Postgres array literal, e.g. {"Action","RPG"} */
    private static function pgArray(array $values): string
    {
        return '{'.implode(',', array_map(static fn (string $v): string => '"'.addcslashes($v, '"\\').'"', $values)).'}';
    }

    /** @return array<string, mixed> */
    private function readJson(string $file): array
    {
        $json = file_get_contents($this->dataDir.'/'.$file);
        if ($json === false) {
            throw new \RuntimeException("Cannot read {$this->dataDir}/{$file}");
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
