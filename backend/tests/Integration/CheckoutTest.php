<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * The money path: cart -> checkout (keys reserved) -> payment (keys delivered).
 */
final class CheckoutTest extends ApiTestCase
{
    private const ORDER_FIELDS = 'id status total { cents } items { quantity keys unitPrice { cents } } payments { status cardLast4 failureMessage }';
    private const VISA_OK = '4242 4242 4242 4242';
    private const VISA_DECLINED = '4000 0000 0000 0002';

    /**
     * An offer that currently has between $min and $max keys in stock.
     *
     * @return array{id: string, stock: int, price: int}
     */
    private function offerWithStock(int $min, int $max = 12): array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT o.id, s.stock, o.price_cents FROM offers o JOIN offer_stock s ON s.offer_id = o.id
             WHERE s.stock BETWEEN :min AND :max ORDER BY random() LIMIT 1',
            ['min' => $min, 'max' => $max],
        );
        self::assertIsArray($row, "No offer with {$min}-{$max} keys in the test data");

        return ['id' => (string) $row['id'], 'stock' => (int) $row['stock'], 'price' => (int) $row['price_cents']];
    }

    private function stockOf(string $offerId): int
    {
        return (int) $this->db()->fetchOne('SELECT stock FROM offer_stock WHERE offer_id = ?', [$offerId]);
    }

    /** @return array<string, mixed> */
    private function checkout(string $token, string $offerId, int $quantity, ?string $idempotencyKey = null): array
    {
        return $this->graphql(
            'mutation($input: CheckoutInput!) { checkout(input: $input) { '.self::ORDER_FIELDS.' } }',
            ['input' => [
                'items' => [['offerId' => $offerId, 'quantity' => $quantity]],
                'idempotencyKey' => $idempotencyKey ?? bin2hex(random_bytes(8)),
            ]],
            $token,
        );
    }

    /** @return array<string, mixed> */
    private function pay(string $token, string $orderId, string $cardNumber): array
    {
        return $this->graphql(
            'mutation($input: PayOrderInput!) { payOrder(input: $input) { success errorMessage order { '.self::ORDER_FIELDS.' } } }',
            ['input' => ['orderId' => $orderId, 'cardNumber' => $cardNumber, 'expiry' => '12/30', 'cvc' => '123', 'cardHolder' => 'Test Buyer']],
            $token,
        );
    }

    public function testCheckoutReservesKeysAndPaymentDeliversThem(): void
    {
        $token = $this->registerUser();
        $offer = $this->offerWithStock(3);

        $order = $this->checkout($token, $offer['id'], 2)['data']['checkout'];

        self::assertSame('PENDING_PAYMENT', $order['status']);
        self::assertSame(2 * $offer['price'], $order['total']['cents'], 'The server computes the price');
        self::assertSame([], $order['items'][0]['keys'], 'Keys stay hidden until payment');
        self::assertSame($offer['stock'] - 2, $this->stockOf($offer['id']), 'Reserved keys are not sold to anyone else');

        $result = $this->pay($token, $order['id'], self::VISA_OK)['data']['payOrder'];

        self::assertTrue($result['success']);
        self::assertSame('PAID', $result['order']['status']);
        $keys = $result['order']['items'][0]['keys'];
        self::assertCount(2, $keys);
        self::assertCount(2, array_unique($keys));
        self::assertSame([['status' => 'SUCCEEDED', 'cardLast4' => '4242', 'failureMessage' => null]], $result['order']['payments']);
        self::assertSame($offer['stock'] - 2, $this->stockOf($offer['id']));

        $history = $this->query('{ myOrders { id status } }', token: $token)['myOrders'];
        self::assertSame([['id' => $order['id'], 'status' => 'PAID']], $history);
    }

    public function testRetriedCheckoutDoesNotReserveTwice(): void
    {
        $token = $this->registerUser();
        $offer = $this->offerWithStock(2);

        $first = $this->checkout($token, $offer['id'], 1, 'retry-key-123')['data']['checkout'];
        $second = $this->checkout($token, $offer['id'], 1, 'retry-key-123')['data']['checkout'];

        self::assertSame($first['id'], $second['id']);
        self::assertSame($offer['stock'] - 1, $this->stockOf($offer['id']));
    }

    public function testCannotBuyMoreKeysThanInStock(): void
    {
        $token = $this->registerUser();
        $offer = $this->offerWithStock(1, 9);

        $result = $this->checkout($token, $offer['id'], $offer['stock'] + 1);

        self::assertSame('OUT_OF_STOCK', self::errorCode($result));
        self::assertSame($offer['stock'], $result['errors'][0]['extensions']['available']);
        // Nothing was saved: no half-created order, no keys left reserved.
        self::assertSame([], $this->query('{ myOrders { id } }', token: $token)['myOrders']);
        self::assertSame($offer['stock'], $this->stockOf($offer['id']));
    }

    public function testDeclinedCardKeepsTheOrderPayable(): void
    {
        $token = $this->registerUser();
        $order = $this->checkout($token, $this->offerWithStock(1)['id'], 1)['data']['checkout'];

        $declined = $this->pay($token, $order['id'], self::VISA_DECLINED)['data']['payOrder'];
        self::assertFalse($declined['success']);
        self::assertNotEmpty($declined['errorMessage']);
        self::assertSame('PENDING_PAYMENT', $declined['order']['status']);
        self::assertSame([], $declined['order']['items'][0]['keys']);
        self::assertSame('FAILED', $declined['order']['payments'][0]['status']);

        $paid = $this->pay($token, $order['id'], self::VISA_OK)['data']['payOrder'];
        self::assertTrue($paid['success']);
        self::assertSame('PAID', $paid['order']['status']);
        self::assertSame(['FAILED', 'SUCCEEDED'], array_column($paid['order']['payments'], 'status'));
    }

    public function testOnlyTestCardsAreAccepted(): void
    {
        $token = $this->registerUser();
        $order = $this->checkout($token, $this->offerWithStock(1)['id'], 1)['data']['checkout'];

        // A valid-looking real card number is refused before anything is charged.
        $result = $this->pay($token, $order['id'], '4111 1111 1111 1111');

        self::assertSame('BAD_USER_INPUT', self::errorCode($result));
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM payments WHERE order_id = ?', [$order['id']]));
    }

    public function testPayingTwiceChargesOnce(): void
    {
        $token = $this->registerUser();
        $order = $this->checkout($token, $this->offerWithStock(1)['id'], 1)['data']['checkout'];

        $first = $this->pay($token, $order['id'], self::VISA_OK)['data']['payOrder'];
        $second = $this->pay($token, $order['id'], self::VISA_OK)['data']['payOrder'];

        self::assertTrue($second['success']);
        self::assertSame($first['order']['items'][0]['keys'], $second['order']['items'][0]['keys']);
        self::assertCount(1, $second['order']['payments']);
    }

    public function testUnpaidReservationExpiresAndReleasesTheKeys(): void
    {
        $token = $this->registerUser();
        $offer = $this->offerWithStock(1);
        $order = $this->checkout($token, $offer['id'], 1)['data']['checkout'];
        self::assertSame($offer['stock'] - 1, $this->stockOf($offer['id']));

        // Pretend the 15 minutes have passed.
        $this->db()->executeStatement("UPDATE orders SET expires_at = now() - interval '1 minute' WHERE id = ?", [$order['id']]);
        $this->db()->executeStatement(
            "UPDATE product_keys SET reserved_until = now() - interval '1 minute'
             WHERE order_item_id IN (SELECT id FROM order_items WHERE order_id = ?)",
            [$order['id']],
        );

        self::assertSame($offer['stock'], $this->stockOf($offer['id']), 'Expired reservations count as stock again');
        $status = $this->query('query($id: ID!) { order(id: $id) { status } }', ['id' => $order['id']], $token)['order']['status'];
        self::assertSame('EXPIRED', $status);
        self::assertSame('ORDER_EXPIRED', self::errorCode($this->pay($token, $order['id'], self::VISA_OK)));
    }

    public function testOrdersArePrivate(): void
    {
        $owner = $this->registerUser('Owner');
        $stranger = $this->registerUser('Stranger');
        $order = $this->checkout($owner, $this->offerWithStock(1)['id'], 1)['data']['checkout'];

        self::assertNull($this->query('query($id: ID!) { order(id: $id) { id } }', ['id' => $order['id']], $stranger)['order']);
        self::assertSame('NOT_FOUND', self::errorCode($this->pay($stranger, $order['id'], self::VISA_OK)));
        self::assertSame([], $this->query('{ myOrders { id } }', token: $stranger)['myOrders']);
    }

    public function testCheckoutNeedsAnAccount(): void
    {
        $result = $this->graphql(
            'mutation($input: CheckoutInput!) { checkout(input: $input) { id } }',
            ['input' => ['items' => [['offerId' => $this->offerWithStock(1)['id'], 'quantity' => 1]], 'idempotencyKey' => 'visitor-attempt']],
        );

        self::assertSame('UNAUTHENTICATED', self::errorCode($result));
    }

    public function testCartIsRepricedByTheServer(): void
    {
        $offer = $this->offerWithStock(1, 5);

        $cart = $this->query(
            'query($items: [CartItemInput!]!) { cart(items: $items) { total { cents } itemCount hasProblems lines { offerId available problem } } }',
            ['items' => [['offerId' => $offer['id'], 'quantity' => $offer['stock'] + 1], ['offerId' => '999999999', 'quantity' => 1]]],
        )['cart'];

        self::assertTrue($cart['hasProblems']);
        self::assertSame(['INSUFFICIENT_STOCK', 'NOT_FOUND'], array_column($cart['lines'], 'problem'));
        self::assertSame($offer['stock'], $cart['lines'][0]['available']);
        self::assertSame(0, $cart['itemCount']);
    }
}
