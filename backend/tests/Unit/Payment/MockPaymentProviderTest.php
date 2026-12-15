<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Exception\UserError;
use App\Payment\CardDetails;
use App\Payment\MockPaymentProvider;
use PHPUnit\Framework\TestCase;

final class MockPaymentProviderTest extends TestCase
{
    private MockPaymentProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new MockPaymentProvider();
    }

    public function testSuccessfulTestCard(): void
    {
        $outcome = $this->provider->charge(2599, 'EUR', self::card('5555 5555 5555 4444'));

        self::assertTrue($outcome->succeeded);
        self::assertSame('Mastercard', $outcome->cardBrand);
        self::assertSame('4444', $outcome->cardLast4);
        self::assertNull($outcome->failureCode);
    }

    public function testDeclinedTestCard(): void
    {
        $outcome = $this->provider->charge(2599, 'EUR', self::card('4000 0000 0000 0002'));

        self::assertFalse($outcome->succeeded);
        self::assertSame('card_declined', $outcome->failureCode);
        self::assertNotEmpty($outcome->failureMessage);
    }

    public function testInsufficientFundsTestCard(): void
    {
        $outcome = $this->provider->charge(2599, 'EUR', self::card('4000 0000 0000 9995'));

        self::assertFalse($outcome->succeeded);
        self::assertSame('insufficient_funds', $outcome->failureCode);
    }

    public function testRefusesCardsThatAreNotPublishedTestCards(): void
    {
        $this->expectException(UserError::class);
        $this->expectExceptionMessage('only test cards are accepted');

        // A valid-looking number (passes the Luhn check) that is not on the test list.
        $this->provider->charge(2599, 'EUR', self::card('4111 1111 1111 1111'));
    }

    private static function card(string $number): CardDetails
    {
        return CardDetails::fromInput(
            ['cardNumber' => $number, 'expiry' => '12/30', 'cvc' => '123', 'cardHolder' => 'Test Buyer'],
            new \DateTimeImmutable('2026-12-14'),
        );
    }
}
