<?php

declare(strict_types=1);

namespace App\Homepage;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One homepage block type = one provider service with its own data source.
 *
 * Symfony finds every class implementing this interface automatically (the tag
 * below), so adding a new block type means: write a provider, insert a row into
 * homepage_blocks, add a React component. The homepage code itself does not change.
 */
#[AutoconfigureTag(self::TAG)]
interface HomepageBlockProvider
{
    public const TAG = 'app.homepage_block_provider';

    /** The value of homepage_blocks.type this provider handles, e.g. 'best_sellers'. */
    public static function type(): string;

    /**
     * Builds the block's data in the shape of a GraphQL HomepageBlock member
     * (including '__typename'). Returning null hides the block (e.g. nothing to show).
     *
     * @param array{id: int, title: ?string, config: array<string, mixed>} $block row from homepage_blocks
     *
     * @return array<string, mixed>|null
     */
    public function provide(array $block): ?array;
}
