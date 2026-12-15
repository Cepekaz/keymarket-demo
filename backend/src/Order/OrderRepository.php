<?php

declare(strict_types=1);

namespace App\Order;

use App\Shared\DateFormat;
use App\Shared\Money;
use App\Shared\Sql;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Reads orders with their items, delivered keys and payment attempts.
 * Every read is scoped to the signed-in user: nobody can open another user's order.
 */
final class OrderRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null GraphQL "Order" */
    public function findForUser(string $orderId, int $userId): ?array
    {
        if (!Sql::isUuid($orderId)) {
            return null;
        }

        return $this->load('o.id = :id AND o.user_id = :user', ['id' => $orderId, 'user' => $userId], 1)[0] ?? null;
    }

    /** @return list<array<string, mixed>> newest first */
    public function listForUser(int $userId, int $limit = 50): array
    {
        return $this->load('o.user_id = :user', ['user' => $userId], $limit);
    }

    /**
     * 4 queries in total, however many orders: orders, items, keys, payments
     * (loading items per order in a loop would be the classic "N+1 queries" problem).
     *
     * @param array<string, mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    private function load(string $where, array $params, int $limit): array
    {
        $orders = $this->db->fetchAllAssociative(
            "SELECT o.*, (o.status = 'pending_payment' AND o.expires_at < now()) AS is_expired"
            ." FROM orders o WHERE {$where} ORDER BY o.created_at DESC LIMIT :limit",
            $params + ['limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );
        if ($orders === []) {
            return [];
        }

        $ids = array_column($orders, 'id');
        $byOrders = ['ids' => $ids];
        $idsType = ['ids' => ArrayParameterType::STRING];

        $items = $this->db->fetchAllAssociative(
            'SELECT oi.*, p.slug, p.cover_url FROM order_items oi JOIN products p ON p.id = oi.product_id'
            .' WHERE oi.order_id IN (:ids) ORDER BY oi.id',
            $byOrders,
            $idsType,
        );

        // Keys are only revealed once they are sold to this order (i.e. after payment).
        $keys = $this->db->fetchAllAssociative(
            "SELECT k.order_item_id, k.code FROM product_keys k JOIN order_items oi ON oi.id = k.order_item_id"
            ." WHERE oi.order_id IN (:ids) AND k.status = 'sold' ORDER BY k.id",
            $byOrders,
            $idsType,
        );

        $payments = $this->db->fetchAllAssociative(
            'SELECT * FROM payments WHERE order_id IN (:ids) ORDER BY created_at',
            $byOrders,
            $idsType,
        );

        $keysByItem = [];
        foreach ($keys as $key) {
            $keysByItem[(int) $key['order_item_id']][] = $key['code'];
        }

        $itemsByOrder = [];
        foreach ($items as $item) {
            $itemsByOrder[$item['order_id']][] = [
                'id' => (string) $item['id'],
                'productTitle' => $item['product_title'],
                'productSlug' => $item['slug'],
                'coverUrl' => $item['cover_url'],
                'sellerName' => $item['seller_name'],
                'unitPrice' => Money::of((int) $item['unit_price_cents']),
                'quantity' => (int) $item['quantity'],
                'keys' => $keysByItem[(int) $item['id']] ?? [],
            ];
        }

        $paymentsByOrder = [];
        foreach ($payments as $payment) {
            $paymentsByOrder[$payment['order_id']][] = [
                'id' => $payment['id'],
                'status' => strtoupper((string) $payment['status']),
                'amount' => Money::of((int) $payment['amount_cents']),
                'cardBrand' => $payment['card_brand'],
                'cardLast4' => $payment['card_last4'],
                'failureMessage' => $payment['failure_message'],
                'createdAt' => DateFormat::iso($payment['created_at']),
            ];
        }

        return array_map(static fn (array $o) => [
            'id' => $o['id'],
            // An unpaid order past its deadline is shown as EXPIRED (its keys are free again).
            'status' => Sql::bool($o['is_expired']) ? 'EXPIRED' : strtoupper((string) $o['status']),
            'total' => Money::of((int) $o['total_cents'], (string) $o['currency']),
            'createdAt' => DateFormat::iso($o['created_at']),
            'expiresAt' => DateFormat::iso($o['expires_at']),
            'paidAt' => DateFormat::iso($o['paid_at']),
            'items' => $itemsByOrder[$o['id']] ?? [],
            'payments' => $paymentsByOrder[$o['id']] ?? [],
        ], $orders);
    }
}
