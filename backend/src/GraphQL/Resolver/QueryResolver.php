<?php

declare(strict_types=1);

namespace App\GraphQL\Resolver;

use App\Cart\CartService;
use App\Catalog\ProductFilter;
use App\Catalog\ProductRepository;
use App\Catalog\SearchService;
use App\GraphQL\Context;
use App\Homepage\HomepageService;
use App\Order\OrderRepository;

/**
 * Resolvers for "type Query" in schema.graphql: one method per field.
 * They only translate GraphQL arguments into service calls; the logic lives in the services.
 */
final class QueryResolver
{
    public function __construct(
        private readonly HomepageService $homepage,
        private readonly SearchService $search,
        private readonly ProductRepository $products,
        private readonly CartService $cart,
        private readonly OrderRepository $orders,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function homepage(): array
    {
        return $this->homepage->blocks();
    }

    /**
     * @param array{filter?: ?array<string, mixed>, sort?: ?string, page: int, pageSize: int} $args
     *
     * @return array<string, mixed>
     */
    public function products(mixed $root, array $args): array
    {
        return $this->search->browse(
            ProductFilter::fromInput($args['filter'] ?? null),
            $args['sort'] ?? null,
            $args['page'],
            $args['pageSize'],
        );
    }

    /**
     * @param array{query: string, limit: int} $args
     *
     * @return array<string, mixed>
     */
    public function searchSuggestions(mixed $root, array $args): array
    {
        return $this->search->suggest($args['query'], $args['limit']);
    }

    /**
     * @param array{slug: string} $args
     *
     * @return array<string, mixed>|null
     */
    public function product(mixed $root, array $args): ?array
    {
        return $this->products->findBySlug($args['slug']);
    }

    /**
     * @param array{items: list<array{offerId: string, quantity: int}>} $args
     *
     * @return array<string, mixed>
     */
    public function cart(mixed $root, array $args): array
    {
        return $this->cart->price($args['items']);
    }

    /** @return array<string, mixed>|null */
    public function me(mixed $root, array $args, Context $context): ?array
    {
        return $context->user;
    }

    /** @return list<array<string, mixed>> */
    public function myOrders(mixed $root, array $args, Context $context): array
    {
        return $this->orders->listForUser($context->requireUserId());
    }

    /**
     * @param array{id: string} $args
     *
     * @return array<string, mixed>|null
     */
    public function order(mixed $root, array $args, Context $context): ?array
    {
        return $this->orders->findForUser($args['id'], $context->requireUserId());
    }
}
