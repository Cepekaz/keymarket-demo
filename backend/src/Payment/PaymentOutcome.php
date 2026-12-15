<?php

declare(strict_types=1);

namespace App\Payment;

final readonly class PaymentOutcome
{
    private function __construct(
        public bool $succeeded,
        public string $cardBrand,
        public string $cardLast4,
        public ?string $failureCode = null,
        public ?string $failureMessage = null,
    ) {
    }

    public static function succeeded(string $brand, string $last4): self
    {
        return new self(true, $brand, $last4);
    }

    public static function failed(string $brand, string $last4, string $code, string $message): self
    {
        return new self(false, $brand, $last4, $code, $message);
    }
}
