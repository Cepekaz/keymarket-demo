<?php

declare(strict_types=1);

namespace App\Homepage;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Assembles the homepage:
 *  1. reads the layout (which blocks, in which order) from the homepage_blocks table;
 *  2. asks the provider of each block type for its content;
 *  3. caches each block separately for a few seconds (TTL set per block);
 *  4. if one provider fails, logs it and skips only that block, the page still renders.
 */
final class HomepageService
{
    private const DEFAULT_CACHE_SECONDS = 60;

    /** @var array<string, HomepageBlockProvider> providers indexed by block type */
    private array $providers = [];

    /**
     * @param iterable<string, HomepageBlockProvider> $providers all classes implementing HomepageBlockProvider
     */
    public function __construct(
        private readonly Connection $db,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
        #[AutowireIterator(HomepageBlockProvider::TAG, defaultIndexMethod: 'type')]
        iterable $providers,
    ) {
        foreach ($providers as $type => $provider) {
            $this->providers[$type] = $provider;
        }
    }

    /**
     * @return list<array<string, mixed>> GraphQL "HomepageBlock" union members
     */
    public function blocks(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, type, title, config FROM homepage_blocks WHERE is_active ORDER BY position, id',
        );

        $blocks = [];
        foreach ($rows as $row) {
            $block = [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'config' => json_decode((string) $row['config'], true) ?: [],
            ];

            $provider = $this->providers[$row['type']] ?? null;
            if ($provider === null) {
                $this->logger->warning('No provider for homepage block type "{type}"', ['type' => $row['type']]);
                continue;
            }

            try {
                $data = $this->cache->get(
                    'homepage_block_'.$block['id'].'_'.md5((string) $row['config'].$row['title']),
                    function (ItemInterface $item) use ($provider, $block) {
                        $item->expiresAfter((int) ($block['config']['cacheSeconds'] ?? self::DEFAULT_CACHE_SECONDS));

                        return $provider->provide($block);
                    },
                );
            } catch (\Throwable $e) {
                // Isolation: a broken block must not break the whole homepage.
                $this->logger->error('Homepage block {id} ({type}) failed: {message}', [
                    'id' => $block['id'], 'type' => $row['type'], 'message' => $e->getMessage(), 'exception' => $e,
                ]);
                continue;
            }

            if ($data !== null) {
                $blocks[] = $data;
            }
        }

        return $blocks;
    }
}
