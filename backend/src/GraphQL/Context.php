<?php

declare(strict_types=1);

namespace App\GraphQL;

use App\Exception\UserError;

/**
 * Per-request information every resolver can see: who is signed in, and from which IP.
 */
final readonly class Context
{
    /**
     * @param array<string, mixed>|null $user GraphQL "User" of the signed-in user
     */
    public function __construct(
        public ?array $user,
        public string $clientIp,
    ) {
    }

    /** The signed-in user's id, or an UNAUTHENTICATED error for visitors. */
    public function requireUserId(): int
    {
        if ($this->user === null) {
            throw new UserError('Please sign in to continue.', UserError::UNAUTHENTICATED);
        }

        return (int) $this->user['id'];
    }
}
