<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * The store filters chosen by the visitor, already cleaned up.
 * Built from the GraphQL "ProductFilter" input.
 */
final readonly class ProductFilter
{
    public const TYPES = ['GAME' => 'game', 'DLC' => 'dlc', 'GIFT_CARD' => 'gift_card', 'SUBSCRIPTION' => 'subscription'];

    /**
     * @param list<string> $platforms platform codes, e.g. ['steam']
     * @param list<string> $regions   region codes, e.g. ['global']
     * @param list<string> $types     database values, e.g. ['game', 'gift_card']
     */
    public function __construct(
        public string $query = '',
        public array $platforms = [],
        public array $regions = [],
        public array $types = [],
        public ?int $minPrice = null,
        public ?int $maxPrice = null,
        public bool $includeOutOfStock = false,
    ) {
    }

    /**
     * @param array<string, mixed>|null $input GraphQL ProductFilter input
     */
    public static function fromInput(?array $input): self
    {
        $input ??= [];

        $types = [];
        foreach ($input['types'] ?? [] as $type) {
            $types[] = self::TYPES[$type];
        }

        return new self(
            query: TextNormalizer::normalize(mb_substr((string) ($input['query'] ?? ''), 0, 100)),
            platforms: self::cleanCodes($input['platforms'] ?? []),
            regions: self::cleanCodes($input['regions'] ?? []),
            types: array_values(array_unique($types)),
            minPrice: isset($input['minPrice']) ? max(0, (int) $input['minPrice']) : null,
            maxPrice: isset($input['maxPrice']) ? max(0, (int) $input['maxPrice']) : null,
            includeOutOfStock: (bool) ($input['includeOutOfStock'] ?? false),
        );
    }

    /**
     * @param iterable<mixed> $codes
     *
     * @return list<string>
     */
    private static function cleanCodes(iterable $codes): array
    {
        $clean = [];
        foreach ($codes as $code) {
            $code = strtolower(trim((string) $code));
            if (preg_match('/^[a-z_]{1,20}$/', $code)) {
                $clean[] = $code;
            }
        }

        return array_values(array_unique($clean));
    }
}
