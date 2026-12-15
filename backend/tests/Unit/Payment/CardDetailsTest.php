<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Exception\UserError;
use App\Payment\CardDetails;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CardDetailsTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-14 12:00:00');
    }

    public function testAcceptsAValidCardAndKeepsOnlyDigits(): void
    {
        $card = CardDetails::fromInput(self::input(['cardNumber' => '4242 4242-4242 4242']), $this->now);

        self::assertSame('4242424242424242', $card->number);
        self::assertSame('4242', $card->last4());
        self::assertSame(12, $card->expiryMonth);
        self::assertSame(2028, $card->expiryYear);
    }

    public function testCardIsValidUntilTheEndOfItsExpiryMonth(): void
    {
        $card = CardDetails::fromInput(self::input(['expiry' => '12/26']), $this->now);

        self::assertSame(2026, $card->expiryYear);
    }

    /** @param array<string, string> $override */
    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInput(array $override, string $field): void
    {
        try {
            CardDetails::fromInput(self::input($override), $this->now);
            self::fail('Expected a validation error.');
        } catch (UserError $e) {
            self::assertSame(UserError::BAD_USER_INPUT, $e->errorCode());
            self::assertSame($field, $e->getExtensions()['field']);
        }
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalidInputs(): iterable
    {
        yield 'typo in card number (Luhn check fails)' => [['cardNumber' => '4242424242424241'], 'cardNumber'];
        yield 'letters in card number' => [['cardNumber' => '4242abcd42424242'], 'cardNumber'];
        yield 'too short' => [['cardNumber' => '42424242'], 'cardNumber'];
        yield 'expired last month' => [['expiry' => '11/26'], 'expiry'];
        yield 'month 13' => [['expiry' => '13/28'], 'expiry'];
        yield 'wrong expiry format' => [['expiry' => '2028-12'], 'expiry'];
        yield 'cvc too short' => [['cvc' => '12'], 'cvc'];
        yield 'missing card holder' => [['cardHolder' => ' '], 'cardHolder'];
    }

    public function testLuhnChecksum(): void
    {
        self::assertTrue(CardDetails::passesLuhn('4242424242424242'));
        self::assertTrue(CardDetails::passesLuhn('5555555555554444'));
        self::assertFalse(CardDetails::passesLuhn('4242424242424243'));
    }

    /**
     * @param array<string, string> $override
     *
     * @return array{cardNumber: string, expiry: string, cvc: string, cardHolder: string}
     */
    private static function input(array $override = []): array
    {
        return $override + ['cardNumber' => '4242424242424242', 'expiry' => '12/28', 'cvc' => '123', 'cardHolder' => 'Test Buyer'];
    }
}
