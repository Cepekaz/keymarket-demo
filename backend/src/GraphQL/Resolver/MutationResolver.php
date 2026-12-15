<?php

declare(strict_types=1);

namespace App\GraphQL\Resolver;

use App\Auth\AuthService;
use App\GraphQL\Context;
use App\Order\CheckoutService;
use App\Payment\PaymentService;

/**
 * Resolvers for "type Mutation" in schema.graphql (everything that changes data).
 */
final class MutationResolver
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly CheckoutService $checkout,
        private readonly PaymentService $payments,
    ) {
    }

    /**
     * @param array{input: array{email: string, password: string, displayName: string}} $args
     *
     * @return array<string, mixed>
     */
    public function register(mixed $root, array $args, Context $context): array
    {
        return $this->auth->register($args['input'], $context->clientIp);
    }

    /**
     * @param array{input: array{email: string, password: string}} $args
     *
     * @return array<string, mixed>
     */
    public function login(mixed $root, array $args, Context $context): array
    {
        return $this->auth->login($args['input'], $context->clientIp);
    }

    /**
     * @param array{input: array{items: list<array{offerId: string, quantity: int}>, idempotencyKey: string}} $args
     *
     * @return array<string, mixed>
     */
    public function checkout(mixed $root, array $args, Context $context): array
    {
        $userId = $context->requireUserId();

        return $this->checkout->checkout($userId, $args['input']['items'], $args['input']['idempotencyKey']);
    }

    /**
     * @param array{input: array{orderId: string, cardNumber: string, expiry: string, cvc: string, cardHolder: string}} $args
     *
     * @return array<string, mixed>
     */
    public function payOrder(mixed $root, array $args, Context $context): array
    {
        return $this->payments->pay($context->requireUserId(), $args['input']);
    }
}
