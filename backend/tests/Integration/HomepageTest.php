<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * The homepage is assembled from the homepage_blocks table: changing rows there
 * changes the page, with no frontend or backend code change.
 */
final class HomepageTest extends ApiTestCase
{
    private const HOMEPAGE = <<<'GRAPHQL'
        {
          homepage {
            __typename
            ... on BannerCarouselBlock { id banners { title linkUrl } }
            ... on CategoryGridBlock { id title categories { name linkUrl } }
            ... on ProductRailBlock { id title viewAllUrl products { id } }
          }
        }
        GRAPHQL;

    /** @return list<array<string, mixed>> */
    private function blocks(): array
    {
        return $this->query(self::HOMEPAGE)['homepage'];
    }

    public function testBlocksComeFromTheDatabaseInOrder(): void
    {
        $blocks = $this->blocks();

        self::assertSame(
            ['BannerCarouselBlock', 'CategoryGridBlock', 'ProductRailBlock', 'ProductRailBlock', 'ProductRailBlock', 'ProductRailBlock', 'ProductRailBlock'],
            array_column($blocks, '__typename'),
        );
        self::assertSame(['Best sellers', 'Biggest discounts', 'New releases', 'Gift cards', 'Subscriptions'], array_column(array_slice($blocks, 2), 'title'));
        self::assertCount(5, $blocks[0]['banners']);
        self::assertCount(8, $blocks[1]['categories']);
        foreach (array_slice($blocks, 2) as $rail) {
            self::assertNotEmpty($rail['products'], $rail['title'].' should have products');
        }
    }

    public function testBestSellersShowEachGameOnce(): void
    {
        $bestSellers = $this->blocks()[2];
        $ids = array_column($bestSellers['products'], 'id');

        $families = $this->db()->fetchFirstColumn(
            'SELECT family FROM products WHERE id IN (?)',
            [array_map('intval', $ids)],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER],
        );
        self::assertSame(count($families), count(array_unique($families)));
    }

    public function testLayoutIsChangedInTheDatabase(): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            // Hide the deals rail and move "Subscriptions" to the top.
            $db->executeStatement("UPDATE homepage_blocks SET is_active = false WHERE type = 'deals'");
            $db->executeStatement("UPDATE homepage_blocks SET position = 1 WHERE title = 'Subscriptions'");

            $blocks = $this->blocks();
            self::assertSame('Subscriptions', $blocks[0]['title'] ?? null);
            self::assertNotContains('Biggest discounts', array_column($blocks, 'title'));
        } finally {
            $db->rollBack();
        }
    }

    public function testUnknownBlockTypeIsSkipped(): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $db->executeStatement(
                "INSERT INTO homepage_blocks (position, type, title, config, is_active) VALUES (5, 'not_built_yet', 'Coming soon', '{}', true)",
            );

            // The page still renders all the other blocks.
            self::assertCount(7, $this->blocks());
        } finally {
            $db->rollBack();
        }
    }
}
