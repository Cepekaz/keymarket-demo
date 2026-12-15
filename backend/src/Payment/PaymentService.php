<?php

declare(strict_types=1);

namespace App\Payment;

use App\Exception\UserError;
use App\Order\OrderRepository;
use App\Shared\Sql;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Pays an order: charge the card, then hand over the keys.
 *
 * Runs in one transaction with the order row locked (FOR UPDATE), so paying the
 * same order twice at the same time is impossible: the second request waits,
 * then sees the order is already paid and does nothing.
 *
 * Note: calling a REAL provider inside a DB transaction would hold locks during a
 * network call; with a real provider we would use payment intents + webhooks.
 * The mock provider runs in-process, so it is safe here.
 */
final class PaymentService
{
    public function __construct(
        private readonly Connection $db,
        private readonly MockPaymentProvider $provider,
        private readonly OrderRepository $orders,
    ) {
    }

    /**
     * @param array{orderId: string, cardNumber: string, expiry: string, cvc: string, cardHolder: string} $input
     *
     * @return array{success: bool, order: array<string, mixed>, errorMessage: ?string} GraphQL "PaymentResult"
     */
    public function pay(int $userId, array $input): array
    {
        $orderId = (string) $input['orderId'];
        if (!Sql::isUuid($orderId)) {
            throw new UserError('Order not found.', UserError::NOT_FOUND);
        }

        // Validate the card before touching the order (format, expiry, test card only).
        $card = CardDetails::fromInput($input);
        $this->provider->assertTestCard($card);

        $outcome = $this->db->transactional(function (Connection $db) use ($userId, $orderId, $card): ?PaymentOutcome {
            $order = $db->fetchAssociative(
                'SELECT id, status, total_cents, currency, (expires_at < now()) AS expired FROM orders WHERE id = :id AND user_id = :user FOR UPDATE',
                ['id' => $orderId, 'user' => $userId],
            );
            if ($order === false) {
                throw new UserError('Order not found.', UserError::NOT_FOUND);
            }
            if ($order['status'] === 'paid') {
                return null; // already paid (e.g. a retried request): nothing more to do
            }
            if ($order['status'] !== 'pending_payment' || Sql::bool($order['expired'])) {
                throw new UserError('This order expired and its keys were released. Please check out again.', UserError::ORDER_EXPIRED);
            }

            // The reserved keys must still belong to this order (and get locked for the update below).
            $keyIds = $db->fetchFirstColumn(
                "SELECT k.id FROM product_keys k JOIN order_items oi ON oi.id = k.order_item_id
                 WHERE oi.order_id = :id AND k.status = 'reserved' FOR UPDATE OF k",
                ['id' => $orderId],
            );
            $needed = (int) $db->fetchOne('SELECT COALESCE(SUM(quantity), 0) FROM order_items WHERE order_id = :id', ['id' => $orderId]);
            if (count($keyIds) !== $needed) {
                throw new UserError('Your key reservation was lost. Please check out again.', UserError::ORDER_EXPIRED);
            }

            $outcome = $this->provider->charge((int) $order['total_cents'], (string) $order['currency'], $card);

            // Every attempt is recorded, failed ones too (useful for support and fraud checks).
            $db->insert('payments', [
                'order_id' => $orderId,
                'provider' => 'mockpay',
                'status' => $outcome->succeeded ? 'succeeded' : 'failed',
                'amount_cents' => (int) $order['total_cents'],
                'card_brand' => $outcome->cardBrand,
                'card_last4' => $outcome->cardLast4,
                'failure_code' => $outcome->failureCode,
                'failure_message' => $outcome->failureMessage,
            ]);

            if ($outcome->succeeded) {
                $db->executeStatement("UPDATE orders SET status = 'paid', paid_at = now() WHERE id = :id", ['id' => $orderId]);
                $db->executeStatement(
                    "UPDATE product_keys SET status = 'sold', reserved_until = NULL WHERE id IN (:ids)",
                    ['ids' => $keyIds],
                    ['ids' => ArrayParameterType::INTEGER],
                );
                // Feed the "Best sellers" homepage block with real sales.
                $db->executeStatement(
                    'UPDATE products p SET sold_count = p.sold_count + s.quantity
                     FROM (SELECT product_id, SUM(quantity) AS quantity FROM order_items WHERE order_id = :id GROUP BY product_id) s
                     WHERE s.product_id = p.id',
                    ['id' => $orderId],
                );
            }

            return $outcome;
        });

        $order = $this->orders->findForUser($orderId, $userId) ?? throw new \LogicException('Order disappeared after payment.');

        return [
            'success' => $outcome === null || $outcome->succeeded,
            'order' => $order,
            'errorMessage' => $outcome?->failureMessage,
        ];
    }
}
