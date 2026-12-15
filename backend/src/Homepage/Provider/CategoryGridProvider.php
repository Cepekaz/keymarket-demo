<?php

declare(strict_types=1);

namespace App\Homepage\Provider;

use App\Homepage\HomepageBlockProvider;
use Doctrine\DBAL\Connection;

/**
 * Category shortcuts (Games, Gift cards, Steam, Xbox...). Data source: the "categories" table.
 */
final class CategoryGridProvider implements HomepageBlockProvider
{
    public function __construct(private readonly Connection $db)
    {
    }

    public static function type(): string
    {
        return 'category_grid';
    }

    public function provide(array $block): ?array
    {
        $rows = $this->db->fetchAllAssociative('SELECT id, name, icon, link_url FROM categories ORDER BY position, id');

        if ($rows === []) {
            return null;
        }

        return [
            '__typename' => 'CategoryGridBlock',
            'id' => 'block-'.$block['id'],
            'title' => $block['title'],
            'categories' => array_map(static fn (array $r) => [
                'id' => (string) $r['id'],
                'name' => $r['name'],
                'icon' => $r['icon'],
                'linkUrl' => $r['link_url'],
            ], $rows),
        ];
    }
}
