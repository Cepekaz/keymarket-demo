<?php

declare(strict_types=1);

namespace App\Exception;

use GraphQL\Error\ClientAware;
use GraphQL\Error\ProvidesExtensions;

/**
 * An error that is safe to show to the user (wrong password, out of stock...).
 *
 * GraphQL returns it as {"message": "...", "extensions": {"code": "OUT_OF_STOCK"}}.
 * Any other exception is hidden behind "Internal server error" and only logged,
 * so internal details (SQL, file paths) never leak to the browser.
 */
final class UserError extends \RuntimeException implements ClientAware, ProvidesExtensions
{
    public const BAD_USER_INPUT = 'BAD_USER_INPUT';
    public const UNAUTHENTICATED = 'UNAUTHENTICATED';
    public const NOT_FOUND = 'NOT_FOUND';
    public const CONFLICT = 'CONFLICT';
    public const OUT_OF_STOCK = 'OUT_OF_STOCK';
    public const ORDER_EXPIRED = 'ORDER_EXPIRED';
    public const RATE_LIMITED = 'RATE_LIMITED';

    /**
     * @param array<string, mixed> $details extra data for the client, e.g. which field was wrong
     */
    public function __construct(
        string $message,
        private readonly string $errorCode = self::BAD_USER_INPUT,
        private readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function isClientSafe(): bool
    {
        return true;
    }

    public function getExtensions(): array
    {
        return ['code' => $this->errorCode] + $this->details;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
