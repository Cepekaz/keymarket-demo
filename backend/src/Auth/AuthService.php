<?php

declare(strict_types=1);

namespace App\Auth;

use App\Exception\UserError;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Registration and login.
 *
 * Security choices:
 *  - passwords are hashed with password_hash() (bcrypt + random salt), never stored as text;
 *  - login answers "invalid email or password" in both cases, so it does not reveal which emails exist;
 *  - a dummy hash is checked for unknown emails, so both cases take the same time;
 *  - attempts are rate limited per IP (and per email for login) against password guessing.
 */
final class AuthService
{
    public const MIN_PASSWORD_LENGTH = 8;
    private const MAX_PASSWORD_LENGTH = 72; // bcrypt only uses the first 72 bytes

    public function __construct(
        private readonly UserRepository $users,
        private readonly JwtService $jwt,
        private readonly RateLimiterFactory $loginLimiter,
        private readonly RateLimiterFactory $registrationLimiter,
    ) {
    }

    /**
     * @param array{email: string, password: string, displayName: string} $input
     *
     * @return array{token: string, user: array<string, mixed>}
     */
    public function register(array $input, string $clientIp): array
    {
        $email = self::normalizeEmail($input['email']);
        $password = $input['password'];
        $displayName = trim(preg_replace('/\s+/', ' ', $input['displayName']) ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 180) {
            throw new UserError('Please enter a valid email address.', UserError::BAD_USER_INPUT, ['field' => 'email']);
        }
        if (strlen($password) < self::MIN_PASSWORD_LENGTH || strlen($password) > self::MAX_PASSWORD_LENGTH) {
            throw new UserError(sprintf('Password must be %d to %d characters long.', self::MIN_PASSWORD_LENGTH, self::MAX_PASSWORD_LENGTH), UserError::BAD_USER_INPUT, ['field' => 'password']);
        }
        if (mb_strlen($displayName) < 2 || mb_strlen($displayName) > 40) {
            throw new UserError('Display name must be 2 to 40 characters long.', UserError::BAD_USER_INPUT, ['field' => 'displayName']);
        }

        if (!$this->registrationLimiter->create($clientIp)->consume()->isAccepted()) {
            throw new UserError('Too many accounts created from this network. Please try again later.', UserError::RATE_LIMITED);
        }

        try {
            $userId = $this->users->create($email, password_hash($password, PASSWORD_DEFAULT), $displayName);
        } catch (UniqueConstraintViolationException) {
            throw new UserError('An account with this email already exists. Try signing in.', UserError::CONFLICT, ['field' => 'email']);
        }

        return $this->payload($userId);
    }

    /**
     * @param array{email: string, password: string} $input
     *
     * @return array{token: string, user: array<string, mixed>}
     */
    public function login(array $input, string $clientIp): array
    {
        $email = self::normalizeEmail($input['email']);

        $limiter = $this->loginLimiter->create($clientIp.'|'.$email);
        if (!$limiter->consume()->isAccepted()) {
            throw new UserError('Too many sign-in attempts. Please wait a few minutes and try again.', UserError::RATE_LIMITED);
        }

        $credentials = $this->users->findCredentials($email);
        // Same amount of work whether or not the email exists (no timing hint):
        // for unknown emails we verify against a real hash of a random password.
        $hash = $credentials['password_hash'] ?? '$2y$12$y669JvimqkGNblEywAKnseG5EDG6hwS/AQortuYDVKkMY1C.S.lCW';
        $passwordOk = password_verify($input['password'], $hash);

        if ($credentials === null || !$passwordOk) {
            throw new UserError('Invalid email or password.', UserError::UNAUTHENTICATED);
        }

        $limiter->reset(); // successful login clears the failed-attempt counter
        if (password_needs_rehash($credentials['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($credentials['id'], password_hash($input['password'], PASSWORD_DEFAULT));
        }

        return $this->payload($credentials['id']);
    }

    private static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** @return array{token: string, user: array<string, mixed>} */
    private function payload(int $userId): array
    {
        $user = $this->users->find($userId) ?? throw new \LogicException('User disappeared right after login.');

        return ['token' => $this->jwt->issue($userId), 'user' => $user];
    }
}
