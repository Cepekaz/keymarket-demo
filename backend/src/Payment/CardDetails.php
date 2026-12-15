<?php

declare(strict_types=1);

namespace App\Payment;

use App\Exception\UserError;

/**
 * Card data typed into the (simulated) payment form, validated.
 * Only the last 4 digits are ever stored; the full number is forgotten after the request.
 */
final readonly class CardDetails
{
    private function __construct(
        public string $number,
        public int $expiryMonth,
        public int $expiryYear,
        public string $holder,
    ) {
    }

    /**
     * @param array{cardNumber: string, expiry: string, cvc: string, cardHolder: string} $input
     */
    public static function fromInput(array $input, \DateTimeImmutable $now = new \DateTimeImmutable()): self
    {
        $number = preg_replace('/[\s-]+/', '', $input['cardNumber']) ?? '';
        if (!preg_match('/^\d{12,19}$/', $number) || !self::passesLuhn($number)) {
            throw new UserError('Card number is invalid.', UserError::BAD_USER_INPUT, ['field' => 'cardNumber']);
        }

        if (!preg_match('#^(0[1-9]|1[0-2])\s*/\s*(\d{2})$#', trim($input['expiry']), $m)) {
            throw new UserError('Expiry date must look like MM/YY.', UserError::BAD_USER_INPUT, ['field' => 'expiry']);
        }
        $month = (int) $m[1];
        $year = 2000 + (int) $m[2];
        $firstDayAfterExpiry = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month))->modify('first day of next month');
        if ($firstDayAfterExpiry <= $now) {
            throw new UserError('This card has expired.', UserError::BAD_USER_INPUT, ['field' => 'expiry']);
        }

        if (!preg_match('/^\d{3,4}$/', trim($input['cvc']))) {
            throw new UserError('CVC must be 3 or 4 digits.', UserError::BAD_USER_INPUT, ['field' => 'cvc']);
        }

        $holder = trim($input['cardHolder']);
        if (mb_strlen($holder) < 2 || mb_strlen($holder) > 80) {
            throw new UserError('Please enter the name on the card.', UserError::BAD_USER_INPUT, ['field' => 'cardHolder']);
        }

        return new self($number, $month, $year, $holder);
    }

    public function last4(): string
    {
        return substr($this->number, -4);
    }

    /**
     * Luhn checksum: the last digit of every real card number is a check digit,
     * which catches most typos before anything is sent to a payment provider.
     */
    public static function passesLuhn(string $digits): bool
    {
        $sum = 0;
        $double = false;
        for ($i = strlen($digits) - 1; $i >= 0; --$i) {
            $digit = (int) $digits[$i];
            if ($double) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum += $digit;
            $double = !$double;
        }

        return $sum % 10 === 0;
    }
}
