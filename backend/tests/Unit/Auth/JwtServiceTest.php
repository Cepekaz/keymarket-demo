<?php

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\JwtService;
use PHPUnit\Framework\TestCase;

final class JwtServiceTest extends TestCase
{
    private const SECRET = 'unit-test-secret-unit-test-secret-0123456789';

    public function testIssuedTokenIdentifiesTheUser(): void
    {
        $jwt = new JwtService(self::SECRET, 3600);

        self::assertSame(42, $jwt->verify($jwt->issue(42)));
    }

    public function testTamperedTokenIsRejected(): void
    {
        $jwt = new JwtService(self::SECRET, 3600);
        [$header, $payload, $signature] = explode('.', $jwt->issue(42));

        // Try to become user 1 by editing the payload and keeping the old signature.
        $forged = rtrim(strtr(base64_encode((string) json_encode(['iss' => 'eneba-marketplace-demo', 'sub' => '1', 'exp' => time() + 3600])), '+/', '-_'), '=');

        self::assertNull($jwt->verify("{$header}.{$forged}.{$signature}"));
    }

    public function testTokenSignedWithAnotherSecretIsRejected(): void
    {
        $other = new JwtService(str_repeat('x', 40), 3600);

        self::assertNull(new JwtService(self::SECRET, 3600)->verify($other->issue(42)));
    }

    public function testExpiredTokenIsRejected(): void
    {
        $jwt = new JwtService(self::SECRET, -60);

        self::assertNull($jwt->verify($jwt->issue(42)));
    }

    public function testGarbageIsRejected(): void
    {
        self::assertNull(new JwtService(self::SECRET, 3600)->verify('not-a-token'));
    }

    public function testShortSecretIsRefused(): void
    {
        $this->expectException(\LogicException::class);

        new JwtService('too-short', 3600);
    }
}
