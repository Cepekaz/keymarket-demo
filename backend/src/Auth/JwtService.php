<?php

declare(strict_types=1);

namespace App\Auth;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Login tokens (JSON Web Tokens).
 *
 * After login the browser receives a token that says "user 42, valid until X",
 * signed with JWT_SECRET (HMAC-SHA256). Nobody can change the user id or the
 * expiry without the secret, so the server can trust the token without a
 * session table. Why tokens and not cookies: the frontend (Vercel) and the API
 * (Render) are on different domains, where browsers block third-party cookies.
 */
final class JwtService
{
    private const ALGORITHM = 'HS256';
    private const ISSUER = 'eneba-marketplace-demo';

    public function __construct(
        #[Autowire('%env(JWT_SECRET)%')] private readonly string $secret,
        #[Autowire('%env(int:JWT_TTL)%')] private readonly int $ttlSeconds,
        #[Autowire('%kernel.environment%')] string $environment = 'dev',
    ) {
        if (strlen($this->secret) < 32) {
            throw new \LogicException('JWT_SECRET must be at least 32 characters long.');
        }
        // The placeholder from the committed .env file must never sign real logins.
        if ($environment === 'prod' && str_starts_with($this->secret, 'dev-only-')) {
            throw new \LogicException('Set a real JWT_SECRET environment variable in production.');
        }
    }

    public function issue(int $userId): string
    {
        $now = time();

        return JWT::encode([
            'iss' => self::ISSUER,
            'sub' => (string) $userId,
            'iat' => $now,
            'exp' => $now + $this->ttlSeconds,
        ], $this->secret, self::ALGORITHM);
    }

    /** Returns the user id, or null when the token is invalid, tampered with or expired. */
    public function verify(string $token): ?int
    {
        try {
            $payload = JWT::decode($token, new Key($this->secret, self::ALGORITHM));
        } catch (\Throwable) {
            return null;
        }

        if (($payload->iss ?? null) !== self::ISSUER || !isset($payload->sub) || !ctype_digit((string) $payload->sub)) {
            return null;
        }

        return (int) $payload->sub;
    }
}
