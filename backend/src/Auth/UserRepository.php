<?php

declare(strict_types=1);

namespace App\Auth;

use App\Shared\DateFormat;
use Doctrine\DBAL\Connection;

final class UserRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null GraphQL "User" */
    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT id, email, display_name, created_at FROM users WHERE id = :id', ['id' => $id]);

        return $row === false ? null : self::map($row);
    }

    /** @return array{id: int, password_hash: string}|null */
    public function findCredentials(string $email): ?array
    {
        $row = $this->db->fetchAssociative('SELECT id, password_hash FROM users WHERE email = :email', ['email' => $email]);

        return $row === false ? null : ['id' => (int) $row['id'], 'password_hash' => (string) $row['password_hash']];
    }

    /**
     * @throws \Doctrine\DBAL\Exception\UniqueConstraintViolationException when the email is taken
     */
    public function create(string $email, string $passwordHash, string $displayName): int
    {
        return (int) $this->db->fetchOne(
            'INSERT INTO users (email, password_hash, display_name) VALUES (:email, :hash, :name) RETURNING id',
            ['email' => $email, 'hash' => $passwordHash, 'name' => $displayName],
        );
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->db->executeStatement('UPDATE users SET password_hash = :hash WHERE id = :id', ['hash' => $passwordHash, 'id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function map(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'email' => $row['email'],
            'displayName' => $row['display_name'],
            'createdAt' => DateFormat::iso($row['created_at']),
        ];
    }
}
