<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Seed\DemoDataSeeder;

/**
 * Register, sign in, tokens, protected fields and the sign-in rate limit.
 */
final class AuthTest extends ApiTestCase
{
    private const REGISTER = 'mutation($input: RegisterInput!) { register(input: $input) { token user { email displayName } } }';
    private const LOGIN = 'mutation($input: LoginInput!) { login(input: $input) { token user { email } } }';

    public function testRegisterThenUseTheToken(): void
    {
        $email = 'new-'.bin2hex(random_bytes(4)).'@Example.test';
        $data = $this->query(self::REGISTER, ['input' => ['email' => $email, 'password' => 'long enough', 'displayName' => '  Ada   Lovelace ']]);

        // Emails are stored lowercase; extra spaces in names are cleaned up.
        self::assertSame(strtolower($email), $data['register']['user']['email']);
        self::assertSame('Ada Lovelace', $data['register']['user']['displayName']);

        $me = $this->query('{ me { email } }', token: $data['register']['token'])['me'];
        self::assertSame(strtolower($email), $me['email']);
    }

    public function testRegisterValidatesInput(): void
    {
        $result = $this->graphql(self::REGISTER, ['input' => ['email' => 'not-an-email', 'password' => 'long enough', 'displayName' => 'Ada']]);
        self::assertSame('BAD_USER_INPUT', self::errorCode($result));
        self::assertSame('email', $result['errors'][0]['extensions']['field']);

        $result = $this->graphql(self::REGISTER, ['input' => ['email' => 'ada@example.test', 'password' => 'short', 'displayName' => 'Ada']]);
        self::assertSame('password', $result['errors'][0]['extensions']['field']);
    }

    public function testEmailCanOnlyBeRegisteredOnce(): void
    {
        $input = ['email' => 'twice-'.bin2hex(random_bytes(4)).'@example.test', 'password' => 'long enough', 'displayName' => 'Ada'];
        $this->query(self::REGISTER, ['input' => $input]);

        $result = $this->graphql(self::REGISTER, ['input' => ['email' => strtoupper($input['email'])] + $input]);
        self::assertSame('CONFLICT', self::errorCode($result));
    }

    public function testLogin(): void
    {
        $data = $this->query(self::LOGIN, ['input' => ['email' => DemoDataSeeder::DEMO_EMAIL, 'password' => DemoDataSeeder::DEMO_PASSWORD]]);
        self::assertSame(DemoDataSeeder::DEMO_EMAIL, $data['login']['user']['email']);
        self::assertNotEmpty($this->query('{ me { id } }', token: $data['login']['token'])['me']['id']);

        // Same answer for a wrong password and an unknown email: no hint about which accounts exist.
        $wrongPassword = $this->graphql(self::LOGIN, ['input' => ['email' => DemoDataSeeder::DEMO_EMAIL, 'password' => 'wrong password']]);
        $unknownEmail = $this->graphql(self::LOGIN, ['input' => ['email' => 'nobody@example.test', 'password' => 'wrong password']]);
        self::assertSame('UNAUTHENTICATED', self::errorCode($wrongPassword));
        self::assertSame($wrongPassword['errors'][0]['message'], $unknownEmail['errors'][0]['message']);
    }

    public function testProtectedFieldsNeedAValidToken(): void
    {
        self::assertNull($this->query('{ me { id } }')['me']);
        self::assertSame('UNAUTHENTICATED', self::errorCode($this->graphql('{ myOrders { id } }')));
        self::assertSame('UNAUTHENTICATED', self::errorCode($this->graphql('{ myOrders { id } }', token: 'not.a.valid-token')));

        // A token signed with another secret is rejected too.
        $forged = (new \App\Auth\JwtService('some-other-secret-some-other-secret-123456', 3600))->issue(1);
        self::assertSame('UNAUTHENTICATED', self::errorCode($this->graphql('{ myOrders { id } }', token: $forged)));
    }

    public function testTooManyFailedLoginsAreBlocked(): void
    {
        $input = ['input' => ['email' => DemoDataSeeder::DEMO_EMAIL, 'password' => 'guessing']];
        for ($i = 1; $i <= 10; ++$i) {
            self::assertSame('UNAUTHENTICATED', self::errorCode($this->graphql(self::LOGIN, $input)), "attempt {$i}");
        }

        self::assertSame('RATE_LIMITED', self::errorCode($this->graphql(self::LOGIN, $input)));
        // Blocked even with the right password now.
        $correct = ['input' => ['email' => DemoDataSeeder::DEMO_EMAIL, 'password' => DemoDataSeeder::DEMO_PASSWORD]];
        self::assertSame('RATE_LIMITED', self::errorCode($this->graphql(self::LOGIN, $correct)));
    }
}
