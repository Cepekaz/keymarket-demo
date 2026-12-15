<?php

declare(strict_types=1);

namespace App\Payment;

use App\Exception\UserError;

/**
 * A simulated payment provider ("MockPay"). No real money is involved.
 *
 * It behaves like a real provider in test mode: well-known test card numbers
 * succeed or fail in a predictable way, so every checkout path can be tried.
 * Any other number is refused, so a real card can never be "charged" here.
 *
 * In production this class would be replaced by a real provider client
 * (e.g. Stripe), behind the same charge() method.
 */
final class MockPaymentProvider
{
    /** The same test numbers Stripe uses in test mode. */
    public const TEST_CARDS = [
        '4242424242424242' => ['brand' => 'Visa', 'failure' => null],
        '5555555555554444' => ['brand' => 'Mastercard', 'failure' => null],
        '4000000000000002' => ['brand' => 'Visa', 'failure' => 'card_declined'],
        '4000000000009995' => ['brand' => 'Visa', 'failure' => 'insufficient_funds'],
    ];

    private const FAILURE_MESSAGES = [
        'card_declined' => 'Your card was declined. Try another card.',
        'insufficient_funds' => 'Your card has insufficient funds.',
    ];

    /** Rejects anything that is not a published test card, before any order is touched. */
    public function assertTestCard(CardDetails $card): void
    {
        if (!isset(self::TEST_CARDS[$card->number])) {
            throw new UserError(
                'This is a demo store: only test cards are accepted. Use 4242 4242 4242 4242.',
                UserError::BAD_USER_INPUT,
                ['field' => 'cardNumber'],
            );
        }
    }

    public function charge(int $amountCents, string $currency, CardDetails $card): PaymentOutcome
    {
        $this->assertTestCard($card);
        if ($amountCents <= 0) {
            throw new \InvalidArgumentException('Amount must be positive.');
        }

        $testCard = self::TEST_CARDS[$card->number];
        if ($testCard['failure'] !== null) {
            return PaymentOutcome::failed($testCard['brand'], $card->last4(), $testCard['failure'], self::FAILURE_MESSAGES[$testCard['failure']]);
        }

        return PaymentOutcome::succeeded($testCard['brand'], $card->last4());
    }
}
