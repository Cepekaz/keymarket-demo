<?php

declare(strict_types=1);

namespace App\Homepage\Provider;

use App\Homepage\HomepageBlockProvider;
use Doctrine\DBAL\Connection;

/**
 * Hero banners. Data source: the "banners" table (marketing content), with
 * optional start/end dates so campaigns switch on and off by themselves.
 */
final class BannerCarouselProvider implements HomepageBlockProvider
{
    public function __construct(private readonly Connection $db)
    {
    }

    public static function type(): string
    {
        return 'banner_carousel';
    }

    public function provide(array $block): ?array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, title, subtitle, image_url, cta_label, link_url FROM banners'
            .' WHERE is_active AND (starts_at IS NULL OR starts_at <= now()) AND (ends_at IS NULL OR ends_at > now())'
            .' ORDER BY position, id LIMIT 8',
        );

        if ($rows === []) {
            return null;
        }

        return [
            '__typename' => 'BannerCarouselBlock',
            'id' => 'block-'.$block['id'],
            'banners' => array_map(static fn (array $r) => [
                'id' => (string) $r['id'],
                'title' => $r['title'],
                'subtitle' => $r['subtitle'],
                'imageUrl' => $r['image_url'],
                'ctaLabel' => $r['cta_label'],
                'linkUrl' => $r['link_url'],
            ], $rows),
        ];
    }
}
