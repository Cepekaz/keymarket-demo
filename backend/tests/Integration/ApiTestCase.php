<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Seed\DemoDataSeeder;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base class for tests that send real HTTP requests to POST /graphql, with a real
 * PostgreSQL database behind it: a separate database whose name is the one in
 * DATABASE_URL plus "_test" (config/packages/doctrine.yaml), e.g. "neondb_test".
 *
 * Setup once: put DATABASE_URL in .env.test.local, then
 *   php bin/console doctrine:migrations:migrate --env=test --no-interaction
 * The demo catalog is re-created at the start of every test run.
 */
abstract class ApiTestCase extends WebTestCase
{
    private static bool $seeded = false;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Keep one kernel (and one database connection) for all requests of a test.
        $this->client->disableReboot();
        // Every test starts with fresh login/sign-up counters (see config/packages/cache.yaml).
        self::getContainer()->get('cache.rate_limiter')->clear();

        if (!self::$seeded) {
            self::getContainer()->get(DemoDataSeeder::class)->seed(force: true);
            self::$seeded = true;
        }
    }

    /**
     * Sends one GraphQL request and returns the decoded JSON answer ("data" and/or "errors").
     *
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    protected function graphql(string $query, array $variables = [], ?string $token = null): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $this->client->request(
            'POST',
            '/graphql',
            server: $server,
            content: json_encode(['query' => $query, 'variables' => (object) $variables], JSON_THROW_ON_ERROR),
        );

        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Like graphql(), but the request must succeed: returns "data".
     *
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    protected function query(string $query, array $variables = [], ?string $token = null): array
    {
        $result = $this->graphql($query, $variables, $token);
        self::assertArrayNotHasKey('errors', $result, 'Unexpected GraphQL error: '.json_encode($result['errors'] ?? null));

        return $result['data'];
    }

    /**
     * The machine-readable code of the first error, e.g. OUT_OF_STOCK.
     *
     * @param array<string, mixed> $result
     */
    protected static function errorCode(array $result): ?string
    {
        return $result['errors'][0]['extensions']['code'] ?? null;
    }

    protected function db(): Connection
    {
        return self::getContainer()->get('doctrine')->getConnection();
    }

    /** Creates a new account and returns its login token. */
    protected function registerUser(string $displayName = 'Test Buyer'): string
    {
        $data = $this->query(
            'mutation Register($input: RegisterInput!) { register(input: $input) { token } }',
            ['input' => [
                'email' => 'buyer-'.bin2hex(random_bytes(6)).'@example.test',
                'password' => 'correct-horse-battery',
                'displayName' => $displayName,
            ]],
        );

        return $data['register']['token'];
    }
}
