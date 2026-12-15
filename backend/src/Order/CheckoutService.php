<?php

declare(strict_types=1);

namespace App\Order;

use App\Cart\CartLines;
use App\Exception\UserError;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;

/**
 * Checkout = turn the cart into an order and RESERVE the digital keys.
 *
 * Everything happens in one database transaction: if any line cannot get enough
 * keys, nothing is saved at all (no half-created orders). Reserved keys are held
 * for 15 minutes; if the order is not paid by then, they become available again.
 */
final class CheckoutService
{
    public const RESERVATION_MINUTES = 15;

    public function __construct(
        private readonly Connection $db,
        private readonly OrderRepository $orders,
    ) {
    }

    /**
     * @param list<array{offerId: string|int, quantity: int}> $items
     *
     * @return array<string, mixed> GraphQL "Order"
     */
    public function checkout(int $userId, array $items, string $idempotencyKey): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $idempotencyKey)) {
            throw new UserError('Invalid checkout request id.');
        }
        $quantities = CartLines::parse($items);

        // Idempotency: if this exact checkout request was already processed (double click,
        // network retry), return the order it created instead of reserving keys twice.
        $orderId = $this->findByIdempotencyKey($userId, $idempotencyKey);

        if ($orderId === null) {
            try {
                $orderId = $this->db->transactional(
                    fn (Connection $db): string => $this->createOrder($db, $userId, $quantities, $idempotencyKey),
                );
            } catch (UniqueConstraintViolationException) {
                // Two identical requests ran at the same time and the other one won.
                $orderId = $this->findByIdempotencyKey($userId, $idempotencyKey)
                    ?? throw new \LogicException('Order vanished after an idempotency conflict.');
            }
        }

        return $this->orders->findForUser($orderId, $userId)
            ?? throw new \LogicException('Order not found right after checkout.');
    }

    /**
     * @param array<int, int> $quantities quantity per offer id
     */
    private function createOrder(Connection $db, int $userId, array $quantities, string $idempotencyKey): string
    {
        // 1. Prices are read from the database. The browser never decides what it pays.
        $rows = $db->fetchAllAssociative(
            'SELECT o.id, o.price_cents, o.product_id, p.title, s.name AS seller_name'
            .' FROM offers o JOIN products p ON p.id = o.product_id JOIN sellers s ON s.id = o.seller_id'
            .' WHERE o.id IN (:ids)',
            ['ids' => array_keys($quantities)],
            ['ids' => ArrayParameterType::INTEGER],
        );
        $offers = [];
        foreach ($rows as $row) {
            $offers[(int) $row['id']] = $row;
        }

        $total = 0;
        foreach ($quantities as $offerId => $quantity) {
            $offer = $offers[$offerId] ?? throw new UserError(
                'One of the offers in your cart is no longer available.',
                UserError::NOT_FOUND,
                ['offerId' => (string) $offerId],
            );
            $total += (int) $offer['price_cents'] * $quantity;
        }

        // 2. The order itself. The deadline uses the database clock (now()), one clock for everything.
        $order = $db->fetchAssociative(
            "INSERT INTO orders (user_id, status, total_cents, currency, idempotency_key, expires_at)
             VALUES (:user, 'pending_payment', :total, 'EUR', :key, now() + make_interval(mins => :minutes))
             RETURNING id, expires_at",
            ['user' => $userId, 'total' => $total, 'key' => $idempotencyKey, 'minutes' => self::RESERVATION_MINUTES],
            ['minutes' => ParameterType::INTEGER],
        ) ?: throw new \LogicException('Could not create order.');

        // 3. One item per offer, and exactly that many keys reserved for it.
        foreach ($quantities as $offerId => $quantity) {
            $offer = $offers[$offerId];
            $itemId = (int) $db->fetchOne(
                'INSERT INTO order_items (order_id, offer_id, product_id, product_title, seller_name, unit_price_cents, quantity)
                 VALUES (:order, :offer, :product, :title, :seller, :price, :quantity) RETURNING id',
                [
                    'order' => $order['id'], 'offer' => $offerId, 'product' => $offer['product_id'],
                    'title' => $offer['title'], 'seller' => $offer['seller_name'],
                    'price' => $offer['price_cents'], 'quantity' => $quantity,
                ],
            );

            // FOR UPDATE SKIP LOCKED: lock the keys we pick, and skip keys another
            // checkout is reserving at this very moment. Two buyers can never get the same key.
            $reserved = $db->fetchFirstColumn(
                "WITH picked AS (
                     SELECT id FROM product_keys
                     WHERE offer_id = :offer
                       AND (status = 'available' OR (status = 'reserved' AND reserved_until < now()))
                     ORDER BY id
                     LIMIT :quantity
                     FOR UPDATE SKIP LOCKED
                 )
                 UPDATE product_keys k
                 SET status = 'reserved', reserved_until = :until, order_item_id = :item
                 FROM picked WHERE k.id = picked.id
                 RETURNING k.id",
                ['offer' => $offerId, 'quantity' => $quantity, 'until' => $order['expires_at'], 'item' => $itemId],
                ['quantity' => ParameterType::INTEGER],
            );

            if (count($reserved) < $quantity) {
                // Throwing inside transactional() rolls back EVERYTHING done above.
                throw new UserError(
                    sprintf('Only %d key(s) left for "%s" from %s. Please update your cart.', count($reserved), $offer['title'], $offer['seller_name']),
                    UserError::OUT_OF_STOCK,
                    ['offerId' => (string) $offerId, 'available' => count($reserved)],
                );
            }
        }

        return (string) $order['id'];
    }

    private function findByIdempotencyKey(int $userId, string $key): ?string
    {
        $id = $this->db->fetchOne('SELECT id FROM orders WHERE user_id = :user AND idempotency_key = :key', ['user' => $userId, 'key' => $key]);

        return $id === false ? null : (string) $id;
    }
}
