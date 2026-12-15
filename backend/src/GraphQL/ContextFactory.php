<?php

declare(strict_types=1);

namespace App\GraphQL;

use App\Auth\JwtService;
use App\Auth\UserRepository;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads "Authorization: Bearer <token>" and loads the user it belongs to.
 * A missing or invalid token simply means "visitor"; protected fields then
 * answer with an UNAUTHENTICATED error.
 */
final class ContextFactory
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly UserRepository $users,
    ) {
    }

    public function fromRequest(Request $request): Context
    {
        $user = null;
        $header = (string) $request->headers->get('Authorization', '');
        if (str_starts_with($header, 'Bearer ')) {
            $userId = $this->jwt->verify(substr($header, 7));
            $user = $userId !== null ? $this->users->find($userId) : null;
        }

        return new Context($user, $request->getClientIp() ?? 'unknown');
    }
}
